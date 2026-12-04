# Laravel Admin Starter

Starter project Laravel 11 yang sudah dilengkapi autentikasi Laravel Breeze dan layout admin.

## Isi starter

- Login, registrasi, reset password, konfirmasi password, dan verifikasi email dari Breeze
- Satu halaman setelah login: `/dashboard`
- Satu layout Blade: `resources/views/templates/admin.blade.php`
- Satu menu sidebar sebagai contoh
- Aset template admin yang sudah dipangkas di `public/admin`

## Menjalankan project

```bash
composer install
npm install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm run build
php artisan serve
```

Untuk pengembangan, jalankan `composer run dev`.

## Menambah halaman admin

Buat view yang menggunakan layout berikut:

```blade
@extends('templates.admin')

@section('title', 'Nama Halaman')

@section('content')
    {{-- Konten halaman --}}
@endsection
```

Kemudian tambahkan route dengan middleware `auth` dan menu baru di sidebar layout admin.
