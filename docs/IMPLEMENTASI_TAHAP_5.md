# Tahap 5 — Training dan Versi Model

## Instalasi Windows / Laragon

Jalankan database Laragon dan gunakan konfigurasi database proyek yang sudah ada.
Arahkan web root Laragon ke folder public atau jalankan php artisan serve.
Dari root proyek:

~~~powershell
php artisan migrate
php artisan config:clear
php artisan queue:work model-training --queue=model-training --sleep=1 --timeout=0
~~~

Tambahkan ML_ACTIVATION_TOKEN dengan nilai acak privat yang sama di .env Laravel
dan di lingkungan proses API. PYTHON_SERVICE_URL tetap http://127.0.0.1:8001.
ML_PYTHON dapat menunjuk ke executable virtualenv jika lokasinya berbeda.
Pastikan konfigurasi Laravel telah dimuat ulang setelah perubahan .env.

Di terminal API, dari folder ml-service:

~~~powershell
.\.venv\Scripts\python.exe -m pip install -r requirements.txt
$env:ML_ACTIVATION_TOKEN = '<nilai yang sama dengan .env Laravel>'
.\.venv\Scripts\python.exe -m uvicorn api:app --host 127.0.0.1 --port 8001 --workers 1
~~~

Pakai satu proses API tanpa reload otomatis. Pemuatan kandidat terjadi di proses
API yang sama dengan prediksi. MODEL_ARTIFACTS secara default menunjuk ke
artifacts/active dari ml-service. Pertahankan folder itu untuk baseline penelitian
272 foto, accuracy 58,54% pada 41 foto. Laravel dan API memakai direktori run
yang sama di storage/app/private/experiments/runs. Jika path penyimpanan Laravel
diubah, atur ML_RUNS_ROOT pada API agar cocok. Untuk training penelitian,
virtualenv worker perlu bobot MobileNetV2 ImageNet di cache Keras atau akses
untuk mengunduhnya. Gunakan ML_DEMO=1 di kedua proses hanya untuk instalasi
fixture terisolasi dengan baseline demo. Mode demo memakai weights=none.

## Langkah admin

1. Buka **Dataset Citra**, impor foto, periksa label dan isi sumber. Gunakan ID
   kelompok yang sama secara konsisten untuk satu tanaman atau kejadian, termasuk
   lintas kelas. Isi catatan provenance bila kategori sumber belum cukup rinci.
2. Pilih **Buat Snapshot Dataset**. Tinjau jumlah per kelas, peringatan, dan
   masalah penghambat. Jika koleksi perlu dikoreksi, buat snapshot baru setelah
   perubahan. File snapshot merupakan salinan privat dengan inventaris, SHA-256,
   hash piksel hasil preprocessing dan split. Foto identifikasi tetap di
   riwayat petani.
3. Konfirmasi ketiga pemeriksaan, isi batas epoch, lalu pilih **Latih Model
   Baru**. Halaman **Training & Versi Model** menyediakan **Perbarui status**,
   epoch saat dilaporkan, hasil valid, dan unduhan log. Folder UUID per run
   menyimpan split dan referensi snapshot, konfigurasi, versi dependensi, model,
   metrik, log dan riwayat epoch. Simpan folder snapshot bersama folder run.
4. Pilih berdasarkan validation loss. Untuk perbandingan dengan data yang sama,
   gunakan snapshot yang sama. Baca hasil test sebagai laporan sesudah pemilihan.
   Sidik jari test mencakup checksum dan label. Perubahan sidik jari ditandai pada
   daftar run. Baseline historis memiliki evaluasi sendiri di **Model & Evaluasi**.
5. Klik **Aktifkan Model**. API memeriksa checksum, mapping, normalisasi, bentuk
   input/output, konsistensi laporan dan prediksi singkat. Setelah berhasil, API
   menyimpan pilihan aktif secara atomik dan mengalihkan permintaan baru.
   Laravel membaca kembali versi dari /health. Jika kandidat ditolak, versi
   sebelumnya tetap melayani. Aktifkan kandidat lama dari riwayat atau pilih
   **Aktifkan Kembali Baseline**. Aktivasi berjalan tanpa restart. Saat API
   dinyalakan ulang, pilihan tersimpan diperiksa kembali dan baseline dipakai
   jika versi tersimpan gagal dimuat. Riwayat identifikasi menyimpan hash dan
   penanda demo yang dikembalikan saat prediksi.

## Split dan pemulihan

Split memakai seed 42 dan target 70/15/15 per kelas. Jika kelompok tersedia,
alokasi kelompok meminimalkan deviasi dari target serta mensyaratkan seluruh
kelas terwakili pada tiap split. Komposisi aktual mengikuti ukuran kelompok dan
pembulatan. Jika kelompok tidak diketahui, foto tersebut diperlakukan sebagai
unit terpisah. Checksum tidak mendeteksi tanaman yang sama atau foto hampir
identik. Snapshot yang gagal memenuhi batasan perlu ditinjau sebelum training.

Worker memperbarui reservasi antrean tiap 10 detik. Jika worker berhenti paksa,
Python keluar setelah heartbeat absen sekitar 90 detik bila masih berjalan.
Worker yang kembali menandai pekerjaan gagal setelah reservasi kedaluwarsa
sekitar 120 detik dari pembaruan terakhir. Mulai run baru dari snapshot yang sama.
Batas satu run adalah dua jam. Kunci proses juga mencegah proses Python yatim
dan proses pengganti melatih bersamaan. Jadwalkan retensi atau pencadangan
snapshot dan run sesuai kapasitas penyimpanan; penghapusan dari UI belum tersedia.

## Verifikasi fixture

Jalankan dari root proyek dengan pdo_sqlite tersedia dan akses localhost:

~~~powershell
.\ml-service\.venv\Scripts\python.exe tests/integration/stage5_smoke.py
~~~

Skrip membuat SQLite dan penyimpanan sementara, menjalankan Laravel/PHP,
Uvicorn dan worker pada loopback, dan memakai baseline demo yang ada di
ml-service/artifacts/demo. Jika perlu, buat baseline demo dengan create_demo.py
mengikuti panduan Tahap 3. Seluruh foto training dihasilkan oleh skrip.

## Hasil verifikasi 6 November 2026

- Laravel/Pest: 36 lulus, 117 assertions, 1 integrasi opt-in Tahap 3 dilewati.
- Python unittest: 13 lulus. Prediksi baseline terverifikasi HTTP 200 dan evaluasi tetap 58,54%.
- Kompilasi Blade berhasil. Pemeriksaan visual manual di browser belum dilakukan.
- Smoke HTTP Windows/Laragon lulus dengan 18 foto sintetis dan dua epoch. Snapshot tetap bisa dilatih setelah foto dataset dihapus. Prediksi baseline demo berjalan saat epoch pertama, kandidat rusak ditolak, versi valid dipulihkan setelah API dinyalakan ulang, rollback berhasil, dan antrean pulih setelah worker dihentikan paksa.

## Kondisi awal untuk simulasi dari nol

Database lokal telah diisi dengan 272 foto final dari curated-20261106. Foto
HEIC dan file yang melebihi batas audit diwakili PNG 128x128 dengan piksel
preprocessing yang identik. Arsip asli tetap di folder curated-20261106.
Sumber per foto dan ID kelompok tanaman belum tercatat.

Dari root proyek, jalankan `powershell -ExecutionPolicy Bypass -File .\ml-service\start-api.ps1`
untuk memulai API dan memakai token dari .env Laravel. File
artifacts/active/START_WITHOUT_MODEL membuat API mulai tanpa memuat baseline
ketika belum ada versi aktif yang disimpan. Setelah admin melatih dan
mengaktifkan run, versi tersebut dimuat kembali pada startup. Baseline asli
masih tersedia melalui tombol Aktifkan Kembali Baseline.

Untuk memindahkan kondisi awal ke PC lain, sertakan dump database dan
storage/app/private/dataset, serta file penanda START_WITHOUT_MODEL.
