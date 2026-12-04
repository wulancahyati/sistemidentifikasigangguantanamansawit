@extends('templates.admin')
@section('title','Hasil Identifikasi')
@section('content')
<div class="card"><div class="card-body">
@if($item->is_demo)<p class="alert alert-warning">Mode uji — model dummy, bukan hasil identifikasi valid</p>@endif
<img class="preview-image mb-4" src="{{ route('identifications.image',$item) }}" alt="Gambar identifikasi" style="max-width:100%;max-height:400px">
<h4 class="mt-3">{{ $item->disorderClass->name }}</h4>
<p>Confidence: {{ number_format($item->confidence * 100,2) }}% — skor model belum terkalibrasi, bukan akurasi penelitian.</p>
<p>{{ $item->disorderClass->description }}</p>
<h5>Penanganan awal</h5><p style="white-space:pre-line">{{ $item->disorderClass->initial_treatment ?: 'Penanganan awal belum diisi dan divalidasi oleh pengelola.' }}</p>
<p class="model-version text-muted">Versi model: {{ $item->model_version }}</p>
<a class="btn btn-outline-primary" href="{{ route('identifications.index') }}">Kembali ke riwayat</a>
</div></div>
@endsection
