# Audit dan implementasi Tahap 0–1

Laravel ^11.31, Breeze ^2.2 dan Blade Veltrix sudah tersedia. Auth menggunakan routes/auth.php; dashboard memakai templates.admin. Tidak ditemukan role, tabel domain, atau pipeline Python. Disk local berada di storage/app/private; dipakai untuk dataset dengan preview khusus admin. CSS/JS Veltrix yang ada dipertahankan. composer.lock sudah untracked sebelum pekerjaan dan tidak diubah.

## Perubahan
- Migration tambahan users.role (default petani), disorder_classes, dataset_images. Migration lama dipertahankan.
- Enam kategori tetap dari seeder idempoten; deskripsi, nama ilmiah, risiko dan penanganan dapat diedit. Tambah/hapus kategori sengaja tidak disediakan agar mapping enam kelas tetap konsisten.
- Dataset: impor massal melalui form, filter, preview privat, ubah label/sumber, hapus, hitungan aktual tiap kelas, checksum unik. JPEG/PNG maksimal 5 MB, 30 berkas/request. Batas upload PHP tetap berlaku.
- Middleware admin dan menu pada sidebar existing. Registrasi publik tetap menghasilkan petani dan tidak dapat memilih role.
- Belum membuat tabel identifications, fitur GLCM atau model: tabel tersebut belum dipakai Tahap 1; dibuat saat implementasi pipeline/integrasi.

## Menjalankan
1. `php artisan migrate`
2. `php artisan db:seed` (hanya kategori, tidak mengarang penanganan).
3. Untuk akun demo lokal, isi DEMO_ADMIN_EMAIL dan DEMO_ADMIN_PASSWORD di .env, lalu `php artisan db:seed --class=LocalAdminSeeder`. Akun existing tidak diubah.
4. Login lalu buka /disorders dan /dataset. Tidak perlu storage:link.

## Verifikasi
Feature test tambahan: seeder berulang, akses role, impor dan metadata, hitungan kelas, filter, preview, ubah label, hapus file, penolakan format salah dan duplikasi. phpunit.xml memakai SQLite in-memory agar tidak menyentuh database aplikasi.

Data asli belum diimpor dan jumlah proposal tidak dijadikan konstanta. Tidak ada training, prediksi atau metrik buatan. Migration database aplikasi belum dijalankan otomatis.

Hasil pengujian: 25 passed, 68 assertions. Perintah pada PHP lokal yang driver SQLite-nya belum aktif:
`php -d extension=pdo_sqlite -d extension=sqlite3 vendor/pestphp/pest/bin/pest`
Pint berhasil merapikan PHP; route:list dataset dan view:cache berhasil. Pemeriksaan visual browser belum dilakukan.
