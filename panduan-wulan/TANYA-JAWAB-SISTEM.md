# Tanya-jawab sistem klasifikasi sawit untuk Wulan

Mulai dari bagian yang ingin kamu tanyakan. Panduan ini memakai contoh dari sistem yang sudah didemokan.

- [Menyalakan sistem](#1-menyalakan-sistem)
- [Menu dan penyimpanan foto](#2-menu-dan-penyimpanan-foto)
- [Snapshot dan pembagian dataset](#3-snapshot-dan-pembagian-dataset)
- [Training, epoch, dan versi model](#4-training-epoch-dan-versi-model)
- [Library, CNN, GLCM, dan bobot](#5-library-cnn-glcm-dan-bobot)
- [Cara kerja identifikasi](#6-cara-kerja-identifikasi)
- [Membaca hasil dan menjelaskannya di skripsi](#7-membaca-hasil-dan-menjelaskannya-di-skripsi)

## 1. Menyalakan sistem

**Apa yang perlu dipasang di PC?**  
Laragon dengan PHP 8.2 dan MySQL, Composer untuk dependensi Laravel, serta Python 64-bit dengan virtual environment dan dependensi dari `ml-service/requirements.txt`. Node.js dan npm diperlukan bila aset frontend perlu dibangun ulang. Panduan perintah berikut mengasumsikan proyek sudah disiapkan di PC.

**Apa yang harus dijalankan?**  
Klik **Start All** di Laragon agar MySQL berjalan. Buka tiga terminal PowerShell. Di masing-masing terminal, masuk ke folder proyek.

```powershell
cd C:\laragon\www\klasifikasi-sawit
```

**Terminal 1 - Laravel, untuk membuka aplikasi web**

```powershell
php artisan serve
```

**Terminal 2 - API Python, untuk preprocessing, identifikasi, dan aktivasi model**

```powershell
powershell -ExecutionPolicy Bypass -File .\ml-service\start-api.ps1
```

**Terminal 3 - Worker Laravel, untuk menjalankan antrean training**

```powershell
php artisan queue:work model-training --queue=model-training --sleep=1 --timeout=0
```

Biarkan terminal yang diperlukan tetap terbuka. Buka [aplikasi lokal](http://127.0.0.1:8000) dan login. Gunakan akun admin untuk mengelola dataset dan training.

**Kenapa terminal worker diam?**  
Worker menunggu pekerjaan. Training baru masuk antrean setelah admin mengeklik **Latih Model Baru**. Kalau hanya ingin identifikasi dengan model yang sudah aktif, cukup MySQL, Laravel, dan API Python. Training yang sedang berjalan perlu worker tetap menyala.

**Kalau pindah ke PC lain, apa yang perlu ikut?**  
Untuk membawa isi Dataset Citra dan akun yang sudah ada, sertakan dump MySQL serta folder `storage/app/private/dataset`. Bawa juga foto riwayat jika riwayat lama perlu dibuka. Untuk membawa versi model hasil training, sertakan folder `storage/app/private/experiments`. Model baseline berada di `ml-service/artifacts/active`. Buat konfigurasi `.env` untuk PC tujuan dan jalankan `php artisan migrate` setelah database siap. Untuk aktivasi, Laravel dan API memakai token yang sama. Skrip `start-api.ps1` membacanya dari `.env`.

## 2. Menu dan penyimpanan foto

| Menu | Fungsinya |
| --- | --- |
| **Dashboard** | Ringkasan dan pintasan sesuai peran pengguna. |
| **Kelola Petani** | Admin mengelola akun petani. |
| **Kategori Gangguan** | Admin melihat enam kelas model dan mengedit informasi seperti nama ilmiah, tingkat risiko, atau penanganan awal. |
| **Dataset Citra** | Admin melihat, mencari, menambah, mengedit, dan menghapus foto berlabel untuk bahan training. |
| **Training & Versi Model** | Admin memilih snapshot, memulai training, melihat hasil, dan mengaktifkan versi. |
| **Model & Evaluasi** | Admin melihat informasi model dan mencoba demonstrasi preprocessing & GLCM. |
| **Identifikasi** | Pengguna yang login mengunggah foto untuk diprediksi dan melihat riwayat miliknya. |

**Apa arti isian di Tambah Foto?**

| Isian | Isi dengan apa? |
| --- | --- |
| **Kelas*** | Label yang sudah diketahui, misalnya Ganoderma. Semua foto yang dipilih sekaligus memakai kelas yang sama. |
| **Sumber** | Pilih Kaggle, Lapangan, atau Lainnya sesuai asal foto. Boleh kosong saat menyimpan. Lengkapi sebelum membuat snapshot yang siap untuk training. |
| **Kelompok foto** | Kode yang sama untuk foto dari tanaman atau kejadian yang sama, misalnya `SAWIT-017`. Boleh kosong jika belum diketahui. |
| **Catatan sumber** | Keterangan tambahan, misalnya nama koleksi atau lokasi pengambilan. Opsional. |
| **File foto*** | Wajib untuk foto baru. Pilih satu sampai 30 foto JPEG atau PNG, maksimal 5 MB per file. |

**Masuk tabel mana setelah klik Simpan?**  
Setiap foto membuat satu baris di `dataset_images`. Tabel menyimpan kelas, nama file, lokasi file, sumber, kelompok, dan checksum. File gambarnya berada di `storage/app/private/dataset`. Pilihan kelas berasal dari tabel `disorder_classes`.

**Foto yang baru ditambah langsung masuk data uji atau validasi?**  
Foto baru masuk Dataset Citra dulu. Pembagian dibuat saat membuat snapshot. Jika kolom `split` terisi pada foto yang sudah diimpor sebelumnya, itu catatan pembagian lama. Training dari halaman admin membaca `split.json` milik snapshot yang dipilih.

## 3. Snapshot dan pembagian dataset

**Snapshot itu apa?**  
Snapshot adalah salinan tetap dari foto dan informasi dataset pada saat tombol **Buat Snapshot Dataset** diklik. Kalau kamu menambah atau menghapus foto setelahnya, perubahan itu baru masuk saat membuat snapshot baru.

**Siapa yang mengerjakannya?**  
Laravel menyalin foto, label, sumber, dan kode kelompok. Python memeriksa file rusak, duplikat, kelengkapan sumber, dan jumlah foto per kelas. Kalau lolos, Python membuat pembagian dengan target 70% latih, 15% validasi, dan 15% uji menggunakan seed 42. Laravel menampilkan hasilnya.

**Kenapa ada kode kelompok?**  
Supaya foto dari pohon atau kejadian yang sama ditempatkan di bagian yang sama, misalnya seluruhnya di latih. Untuk foto yang kelompoknya belum diketahui, sistem belum bisa memastikan pemisahan berdasarkan tanaman. Periksa dan catat keterbatasan itu saat konfirmasi kesiapan dataset.

**Apa beda tiga bagian data?**

| Bagian | Contoh snapshot 272 foto | Kegunaan |
| --- | ---: | --- |
| Latih | 190 | Model belajar dan bobot diperbarui. |
| Validasi | 41 | Model diperiksa setiap epoch. Loss validasi membantu memilih bobot terbaik. |
| Uji | 41 | Bobot terpilih dinilai untuk mendapat hasil evaluasi akhir. |

**Disimpan di mana?**  
Di `storage/app/private/experiments/snapshots/<ID>`. Isinya salinan `images/`, daftar `inventory.json`, hasil pemeriksaan `audit.json`, dan `split.json` jika audit lolos. ID unik membedakan snapshot, sedangkan halaman admin menampilkan label tanggal dan jumlah foto. Jika ingin dua run memakai pembagian foto yang sama, pilih snapshot yang sama.

## 4. Training, epoch, dan versi model

**Bagaimana urutan klik dari browser?**  
**Dataset Citra → Buat Snapshot Dataset → periksa hasil audit → konfirmasi label, sumber, dan kelompok → isi Batas epoch → Latih Model Baru.** Untuk uji alur cepat, pilih 1 epoch. Gunakan konfigurasi yang akan dilaporkan jika menjalankan eksperimen skripsi.

**Apa itu epoch dan batch?**  
Epoch adalah satu putaran lengkap melalui semua foto latih. Batch adalah kelompok kecil foto yang diproses dalam satu langkah latihan. Pipeline proyek menggunakan batch 16. Kalau ada 190 foto latih dan training benar-benar berjalan 10 epoch, jalur CNN dan GLCM sama-sama memproses 1.900 contoh latih. Itu 190 foto yang dipakai dalam 10 putaran, di luar pemrosesan untuk normalisasi, validasi, dan uji.

**Kenapa foto yang sama bisa mendapat skor berbeda di epoch berikutnya?**  
Lapisan klasifikasi sudah memperbarui bobotnya. Saat latihan, foto juga bisa diputar atau dibalik untuk memberi variasi. Untuk foto validasi, sistem memakai tampilan yang sama sehingga perubahan skor berasal dari perubahan bobot.

**Kapan training berhenti dan mana epoch terbaik?**  
Angka di **Batas epoch** adalah batas maksimum. Sistem melihat **loss validasi**, yaitu ukuran kesalahan skor model terhadap label asli di foto validasi. Jika nilai terbaik belum terlampaui selama lima epoch, *early stopping* menghentikan latihan. Model memakai bobot dari epoch dengan loss validasi terendah. Contoh baseline dilatih sampai epoch 12 dari batas 30, lalu memakai bobot epoch 7 untuk diuji.

**Bagaimana tahu training sudah selesai?**  
Di **Training & Versi Model → Riwayat Training → Lihat Detail**, klik **Perbarui status**. Urutannya **Antre → Menyiapkan data → Training → Evaluasi → Selesai**. Jika tetap **Antre**, cek worker. Jika **Gagal**, buka **Log training**. Terminal worker tetap tersedia untuk pekerjaan berikutnya setelah satu run selesai.

**Run, versi model, dan model aktif bedanya apa?**  
Run adalah satu percobaan training. Versi model adalah hasil yang disimpan dari run yang berhasil. Model aktif adalah versi yang dipakai untuk foto identifikasi berikutnya. Klik **Lihat Detail → Aktifkan Model** untuk memilih versi. Kalau mau pindah ke hasil training lain, buka detail run yang diinginkan. Satu model aktif melayani identifikasi pada satu waktu. Baseline adalah sebutan untuk model penelitian awal.

## 5. Library, CNN, GLCM, dan bobot

**Apa itu library dan siapa mengerjakan apa?**  
Library adalah kumpulan alat siap pakai. Python adalah bahasa yang dipakai untuk memanggil alat-alat itu. Laravel adalah kerangka aplikasi web berbasis PHP. API adalah jalur komunikasi yang dipakai Laravel untuk mengirim foto dan menerima hasil dari Python.

| Nama | Jenis dan tugasnya |
| --- | --- |
| **FastAPI** | Library Python yang menyediakan jalur seperti `/predict` untuk menerima foto dan mengirim hasil. |
| **Pillow** | Library Python yang membuka foto, mengoreksi orientasi, dan menyiapkan RGB 128 × 128 piksel serta versi abu-abu. Di kode diimpor lewat `PIL`. |
| **MobileNetV2 / CNN** | Rancangan jaringan saraf untuk mengambil ciri visual dari gambar RGB. TensorFlow/Keras menjalankannya. Training penelitian memakai bobot awal ImageNet yang dibekukan. |
| **GLCM** | Metode untuk membaca tekstur dari pasangan piksel abu-abu yang bertetangga. |
| **scikit-image dan NumPy** | Library yang membantu membuat matriks GLCM dan menghitung nilainya. Rumus entropy ditulis di pipeline dan dihitung dengan NumPy. |
| **Keras dan TensorFlow** | Keras menyusun serta melatih model lewat `tf.keras`. TensorFlow menjalankan perhitungannya. |
| **scikit-learn** | Membantu menghitung hasil evaluasi seperti confusion matrix dan laporan metrik per kelas. |

**Apa sebenarnya yang terjadi di dalam model?**

```text
Foto berlabel -> Pillow menyiapkan foto
  |-> Gambar RGB -> CNN MobileNetV2 -> ciri visual
  |-> Gambar abu-abu -> GLCM -> 24 ciri tekstur -> normalisasi
Keras Concatenate menyambung kedua daftar angka
  -> Dense 64 mengolah gabungan ciri
  -> Dense 6 memberi enam skor kelas dengan softmax
```

Saat training, sistem membandingkan skor dengan label asli dan memakai Adam untuk menyesuaikan bobot lapisan klasifikasi. Saat identifikasi, lapisan yang sama memakai bobot tersimpan. `Concatenate` menyambung daftar angka, sementara lapisan `Dense` melakukan perkalian dengan bobot, penjumlahan, dan pengolahan lanjutan.

**Angka di Demonstrasi preprocessing & GLCM itu apa?**  
Itu 24 nilai tekstur mentah dari satu foto. Sistem menghitung enam fitur pada empat arah, yaitu 0°, 45°, 90°, dan 135°. Contrast mengukur beda terang-gelap dengan selisih kuadrat. Dissimilarity memakai selisih langsung. Correlation mengukur hubungan terang-gelap tetangga, energy mengukur konsentrasi pasangan, homogeneity mengukur kemiripan, dan entropy mengukur keragaman. Misalnya `dissimilarity_0 = 12,46` berarti rata-rata selisih piksel bertetangga secara mendatar sekitar 12,46 tingkat abu-abu. Demo ini berjalan tanpa model aktif.

**Terus bobotnya yang mana?**  
Fitur adalah angka yang dihitung dari foto. Bobot adalah angka yang dipelajari model untuk menentukan pengaruh gabungan ciri terhadap hasil. Sebagai ilustrasi sederhana, jika fitur tekstur bernilai 0,6 dan bobotnya 1,5, hasil kalinya 0,9 sebelum dijumlahkan dengan kontribusi ciri lain. Model asli memakai banyak ciri dan lapisan. Arsitektur serta bobot disimpan di `model.keras`. Statistik normalisasi GLCM dan urutan kelas disimpan bersama artifacts run. File run berada di `storage/app/private/experiments/runs/<ID>`.

## 6. Cara kerja identifikasi

**Foto unggahan dicek lagi ke Dataset Citra?**  
Foto baru dikirim dari Laravel ke API Python. Python menjalankan preprocessing yang sama, menghitung tekstur, lalu model aktif mengambil ciri visual dan menggabungkannya dengan tekstur. Model memberi skor untuk enam kelas dan memilih skor tertinggi. Prosesnya memakai bobot tersimpan tanpa membuka kembali foto latih.

**Apa yang disimpan setelah hasil keluar?**  
Laravel menampilkan kelas, confidence, dan informasi terkait kelas. Hasil serta versi model dicatat di tabel `identifications`. Foto identifikasi tersimpan privat untuk riwayat akun. Foto baru masuk dataset training jika admin mengunggahnya lewat menu Dataset Citra.

**Kenapa muncul Model belum tersedia?**  
Cek apakah terminal API Python berjalan dan apakah versi aktif terlihat di halaman Training & Versi Model. Jika belum ada versi aktif, buka detail run berstatus **Selesai** dan klik **Aktifkan Model**. Menyelesaikan training saja belum memilih model untuk identifikasi.

## 7. Membaca hasil dan menjelaskannya di skripsi

| Istilah | Artinya |
| --- | --- |
| **Confidence** | Skor kelas pilihan untuk satu foto, misalnya Ganoderma 78%. |
| **Akurasi validasi** | Persentase foto validasi yang diklasifikasikan dengan benar. |
| **Loss validasi** | Ukuran kesalahan skor terhadap label asli pada data validasi. Semakin kecil, semakin baik menurut kriteria pemilihan bobot proyek. |
| **Akurasi uji** | Persentase foto uji yang diprediksi benar setelah bobot terbaik dipilih. |
| **Confusion matrix** | Baris ke bawah menunjukkan kelas asli. Kolom ke samping menunjukkan prediksi. Diagonal menunjukkan prediksi benar. |
| **Precision / recall / F1 / support** | Precision melihat ketepatan prediksi sebuah kelas. Recall melihat berapa banyak foto asli kelas itu dikenali. F1 merangkum keduanya. Support adalah jumlah foto uji pada kelas tersebut. |

**65,85% atau 58,54% yang benar?**  
Run baru dengan 1 epoch mendapat **akurasi uji 65,85%** dari 27 benar di antara 41 foto uji. Pada run yang sama, **akurasi validasi 58,54%**. Baseline lama juga memperoleh **akurasi uji 58,54%**, yaitu 24 benar dari 41 foto uji. Selalu sebutkan run dan jenis data saat menyebut angka. Cocokkan sidik jari data uji sebelum membandingkan run. Pilih bobot berdasarkan hasil validasi dan laporkan data uji sebagai evaluasi akhir.

**Apa yang perlu disesuaikan dengan proposal?**  
Proposal mencatat 325 foto, 50 epoch, dan batch 32. Eksperimen baseline memakai 272 foto, batas 30 epoch, dan batch 16. Target split 70/15/15 serta seed 42 sama. Proposal menyebut SplitFolders, sedangkan eksperimen memakai pembagian per kelas di pipeline proyek. Catat konfigurasi yang benar-benar dijalankan. Selisih jumlah foto per kelas belum sepenuhnya terjelaskan hanya dari catatan duplikasi. Identitas kelompok tanaman dan sumber per foto juga belum tercatat lengkap pada arsip penelitian.

**Kalimat ringkas saat demo**

> Saya mulai dengan membuat snapshot agar foto dan pembagiannya tersimpan. Worker menjalankan training dari snapshot itu. Model belajar dari ciri visual MobileNetV2 dan ciri tekstur GLCM, lalu bobot terbaik dipilih berdasarkan loss validasi. Setelah saya aktifkan versi modelnya, foto baru diprediksi menggunakan bobot yang sudah disimpan.

## Referensi di proyek

- [Panduan menjalankan training dan versi model](../docs/IMPLEMENTASI_TAHAP_5.md)
- [Catatan eksperimen baseline](../docs/IMPLEMENTASI_TAHAP_4.md)
- [Kode preprocessing dan training](../ml-service/pipeline.py)
- [Kode API dan prediksi](../ml-service/api.py)
