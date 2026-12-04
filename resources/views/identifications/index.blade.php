@extends('templates.admin')
@section('title','Identifikasi & Riwayat')
@section('description','Unggah citra tanaman dan lihat kembali hasil identifikasi Anda.')
@section('content')
<div class="row"><div class="col-lg-5"><div class="card"><div class="card-body">
<h4 class="card-title">Identifikasi gambar baru</h4>
<p class="text-muted">Gunakan foto yang jelas. Gambar ini disimpan sebagai riwayat pribadi dan tidak masuk dataset penelitian.</p>
@foreach($errors->all() as $error)<p class="alert alert-danger" role="alert">{{ $error }}</p>@endforeach
<form method="POST" enctype="multipart/form-data" action="{{ route('identifications.store') }}">@csrf
<x-photo-upload id="identification-image" name="image" :dimensions="true" />
<button class="btn btn-primary btn-block" type="submit">Mulai identifikasi</button>
</form>
<div class="alert alert-light mt-4 mb-0">Confidence adalah skor model yang belum terkalibrasi, bukan akurasi penelitian. Hasil model dummy hanya untuk pengujian sistem.</div>
</div></div></div><div class="col-lg-7"><div class="card"><div class="card-body">
<h4 class="card-title">Riwayat saya</h4><p class="text-muted">Hanya identifikasi milik akun Anda yang ditampilkan.</p>
<div class="table-responsive"><table class="table"><thead><tr><th>Waktu</th><th>Hasil & mode</th><th></th></tr></thead><tbody>
@forelse($items as $item)<tr><td>{{ $item->created_at->format('d/m/Y H:i') }}</td><td>{{ $item->disorderClass->name }} @if($item->is_demo)<br><span class="badge badge-warning">Mode uji — model dummy, bukan hasil identifikasi valid</span>@endif</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('identifications.show',$item) }}">Detail</a></td></tr>
@empty<tr><td colspan="3" class="empty-state">Belum ada riwayat. Unggah gambar pertama Anda untuk mulai.</td></tr>@endforelse
</tbody></table></div>
<nav aria-label="Halaman riwayat" class="d-flex justify-content-between">@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Sebelumnya</a>@endif <span class="text-muted">Halaman {{ $items->currentPage() }}</span>@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Berikutnya</a>@endif</nav>
</div></div></div></div>
@endsection
