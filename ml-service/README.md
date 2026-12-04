# Tahap 2 — hybrid GLCM + CNN

Tidak ada API/prediksi web. Laravel, Breeze, Veltrix dan Tahap 1 tidak diubah.
Audit: seeder enam kelas konsisten, route admin memakai EnsureAdmin, dataset privat,
checksum upload unik. Storage aktual kosong; belum ada pipeline Python sebelumnya.
Audit singkat ini bukan audit keamanan penuh. Dataset proposal bukan dataset aktual.

## Windows lokal
Pasang Python 3.11 64-bit, lalu dari folder ml-service:
```
py -3.11 -m venv .venv
.venv\Scripts\Activate.ps1
python -m pip install -r requirements.txt
python -m unittest -v
python pipeline.py prepare --root data --source "Sumber aktual dan rincian koleksi" --manifest manifest.json
python pipeline.py train --manifest manifest.json --artifacts artifacts/run1
python pipeline.py evaluate --manifest manifest.json --artifacts artifacts/run1
```
Folder data berisi enam subfolder sesuai CLASSES di pipeline.py (slug seeder).
Jangan mengganti sumber aktual dengan sumber yang diasumsikan dari kelas. Untuk
koleksi campuran, isi deskripsi provenance yang memetakan koleksi/file ke sumber;
manifest menyimpan deskripsi itu pada setiap baris. Ekspor dataset Laravel perlu
menyalin file privat ke folder berlabel dan mempertahankan catatan sumber secara manual.
Tidak ada akses database otomatis. Jangan commit dataset, manifest berpath lokal,
atau artifacts. ImageNet diunduh oleh Keras pada training pertama; --weights none
adalah eksperimen dari awal, bukan transfer learning dan harus dilaporkan terpisah.

## Metodologi
RGB: EXIF transpose, RGB, resize bilinear 128x128. Input CNN diubah ke [-1,1].
GLCM memakai grayscale Pillow L (kuantisasi uint8 luminansi), levels 256, distance 1,
sudut 0/45/90/135 derajat, symmetric=True, normed=True. P adalah probabilitas
pasangan tingkat abu i,j pada masing-masing sudut. Urutan feature-major:
contrast, correlation, energy, homogeneity, entropy, dissimilarity; setiap fitur
memiliki empat sudut berurutan tersebut, total 24.
- contrast = sum P(i,j)(i-j)^2
- correlation = sum P(i,j)(i-mu_i)(j-mu_j)/(sigma_i sigma_j);
  pustaka mengembalikan 1 pada variansi nol.
- ASM = sum P(i,j)^2; energy yang dipakai = sqrt(ASM), bukan ASM.
- homogeneity = sum P(i,j)/(1+(i-j)^2)
- entropy = -sum P log2(P), dengan 0 log 0 = 0
- dissimilarity = sum P abs(i-j)

Fitur dihitung satu fungsi untuk training, evaluasi, dan pasangan inference kelak.
Mean/std populasi dihitung dari gambar train asli saja; std nol menjadi 1.
Train dirotasi kelipatan 90 dan horizontal flip acak, lalu GLCM dihitung ulang
pada RGB yang sama. Validation/test tanpa augmentasi. Tiap epoch satu varian
per gambar train; tidak ada penambahan jumlah gambar asli.
MobileNetV2 ImageNet frozen, pooling + concatenate 24 fitur + Dense64 + softmax6.
Early stopping berdasarkan validation loss; test hanya melalui CLI evaluate.

Split per kelas, shuffle seed42, validation/test masing-masing round(15% N),
minimal satu bila N>=3, sisa train. Ini pendekatan stratified 70/15/15 dengan
pembulatan, bukan rasio persis untuk kelas kecil. N<3 memblokir training;
N<20 diberi peringatan holdout tidak stabil. Duplikat pixel setelah preprocessing
menyebabkan prepare gagal (termasuk beda encoding); checksum file juga disimpan.
Foto hampir sama atau tanaman sama harus diaudit/dikelompokkan manual SEBELUM
prepare: checksum tidak mendeteksi kesamaan biologis. Jangan gunakan koleksi
berulang tanaman yang sama lintas split.

Artifacts: model.keras, class_names.json, feature_config.json, normalization.json,
manifest snapshot, experiment.json, training_history.json; evaluasi menghasilkan
metrics.json (confusion matrix 6x6, accuracy, precision/recall/F1 macro/weighted,
serta support per kelas). Gunakan folder run baru setiap eksperimen. Simpan juga
`python -m pip freeze` bersama catatan eksperimen untuk versi dependensi lengkap.
Jangan memilih model berdasarkan test. Skor softmax belum terkalibrasi.

## Status verifikasi dan konfirmasi
Python 3.10 Laragon ditemukan di C:\laragon\bin\python\python-3.10\python.exe;
Lima unit test pipeline lulus pada 5 November 2026 (Python 3.10.6 Laragon). Pemeriksaan sintaks juga lulus. Tidak ada klaim training berhasil.
Dataset aktual sudah diekstrak ke data; konflik label masih menunggu konfirmasi. Belum ada manifest split final, model,
atau metrik nyata. Jalankan prepare setelah data tersedia untuk audit jumlah.
Konfirmasi pembimbing: fusion dua input, backbone/ukuran citra, rumus energy
vs ASM dan homogeneity/entropy, augmentasi, rounding split, serta pengelompokan
foto asal tanaman yang sama. Validasi sumber dan label sebelum eksperimen.

Dataset impor lokal mendukung JPEG/PNG/HEIC/HEIF melalui pillow-heif. Arsip asli di root diabaikan Git. inventory.json dalam data adalah inventaris checksum pra-validasi, bukan manifest split; prepare tetap harus mendekode setiap gambar dan memeriksa duplikasi pixel sebelum split.



## Pengujian hybrid dengan data dummy
Jalankan `python -m unittest discover -s . -v` dari ml-service.
Enam test mencakup unit pipeline dan integrasi training 1 epoch, evaluasi,
save/load model, input RGB+24 fitur, gradien kedua cabang, probabilitas enam kelas,
normalisasi dari train, confusion matrix 6x6 serta support per kelas.
Test integrasi menggunakan 18 gambar acak dalam folder sementara dan weights=none
agar tidak memerlukan unduhan ImageNet. Semua model dan metrik dummy dihapus
ketika tes selesai; tidak menjadi model aktif atau hasil penelitian.
Jalur unduhan bobot ImageNet belum diuji oleh tes offline ini.
Keras diberi jumlah contoh dataset secara eksplisit agar batas epoch diketahui.
Training dataset asli tetap menunggu konfirmasi label dan sumber.

## Integrasi Tahap 3
Lihat ../docs/IMPLEMENTASI_TAHAP_3.md untuk API, demo eksplisit dan pemasangan model asli.

## Training dan aktivasi melalui admin

Lihat ../docs/IMPLEMENTASI_TAHAP_5.md untuk worker Laravel, snapshot, pemulihan dan smoke test Windows.
