@extends('templates.admin')
@section('title', 'Dashboard')
@section('description', 'Ringkasan ruang kerja identifikasi gangguan kelapa sawit')
@section('content')
<div class="card"><div class="card-body"><h4>Selamat datang, {{ auth()->user()->name }}</h4><p class="text-muted">Kelola citra dan telusuri hasil identifikasi melalui ruang kerja Anda.</p><a class="btn btn-primary" href="{{ route('identifications.index') }}">Identifikasi gambar</a></div></div>
<div class="row">
<div class="col-md-4"><div class="card"><div class="card-body"><p class="text-muted">Riwayat identifikasi saya</p><div class="stat-value">{{ \App\Models\Identification::where('user_id', auth()->id())->count() }}</div><a href="{{ route('identifications.index') }}">Lihat riwayat →</a></div></div></div>
@if(auth()->user()->role === 'admin')
<div class="col-md-4"><div class="card"><div class="card-body"><p class="text-muted">Kategori gangguan</p><div class="stat-value">{{ \App\Models\DisorderClass::count() }}</div><a href="{{ route('disorders.index') }}">Kelola kategori →</a></div></div></div>
<div class="col-md-4"><div class="card"><div class="card-body"><p class="text-muted">Foto dalam aplikasi</p><div class="stat-value">{{ \App\Models\DatasetImage::count() }}</div><a href="{{ route('dataset.index') }}">Kelola dataset →</a></div></div></div>
@endif
</div>
<div class="alert alert-info">Status model dapat diperiksa di halaman Model &amp; Evaluasi oleh admin. Hasil identifikasi mencantumkan versi model dan mode yang digunakan. @if(auth()->user()->role === 'admin')<a href="{{ route('model.index') }}">Lihat status layanan & model</a>.@endif</div>
@endsection
