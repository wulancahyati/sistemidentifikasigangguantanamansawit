# Tahap 4 — demonstrasi dan pengujian sidang

## Menjalankan
Ikuti IMPLEMENTASI_TAHAP_3.md untuk Laravel dan API. API tetap bind 127.0.0.1.
Untuk preprocessing saja, model tidak diperlukan:
```powershell
cd ml-service
.\.venv\Scripts\python.exe -m uvicorn api:app --host 127.0.0.1 --port 8001
```
Laravel memakai PYTHON_SERVICE_URL=http://127.0.0.1:8001. Setelah mengubah .env,
jalankan php artisan config:clear. Login admin, buka Model & Evaluasi,
pilih JPEG/PNG lalu Hitung fitur GLCM. Preview RGB 128x128, grayscale dan 24
angka aktual ditampilkan. Upload tidak disimpan sebagai dataset/riwayat.
Angka tersebut adalah fitur mentah sebelum normalisasi, bukan confidence.
Endpoint /preprocess memakai rgb() dan extract_glcm_features() dari pipeline.py.
Laravel membatasi admin, 10 permintaan/menit, ukuran 5 MB dan dimensi 5000x5000.
API juga memverifikasi format, isi, ukuran dan dimensi. Jangan mengekspos API
ke internet; endpoint internal tidak memiliki autentikasi sendiri.

## Skenario black box
| Skenario | Hasil yang diharapkan |
|---|---|
| Buka menu privat tanpa login | Dialihkan ke login |
| Petani membuka dataset/kategori/model atau POST preprocessing | 403 |
| Admin membuka dashboard | Hitungan database aktual, pintasan sesuai role |
| Impor JPEG/PNG berlabel | Gambar dan metadata tersimpan, tidak training otomatis |
| Impor duplikat/file non-gambar | Ditolak, pesan validasi |
| Preprocessing JPEG/PNG tanpa model | Dua preview dan tepat 24 fitur aktual |
| Preprocessing file rusak/lebih dari batas | Ditolak |
| Python mati saat preprocessing | Pesan layanan tidak dapat dihubungi |
| Respons fitur tidak konsisten | Ditolak, tidak tampil sebagai hasil valid |
| Identifikasi dengan dummy opt-in | Hasil dan riwayat bertanda mode uji |
| Model hilang/tidak konsisten | Prediksi gagal tanpa fallback |
| Akun lain membuka detail/gambar riwayat | 403 |
| Belum ada evaluasi penelitian | Kondisi kosong, tanpa angka contoh |

## Checklist eksperimen setelah konfirmasi data
- Catat keputusan label, provenance, duplikasi dan kelompok tanaman/kejadian.
- Jangan ubah koleksi konflik sebelum persetujuan pemilik data.
- Bekukan dataset, simpan inventaris dan sumber; ekspor gambar privat Laravel
  beserta label/sumber bila digunakan. Ekspor otomatis belum tersedia.
- Cegah foto identik atau satu kelompok biologis melintasi split.
- Prepare manifest seed42, target 70/15/15; periksa pembulatan/support per kelas.
- Training hybrid MobileNetV2 + 24 GLCM; normalisasi hanya train, augmentasi
  hanya train dan hitung ulang GLCM dari gambar augmentasi yang sama.
- Gunakan folder run baru; catat parameter, dependensi dan riwayat training.
- Pilih model dengan validation, evaluasi test setelah pemilihan selesai.
- Pasang model beserta seluruh mapping/config/normalisasi konsisten, tanpa
  marker DEMO; restart API dan verifikasi versi serta prediksi.
- Jangan menyamakan confidence dengan akurasi penelitian.

## Status dan pekerjaan tersisa
Demonstrasi fitur sudah tersedia. Model & Evaluasi menyajikan metrik test, confusion
matrix dan riwayat epoch jika artifacts konsisten dengan checksum model/history.
Mode dummy dan artifacts yang hilang atau tidak konsisten menampilkan kondisi kosong.
Training UI dan pengelolaan aktivasi versi merupakan tambahan Tahap 5 yang belum
tersedia.
Pemeriksaan visual lengkap setelah login masih perlu dilakukan.

Verifikasi perubahan preprocessing: 33 tes Laravel lulus, 100 assertions;
1 integrasi HTTP opt-in dilewati. Tiga tes API Python lulus (termasuk inferensi
dummy dan ekstraksi fitur tanpa model). Kompilasi Blade berhasil.

## Eksperimen dataset 6 November 2026
Arsip bersih 272 foto setelah keputusan duplikasi pengguna. Manifest
manifest-20261106.json memakai seed 42 dan split 190 train, 41 validation,
41 test. Sumber per foto dan kelompok tanaman tidak tercantum di arsip.
Audit mencakup duplikat file dan piksel setelah preprocessing.
Run artifacts/run-20261106 memakai MobileNetV2 ImageNet dan 24 fitur GLCM,
TensorFlow 2.21.0, NumPy 2.2.6, batch 16, batas 30 epoch dan early stopping
patience 5. Training berhenti pada epoch 12 dan memulihkan bobot epoch 7
berdasarkan validation loss. Accuracy test 24/41 (58,54%). Laporan per kelas,
macro/weighted dan confusion matrix disimpan pada metrics.json. Kelas
Marasmius hanya memiliki 3 sampel test, sehingga metriknya kurang stabil.
