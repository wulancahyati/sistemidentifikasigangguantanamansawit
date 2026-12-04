<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Identifikasi Sawit</title>
        <link rel="icon" type="image/svg+xml" href="{{ asset('admin/images/sawit.svg') }}">
        <link rel="stylesheet" href="{{ asset('admin/css/sawit-auth.css') }}">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <main class="sawit-auth">
            <div class="sawit-auth-shell">
                <header class="sawit-auth-brand">
                    <img src="{{ asset('admin/images/sawit.svg') }}" alt="" width="60" height="60">
                    <p class="sawit-auth-label">IDENTIFIKASI SAWIT</p>
                    <p class="sawit-auth-heading">Kenali gangguan pada kelapa sawit</p>
                    <p class="sawit-auth-note">Unggah foto tanaman dan lihat hasilnya di riwayat identifikasi Anda.</p>
                </header>
                <section class="sawit-auth-card">
                {{ $slot }}
                </section>
            </div>
        </main>
    </body>
</html>
