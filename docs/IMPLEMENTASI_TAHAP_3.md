# Tahap 3 — integrasi prediksi

API memakai preprocessing `pair` dari pipeline yang sama dengan training. Folder aktif
harus berisi model.keras, class_names.json, feature_config.json, normalization.json.
Mapping, konfigurasi, normalisasi dan bentuk kedua input divalidasi saat startup.
Versi pada riwayat adalah SHA256 model; metadata tidak diduplikasi dalam tabel model.
Restart API setelah mengganti artifacts. Jika artifacts gagal dimuat, /health menjelaskan
kondisinya dan /predict mengembalikan 503, tanpa fallback.

## Windows (PowerShell, root proyek)
```
cd ml-service
.venv\Scripts\python.exe -m pip install -r requirements.txt
$env:MODEL_ARTIFACTS='artifacts/active'
.venv\Scripts\python.exe -m uvicorn api:app --host 127.0.0.1 --port 8001
```
Terminal Laravel di root proyek:
```
php artisan migrate
php artisan db:seed --class=DisorderClassSeeder
php artisan serve
```
Isi `.env`: PYTHON_SERVICE_URL=http://127.0.0.1:8001 dan
PYTHON_SERVICE_TIMEOUT=30. Jalankan `php artisan config:clear` bila konfigurasi dicache.
Login lalu buka Identifikasi & Riwayat. Admin juga dapat menguji; setiap akun hanya
membaca riwayat dan gambar miliknya sendiri. Kegagalan prediksi ditampilkan pada form
dan tidak disimpan sebagai hasil sukses. Upload tidak masuk dataset penelitian.

## Demo eksplisit
Dari ml-service, jalankan terpisah:
```
.venv\Scripts\python.exe create_demo.py
$env:MODEL_ARTIFACTS='artifacts/demo'
$env:ML_DEMO='1'
.venv\Scripts\python.exe -m uvicorn api:app --host 127.0.0.1 --port 8001
```
Script melatih satu epoch pada gambar sintetis sementara dengan weights=none,
tanpa membaca data penelitian dan tanpa menghitung metrik evaluasi penelitian.
Folder diberi marker DEMO sebelum training. API menolak folder tersebut tanpa
ML_DEMO=1, dan menolak mode demo untuk folder tanpa marker. API, hasil dan riwayat
menandai: “Mode uji — model dummy, bukan hasil identifikasi valid”. Confidence
adalah skor belum terkalibrasi, bukan akurasi penelitian.

## Model asli setelah dataset final
Konfirmasi label, provenance dan duplikasi terlebih dahulu. Baru gunakan CLI
prepare/train/evaluate existing dengan folder run baru. Jangan memakai dataset
konflik saat ini. Salin seluruh artifacts run terpilih ke artifacts/active tanpa
marker DEMO, hapus variabel ML_DEMO, lalu restart layanan. Riwayat lama mempertahankan
versi dan status demo. Penanganan diambil dari database; konten kosong ditandai belum
tersedia. Penggantian model tidak mengubah riwayat lama.

## Verifikasi
Python: `.venv\Scripts\python.exe -m unittest discover -s . -v`.
Laravel: `php -d extension=pdo_sqlite -d extension=sqlite3 vendor/pestphp/pest/bin/pest`.
Pengujian tambahan Http::fake memeriksa penyimpanan demo, kepemilikan detail/gambar,
respons gagal/tidak konsisten dan upload bukan gambar.

Audit 5 November 2026: AGENTS.md tidak ditemukan di root, instruksi RTK yang
diberikan telah dibaca. vendor/autoload.php ada dan artisan route:list berhasil,
tetapi runner Pest melaporkan tidak dapat membuka bootstrap. Instalasi dependency
API terhambat DNS jaringan ke indeks pip; karena itu API dan integrasi HTTP lokal
belum terbukti berjalan. Jangan menyamakan kode integrasi dengan model penelitian
valid. Tidak ada split final, training penelitian, perubahan label, atau commit.

## Pembaruan verifikasi
Dependensi API berhasil dipasang dari terminal pengguna. Pest berjalan setelah
menggunakan akses normal di luar pembatasan eksekusi: autoload tidak hilang.
29 tes Laravel lulus (91 assertions), termasuk integrasi HTTP nyata ke FastAPI
localhost port 18001 dengan model demo: upload, simpan hasil, detail dan gambar.
Pint berhasil merapikan berkas PHP. Model dummy satu epoch dibuat terpisah di
artifacts/demo, tanpa metrik evaluasi penelitian. API dummy berhasil memprediksi;
tes menolak gambar rusak, ukuran berlebih dan model demo tanpa opt-in.

Untuk mengulang tes integrasi Laravel, jalankan API demo seperti di atas (gunakan
port 18001), lalu di terminal root:
```
$env:SAWIT_LIVE_DEMO_URL='http://127.0.0.1:18001'
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/pestphp/pest/bin/pest
Remove-Item Env:SAWIT_LIVE_DEMO_URL
```
Tanpa variabel tersebut, tes HTTP nyata dilewati; tes Http::fake tetap berjalan.
Database pengujian memakai SQLite in-memory. Database aplikasi tidak dimigrasi
oleh pengujian; jalankan migrate sebelum memakai form pada aplikasi sebenarnya.

Hasil akhir Python: 8 tes lulus, termasuk dua tes API dan training/evaluasi dummy sementara. Server demo pengujian sudah dihentikan. Pemeriksaan visual browser belum dilakukan.
