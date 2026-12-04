# Analisis Sistem & Implementation Plan — Identifikasi Gangguan Kelapa Sawit (GLCM + CNN)

> **Dokumen handoff untuk Codex.** Implementasikan bertahap pada repo Laravel **yang sudah ada**. Prioritas: skripsi selesai, implementasi dapat didemonstrasikan dan diuji, **tidak overengineering**. Jangan membuat ulang authentication, layout, sidebar, maupun fitur yang sudah tersedia.
>
> **Sumber utama:** `JILID PROPOSAL SKRIPSI PERBAIKAN WULAN .pdf` (proposal, 2026). Halaman rujukan memakai nomor halaman cetak proposal, bukan urutan fisik PDF. Ini rancangan teknis pendamping proposal; bagian **Keputusan implementasi** adalah rekomendasi engineering, bukan kutipan/keputusan final dari proposal.

## 1. Konteks dan batasan

Judul proposal: **Penerapan Ekstraksi Fitur Grey Level Co-occurrence Matrix (GLCM) dan Convolutional Neural Network (CNN) pada Sistem Identifikasi Gangguan Tanaman Kelapa Sawit**.

**Yang diketahui tentang repo (belum diverifikasi):** Laravel 11; Laravel Breeze kemungkinan sudah dipasang; template admin Veltrix dengan sidebar; aplikasi admin masih kosong. **Codex WAJIB memeriksa kondisi sebenarnya sebelum mengubah apa pun** (`composer.json`, `routes`, `migrations`, auth, views/layout, JS/CSS). Gunakan versi/dependency dan konvensi yang memang ada; jangan upgrade framework atau mengganti template tanpa alasan.

**Tujuan sistem:** Admin mengelola dataset beserta informasi gangguan dan penanganan awal; pengguna/petani mengunggah foto; Python melakukan preprocessing, ekstraksi GLCM, inferensi model **hybrid GLCM+CNN**; Laravel menampilkan kelas, confidence, informasi penanganan awal, dan riwayat. Tersedia pelatihan/evaluasi yang dapat diperlihatkan untuk kebutuhan skripsi.

**Tidak termasuk MVP:** aplikasi Android, realtime training, multi-tenant, microservices tambahan, pembayaran, tracking lokasi, deteksi beberapa penyakit dalam satu gambar, scraping dataset, otomasi retraining tiap upload, sistem diagnosis medis/pertanian definitif, fine-tuning banyak arsitektur, model marketplace.

### Kelas klasifikasi (tepat 6)

| `slug` | Nama layar | Asal data menurut proposal |
|---|---|---|
| `dryness` | Daun Mengering (Dryness) | Kaggle |
| `fungal-disease` | Penyakit Jamur (Fungal Disease) | Kaggle |
| `magnesium-deficiency` | Defisiensi Magnesium | Kaggle |
| `scale-insect` | Serangan Kutu Perisai (Scale Insect) | Kaggle |
| `ganoderma` | Ganoderma (Busuk Pangkal Batang) | PT Meskom Agro Sarimas Bengkalis |
| `marasmius-palmivorus` | Busuk Buah / Busuk Tandan (Marasmius palmivorus) | PT Meskom Agro Sarimas Bengkalis |

Label **harus konsisten** dari DB, folder dataset, index `class_names.json`, hingga hasil prediksi Python. Perhatikan: objek dataset mencakup daun, batang/pangkal, dan buah, **jangan menamai sistem hanya “penyakit daun”**.

**Jumlah dataset yang tertulis di proposal**, bukan hasil audit file aktual: Dryness 70, Fungal Disease 25, Magnesium Deficiency 59, Scale Insect 142, Ganoderma 19, Marasmius 10, total **325** (Bab III §3.3.3, Tabel 3.1). Percakapan menyebut sekitar 25–45 per kelas; **angka aktual belum diverifikasi**. Codex wajib menampilkan hitungan aktual per kelas setelah import, bukan mengunci jumlah di kode. Dataset kecil dan tidak seimbang.

## 2. Keputusan ML yang harus dijaga

**Proposal secara eksplisit meminta kombinasi GLCM untuk ekstraksi fitur tekstur dan CNN untuk klasifikasi** (Bab I §1.2–1.3, Bab III §3.3.9–3.3.10). Jangan diam-diam mengganti menjadi **GLCM+SVM vs CNN**, atau hanya mengerjakan CNN lalu menampilkan tabel GLCM yang tidak digunakan model.

Proposal menjelaskan *konsep* hybrid, **tetapi belum memberi spesifikasi koneksi tensor/fitur GLCM ke CNN yang dapat langsung dikodekan**. Berikut implementasi minimal yang diusulkan; diskusikan/selaraskan dengan pembimbing sebelum mengklaim sepenuhnya memenuhi metodologi:

```text
Citra RGB asli
   ├─ jalur CNN: resize RGB -> preprocessing sesuai backbone -> CNN feature extractor
   │                                                 -> embedding visual
   └─ jalur GLCM: resize -> grayscale uint8 -> GLCM -> fitur tekstur numerik
                                                         -> normalisasi fitur
                                  [concat embedding visual + fitur tekstur]
                                                       -> Dense / Softmax
                                                       -> 6 probabilitas kelas
```

**Keputusan implementasi (default):** Keras Functional API dua input: `image_input` + `glcm_input`. CNN pretrained ringan (mis. MobileNetV2, weights ImageNet jika tersedia) sebagai ekstraktor fitur, kepala klasifikasi Dense setelah **concatenate** dengan vektor GLCM. Ini tetap model CNN untuk klasifikasi dengan fitur GLCM ikut menjadi input; nama yang lebih akurat: **hybrid / feature fusion GLCM-CNN**. Pertahankan satu model hybrid yang dijalankan saat inference.

- GLCM: `skimage.feature.graycomatrix`, `graycoprops`. Sudut **0°, 45°, 90°, 135°**, `distance=1` sebagai default rekomendasi (jarak harus dicatat dalam konfigurasi dan laporan; proposal memberi orientasi ini dalam contoh perhitungan).
- Fitur yang direncanakan proposal: **contrast, correlation, energy, homogeneity, entropy, dissimilarity**. `graycoprops` mendukung sebagian besar fitur; entropy perlu dihitung dari matriks probabilitas dengan rumus yang terdokumentasi. **Perhatikan definisi Energy dalam proposal vs pustaka:** `graycoprops('energy')` adalah akar ASM, sementara rumus `sum(P²)` adalah ASM. Tetapkan definisi yang konsisten, dokumentasikan, dan uji. Begitu juga homogeneity dan entropy harus didefinisikan eksplisit agar sesuai rumus yang dipilih dalam laporan.
- Rekomendasi sederhana: hitung keenam fitur pada **masing-masing empat sudut** -> **24 angka**, dengan urutan tetap (mis. `[contrast_0, ..., contrast_135, correlation_0, ...]`). Simpan `feature_schema_version`, `feature_names` dan konfigurasi GLCM dalam artifact model. Jangan mengubah urutan antara training dan inference.
- Gunakan input grayscale integer dengan `levels` konsisten (mis. 256 untuk uint8). `normed=True`; `symmetric=True` bila dipilih, dicatat dalam metodologi. Normalisasi fitur numerik (`StandardScaler` atau layer Normalization) **fit pada train saja**; simpan parameternya bersama artifact untuk inferensi. Pisahkan normalization image CNN vs grayscale GLCM.
- CNN ringan dengan **transfer learning** karena dataset terbatas. Base CNN awalnya frozen, boleh fine-tune sebagian bila diperlukan; jangan memaksakan akurasi tinggi. Model hybrid dapat dilatih offline dari CLI Python, tidak perlu dilatih otomatis dari halaman web.
- Augmentasi hanya **TRAINING**, tidak validation/test. Bila model menerima RGB dan GLCM, **GLCM harus dihitung ulang dari citra yang telah diaugmentasi** pada setiap contoh training agar kedua input tetap cocok. Lebih mudah: pipeline `tf.data`/generator Python yang menghasilkan pasangan (augmented RGB, GLCM augmented) secara konsisten; jangan mengaugment satu jalur saja.
- Pembagian menurut proposal: **train 70%, validation 15%, test 15%, `seed=42`** (Bab III §3.3.5). Lakukan split **sebelum augmentasi**, sebisa mungkin stratified; cek jumlah per kelas; hindari gambar duplikat/asal tanaman yang sama lintas split. Dengan kelas hanya 10 atau 19 foto pada proposal, metrik test per kelas sangat tidak stabil. Jangan mengklaim validitas tinggi. Bila skema cross-validation diusulkan sebagai tambahan, jangan mengganti rancangan proposal tanpa persetujuan pembimbing.
- Evaluasi multi-kelas: confusion matrix **6×6**, accuracy, macro/weighted precision, recall, F1, support per kelas; simpan hasil nyata dari test set yang **belum dipakai untuk tuning**. Contoh TP/TN/FP/FN pada proposal hanyalah ilustrasi, **bukan hasil yang boleh dicetak sebagai hasil penelitian**.
- Hasil softmax adalah skor confidence model, **bukan** probabilitas diagnosis yang telah terkalibrasi. Cantumkan disclaimer pada UI.

**Pengambilan keputusan yang masih perlu dikonfirmasi pembimbing:** rincian fusion dua input, definisi numerik fitur GLCM, pilihan CNN backbone. Jangan mengarang hasil eksperimen atau mengubah metode penelitian tanpa persetujuan.

## 3. Arsitektur aplikasi minimum

```text
Browser (Breeze + Veltrix; layout yang sudah ada)
    |
Laravel 11 / MySQL
    |- CRUD 6 kelas + penanganan awal
    |- upload/import dan daftar dataset
    |- riwayat identifikasi
    |- halaman evaluasi model (baca artifact laporan)
    |
    +-- HTTP localhost / internal ---> Python FastAPI
                                   |- /health
                                   |- /predict (RGB + GLCM -> hybrid CNN)
                                   |- artifacts/model.keras
                                   |- artifacts/class_names.json
                                   |- artifacts/feature_config.json
                                   |- artifacts/feature_scaler.joblib (jika digunakan)
                                   \- artifacts/metrics.json

Python CLI terpisah:
  python scripts/prepare_dataset.py
  python scripts/train.py
  python scripts/evaluate.py
```

**Batas tanggung jawab:** Laravel tidak mengimplementasikan rumus GLCM, tidak memuat model Keras, dan tidak melakukan training. Python memegang pipeline yang sama untuk train dan predict. Laravel menampilkan/menyimpan data hasil pipeline. Python **tidak perlu koneksi database Laravel** untuk MVP: dataset bisa dibaca dari manifest/export path yang disiapkan Laravel; untuk training awal bahkan boleh diimport melalui folder yang terstruktur. FastAPI hanya untuk prediksi.

**Workflow yang dipilih:** training dari CLI Python **lebih dulu**, simpan model artifacts, baru buat prediksi web. Halaman admin cukup menampilkan status model/hasil evaluasi dan langkah menjalankan training, bukan UI job orchestration yang rumit.

## 4. Modul dan UI

**Gunakan Breeze + Veltrix yang sudah ada.** Jangan generate Breeze ulang atau membuat dashboard paralel. Sidebar minimal:

| Menu | Aktor | Fungsi MVP |
|---|---|---|
| Dashboard | Admin | jumlah foto/kelas, total identifikasi, model aktif/terpasang |
| Kategori Gangguan | Admin | 6 kategori tetap, deskripsi, tingkat risiko bila tersedia, penanganan awal |
| Dataset Citra | Admin | daftar/filter/upload image berlabel, import bulk, preview, hapus, ringkasan jumlah per kelas |
| Model & Evaluasi | Admin | metadata model, confusion matrix, metrik per kelas, tanggal training, tautan file laporan jika ada |
| Identifikasi | Petani/pengguna | upload satu gambar, hasil kelas + confidence, informasi penanganan awal |
| Riwayat Identifikasi | Petani/pengguna | daftar hasil sebelumnya, detail, gambar, tanggal |

**Roles:** proposal membedakan Admin vs Petani. Pada MVP tidak harus menginstal package role/permission baru. Pilihan paling ringan: `users.role` string (`admin`, `petani`) **jika repo belum punya role**; middleware sederhana; public identification tanpa akun **tidak otomatis** karena proposal memuat riwayat per pengguna. Periksa terlebih dahulu apakah layout/auth existing sudah mendukung role. Admin dapat menguji identifikasi juga jika dibutuhkan demo. Seeder buat akun demo aman secara lokal dari `.env`, bukan password keras untuk production.

**MVP aksi dataset:** upload banyak file (per kelas) dan optional import dari struktur folder/ZIP dengan validasi. Jangan wajib menambahkan upload ZIP jika import via script/CLI sudah cukup. Saat upload: simpan file asli + label + metadata dahulu; **GLCM dihitung ketika proses ekstraksi/train**. Opsional tombol `Ekstrak GLCM` untuk admin jika perlu bukti tabel hasil angka. Upload **tidak harus langsung mentraining model**.

**Tampilan yang berguna untuk sidang:** ringkasan class count, contoh satu gambar sebelum/sesudah preprocessing, tabel fitur GLCM per gambar (atau ekspor CSV), grafik training history jika tersedia, confusion matrix, pengujian satu gambar, informasi penanganan awal. Tidak perlu UI dashboard analitik besar.

## 5. Database MySQL (rancangan ringan)

Buat migrasi **hanya jika tabel/fungsi belum ada**. Ikuti penamaan konvensi repo, `foreignId`, `timestamps`, `cascade/restrict` sesuai fungsi. Jangan menyimpan file binary atau `.keras` di DB.

### 5.1 `disorder_classes` — master kategori dan penanganan

| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| slug | varchar(100), unique | salah satu enam slug tetap |
| name | varchar(150) | nama gangguan |
| scientific_name | varchar(150), nullable | bila relevan |
| description | text, nullable | penjelasan |
| risk_level | varchar(30), nullable | optional; jangan mengarang tingkat risiko |
| initial_treatment | text, nullable | rekomendasi awal yang disetujui sumber/peneliti |
| timestamps | timestamps | |

**Rasional:** proposal menyebut `Penyakit` dan `Penanganan Awal` sebagai kelas terpisah pada class diagram (Bab III §3.5.5). Agar sederhana, rekomendasi 1:1 disimpan di `disorder_classes.initial_treatment`. **Jika memang diwajibkan satu gangguan memiliki beberapa langkah penanganan yang diedit terpisah**, baru buat `initial_treatments` (`disorder_class_id`, `step_order`, `description`). Jangan keduanya sekaligus tanpa kebutuhan.

### 5.2 `dataset_images` — foto mentah dan label

| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| disorder_class_id | FK -> disorder_classes | wajib |
| disk | varchar(30) | default `local`/`public` sesuai strategi repo |
| file_path | varchar(500) | path relatif storage |
| original_filename | varchar(255) | |
| mime_type | varchar(100), nullable | |
| file_size | unsigned bigint, nullable | bytes |
| checksum_sha256 | char(64), nullable | cegah file identik, bisa unique bila disepakati |
| source | varchar(30), nullable | `kaggle` / `field` / `other` |
| source_note | varchar(255), nullable | |
| split | enum/string nullable | `train` / `val` / `test`; diset saat dataset frozen/split |
| created_by | FK users, nullable | |
| timestamps | timestamps | |

Index `disorder_class_id`, `(disorder_class_id, split)`. File disimpan di `storage/app/...`; kalau perlu preview gunakan disk `public`/signed controller sesuai kebijakan repo. Validasi JPEG/PNG, ukuran maksimum wajar dan verifikasi file gambar, nama file acak.

### 5.3 `dataset_glcm_features` — opsional, tetapi berguna untuk laporan skripsi

| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| dataset_image_id | FK, unique jika satu skema aktif | |
| schema_version | varchar(30) | mis. `glcm-v1` |
| features_json | json | 24 angka + nama atau map bernama yang konsisten |
| params_json | json | sudut, distance, levels, grayscale, symmetric, formulasi |
| computed_at | datetime | |

**Aturan:** hanya simpan fitur gambar asli (untuk inspeksi). Jangan menyimpan ribuan data augmentasi tiap epoch. Bila parameter ekstraksi berubah, recompute, jangan gunakan cache lama untuk train. Training harus menggunakan fungsi ekstraksi identik dengan inference.

### 5.4 `ml_models` — artifact terlatih (metadata)

| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| name | varchar(150) | mis. `Hybrid GLCM-CNN v1` |
| version | varchar(50) | unique |
| artifact_path | varchar(500) | path relatif pada folder Python/model deployment |
| status | varchar(20) | `ready` / `inactive`; hanya 1 model aktif |
| class_mapping_json | json | index output -> slug |
| config_json | json | preprocessing, model config, dataset manifest/seed |
| metrics_json | json, nullable | accuracy, precision, recall, F1, confusion matrix, counts |
| trained_at | datetime, nullable | |
| timestamps | timestamps | |

Untuk MVP bisa **menghindari tabel `ml_models`** jika hanya satu model dan semuanya dibaca dari file `artifacts/metadata.json` serta `metrics.json`. Namun apabila perlu audit/relasi ke riwayat dan mengganti model, tabel ini layak dipertahankan. Pilih **satu cara**; jangan memelihara dua sumber kebenaran yang tidak tersinkron. Rekomendasi: gunakan tabel ini jika saat demo ingin menunjukkan versi model yang digunakan.

### 5.5 `identifications` — riwayat prediksi

| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| user_id | FK users, nullable | wajib bila identifikasi harus login; nullable untuk guest jika diputuskan |
| ml_model_id | FK ml_models, nullable | jika tabel model dipakai |
| image_path | varchar(500) | file identifikasi, **bukan** dataset training |
| disorder_class_id | FK disorder_classes, nullable | prediksi top-1 |
| confidence | decimal(7,6), nullable | 0 sampai 1 |
| scores_json | json, nullable | probabilitas per kelas (opsional) |
| glcm_features_json | json, nullable | bukti fitur saat inferensi (opsional) |
| status | varchar(20) | `success` / `failed` |
| error_message | text, nullable | rincian aman, jangan tampilkan stack trace ke user |
| timestamps | timestamps | |

Index `(user_id, created_at)`, `disorder_class_id`. Untuk fitur prediksi jangan membuat tabel terpisah kecuali memang diperlukan.

### Relasi ringkas

```text
users 1---* dataset_images
users 1---* identifications
disorder_classes 1---* dataset_images
disorder_classes 1---* identifications
dataset_images 1---0..1 dataset_glcm_features
ml_models 1---* identifications  (jika menggunakan tabel ml_models)
```

**Minimum tabel baru yang direkomendasikan:** `disorder_classes`, `dataset_images`, `identifications`, serta `dataset_glcm_features` untuk peragaan proses ilmiah. `ml_models` hanya jika diperlukan versi/riwayat model. Tidak perlu tabel terpisah untuk batch, training jobs, metrics per epoch, preprocessing files, classes duplicate, atau penanganan awal 1:1.

## 6. Kontrak Laravel ↔ FastAPI

FastAPI internal `PYTHON_SERVICE_URL=http://127.0.0.1:8000` (via `.env`, jangan hardcode). Timeout inference wajar dan response error yang ramah; beri autentikasi internal jika servis diekspos, tetapi **untuk lokal bind ke 127.0.0.1**.

**`GET /health`**

```json
{"status":"ok","model_loaded":true,"model_version":"hybrid-v1","classes":6}
```

**`POST /predict`**, `multipart/form-data` field `image` (JPEG/PNG). Proses: validasi file -> resize -> RGB backbone + GLCM -> model hybrid -> respons:

```json
{
  "model_version": "hybrid-v1",
  "predicted_class": "ganoderma",
  "confidence": 0.874321,
  "scores": {
    "dryness": 0.012,
    "fungal-disease": 0.025,
    "magnesium-deficiency": 0.011,
    "scale-insect": 0.019,
    "ganoderma": 0.874321,
    "marasmius-palmivorus": 0.058679
  },
  "glcm_features": {"contrast_0": 2.31},
  "processing_ms": 350
}
```

**Semua angka JSON contoh di atas hanya dummy kontrak, bukan hasil aktual.** `glcm_features` kalau dikembalikan harus berisi seluruh fitur sesuai schema, bukan hanya satu contoh. `scores` harus berjumlah mendekati 1, mapping sama dengan model. Validasi Laravel bahwa `predicted_class` merupakan slug terdaftar, `confidence` finite antara 0 dan 1, dan status HTTP berhasil; simpan riwayat. Jika service mati/model belum tersedia, tampilkan gagal yang jelas; **jangan membuat prediksi acak/fallback dummy**. Jangan memperlakukan `confidence` sebagai akurasi eksperimen.

**`GET /model-info`** opsional: mengembalikan version, feature config, created_at, metrics yang dihasilkan training; tidak perlu endpoint `/train` untuk MVP.

## 7. Flow operasional

### A. Persiapan dataset (admin)
1. Seed enam `disorder_classes` tanpa mengarang saran pengobatan.
2. Import file per kelas: folder/CSV/CLI atau upload massal di UI sesuai opsi yang paling cepat.
3. Hitung gambar aktual, cek gambar rusak, checksum, duplikasi, provenance/source, serta label.
4. Pilih/simpan split **70/15/15 seed=42** pada manifest yang repeatable. Setelah split, jangan membuat gambar augmented mengalir ke val/test.
5. Ekstrak dan simpan fitur GLCM asli untuk halaman analisis (opsional; jika dibuat, pastikan pipeline identik).

### B. Training (Python CLI)
1. Baca manifest split, class mapping dan config.
2. Transform citra sesuai jalur RGB dan GLCM.
3. Training hybrid CNN+GLCM, augmentasi **train only**, early stopping/checkpoint.
4. Simpan artifact model, scaler/config, mapping label, `training_history.json`, dan `metrics.json`.
5. Evaluasi satu kali pada holdout test setelah model dipilih dari validation; simpan confusion matrix 6x6, metrics multiclass, per-class support; tampilkan jumlah data asli dan data augmentasi **secara terpisah**.
6. Jangan isi hasil evaluasi menggunakan angka tabel contoh pada proposal.

### C. Identifikasi (user/petani)
1. Upload satu gambar -> validasi Laravel dan simpan terpisah dari training dataset.
2. Laravel mengirim file ke FastAPI `/predict`.
3. Python memproses dua jalur + model hybrid dengan preprocessing/urutan fitur yang sama persis seperti training.
4. Laravel validasi respons, cocokkan kategori, simpan identifikasi dan tampilkan hasil + rekomendasi awal dari DB.
5. Riwayat dapat dibuka lagi oleh pengguna pemiliknya; admin sesuai akses yang sudah ditentukan.

### D. Mengubah dataset
- Menambah/menghapus gambar **tidak otomatis mengubah model yang sudah dilatih**.
- Tampilkan peringatan “Model belum dilatih ulang dengan perubahan dataset” bila versi manifest berbeda. Untuk MVP cukup informasi manual/status, tidak perlu event-driven retraining.

## 8. Struktur folder rekomendasi

```text
repo/
  app/Http/Controllers/           # ikuti struktur existing
  app/Models/
  database/migrations/
  database/seeders/
  resources/views/               # gunakan Blade / Veltrix existing
  routes/web.php
  docs/
    ANALISIS_SISTEM_KLASIFIKASI_SAWIT.md
  ml-service/
    app/main.py                  # FastAPI predict
    app/pipeline.py              # preprocessing dan GLCM satu sumber
    scripts/prepare_dataset.py
    scripts/train.py
    scripts/evaluate.py
    artifacts/                   # generated: ignore model besar dalam git
    requirements.txt
    README.md
  .env.example                   # PYTHON_SERVICE_URL, dst.
```

Jangan buat folder `ml-service` sebelum repo diperiksa. Jika sudah ada struktur Python tersendiri, gunakan yang ada. File dataset asli dan model binary tidak otomatis masuk git; `.gitignore` aman, pertahankan placeholder/README.

## 9. Urutan kerja untuk Codex (incremental, tidak melebar)

**Tahap 0 — Audit repo (wajib, tanpa refactor)**
- Baca `composer.json`, routes, middleware, auth Breeze, komponen Veltrix, migration users, role yang sudah ada, storage disk, coding convention.
- Laporkan temuan singkat dan **beda dari asumsi** di dokumen ini.
- Jangan membuat instalasi Laravel baru, jangan mengganti sidebar global/layout, jangan menghapus migration eksisting.

**Tahap 1 — Fondasi Laravel**
- Migrations yang diperlukan + models + seeder enam kelas, role sederhana bila belum ada.
- CRUD master gangguan/penanganan, CRUD/import dataset, validasi upload, storage, ringkasan jumlah kelas.
- Tambahkan menu ke sidebar existing; authorization sederhana.
- Tests fitur utama (upload salah format, data per kelas, akses role).

**Tahap 2 — Python feature pipeline + hybrid model**
- `requirements.txt` minimal dan README setup Windows/local.
- Fungsi `extract_glcm_features(image)` deterministik; konfigurasi/urutan fitur eksplisit, unit test dengan fixture sederhana.
- Dataset manifest, split konsisten, training hybrid Keras 2-input, evaluation; artifact metadata, error handling.
- Jangan membuat fake metrics. Pastikan dapat training dengan dataset asli setelah tersedia.

**Tahap 3 — Integrasi prediksi**
- FastAPI `/health`, `/predict`; Laravel HTTP client service wrapper.
- Form upload identifikasi, result, confidence, kelas + penanganan awal, riwayat milik pengguna.
- Test unit Laravel memakai `Http::fake()`; test Python untuk input invalid/shape/schema; uji integrasi nyata lokal jika model tersedia.

**Tahap 4 — kebutuhan sidang/polish**
- Halaman ringkasan fitur GLCM (angka aktual), model info, accuracy/precision/recall/F1/confusion matrix dari artifact real.
- Basic black box test sesuai proposal: login, upload citra, identifikasi, penanganan awal, riwayat, akses admin.
- Catat langkah eksperimen, seed, rasio split, jumlah data per kelas, library versions, config, keterbatasan dataset di README untuk reproduktibilitas.

**Definition of Done MVP:** login/role berjalan, dataset 6 kelas terkelola, fitur GLCM benar-benar dihitung, hybrid GLCM+CNN dilatih dan dievaluasi dengan angka nyata, model dapat dipanggil dari Laravel, prediksi serta penanganan awal tampil, riwayat tersimpan, bisa didemokan end-to-end.

## 10. Temuan proposal yang perlu diperhatikan, jangan disembunyikan

1. **Metode bukan perbandingan GLCM+SVM vs CNN:** Bab III §3.3.9 menyebut hybrid GLCM+CNN. Rancangan tensor fusion rinci belum ada; butuh persetujuan metodologi.
2. **Data source tidak seimbang:** Tabel 3.1 menyatakan 325 citra, khususnya Ganoderma 19 dan Marasmius 10; jumlah aktual harus diaudit. Rasio test 15% pada kelas kecil sangat terbatas.
3. **Contoh evaluasi pada Bab III §3.3.11 tidak otomatis hasil asli penelitian**, jangan tampilkan sebagai metrik sistem; sistem wajib menghitung hasil riil 6 kelas.
4. **Perumusan fitur tekstur:** contoh persamaan energy/homogeneity/entropy dalam proposal perlu diselaraskan dengan implementasi `scikit-image`; jangan asal menyamakan ASM dan Energy, atau mengubah rumus tanpa dokumentasi.
5. **Istilah:** enam *kelas gangguan*, mencakup hama, defisiensi, jamur, dan gejala fisiologis; jangan menyebut semuanya penyakit atau foto daun.
6. **Kebutuhan petani:** proposal use case mencakup upload, hasil, informasi penanganan dan riwayat; sisi admin mencakup dataset dan penanganan awal. Fitur ini lebih prioritas daripada training UI mewah.
7. **Penanganan awal adalah konten informasi**, bukan rekomendasi diagnosis definitif. Isi harus divalidasi bersama penyusun proposal/sumber bidang pertanian.
8. **Rasio split/augmentasi:** proposal 70/15/15 seed 42 dan augment hanya pada train; jangan mengubah diam-diam ke 80/20 atau augment semua folder.
9. **Kompabilitas sumber:** proposal menyebut Kaggle + data lapangan PT Meskom Agro Sarimas. Simpan provenance agar laporan penelitian konsisten.

## 11. Prompt singkat untuk Codex

> Baca `docs/ANALISIS_SISTEM_KLASIFIKASI_SAWIT.md` seluruhnya dan audit repo terlebih dahulu. Repo Laravel 11 ini **sudah memiliki** (atau diduga memiliki) Breeze dan layout/sidebar admin Veltrix; **jangan scaffold ulang** atau refactor besar. Implementasikan **Tahap 0 lalu Tahap 1 saja** terlebih dahulu, mengikuti arsitektur, tabel minimal, nama kelas, dan batas scope pada dokumen. Pastikan proposal memakai **hybrid GLCM + CNN**, bukan pengganti SVM. Laporkan file yang diubah, migration, routes, cara test, dan asumsi yang belum diverifikasi. Jangan mengarang evaluasi akurasi atau konten penanganan awal. Setelah Tahap 1 selesai barulah lanjut Tahap 2 atas instruksi berikutnya.

---

**Rujukan proposal:** Bab I §1.2–1.3; Bab II §2.2.4–2.2.7; Bab III §3.3.3–3.3.14; Bab III §3.4; Bab III §3.5.3–3.5.5 dan wireframe §3.6. Semua keputusan teknis spesifik (MobileNetV2, dua input concatenation, schema database, API) adalah **usulan implementasi** untuk membuat metode proposal operasional dengan biaya pengerjaan minimum.
