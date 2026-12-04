@extends('templates.admin')
@section('title', 'Preprocessing & Fitur GLCM')
@section('content')
<div class="card"><div class="card-body"><a href="{{ route('model.index') }}">← Kembali ke Model & Evaluasi</a><h4 class="mt-3">Hasil perhitungan gambar aktual</h4><p>Orientasi EXIF dikoreksi, lalu resize bilinear 128 × 128. Angka berikut adalah fitur mentah sebelum normalisasi, bukan skor kelas atau hasil evaluasi.</p>
<div class="row"><div class="col-md-6"><h5>RGB untuk CNN</h5><img width="256" height="256" style="max-width:100%;object-fit:contain" alt="Gambar RGB setelah resize" src="data:image/png;base64,{{ $demo['rgb_png'] }}"></div><div class="col-md-6"><h5>Grayscale untuk GLCM</h5><img width="256" height="256" style="max-width:100%;object-fit:contain" alt="Gambar grayscale untuk ekstraksi GLCM" src="data:image/png;base64,{{ $demo['gray_png'] }}"></div></div>
<div class="table-responsive mt-4"><table class="table"><thead><tr><th>No.</th><th>Fitur & sudut (derajat)</th><th>Nilai aktual</th></tr></thead><tbody>@foreach($demo['features'] as $index => $value)<tr><td>{{ $index + 1 }}</td><td>{{ $demo['feature_names'][$index] }}</td><td>{{ number_format($value, 6, '.', '') }}</td></tr>@endforeach</tbody></table></div>
<p class="text-muted">Gambar ini tidak ditambahkan ke dataset atau riwayat identifikasi. Perhitungan memakai fungsi Python yang sama dengan training dan inference.</p></div></div>
@endsection
