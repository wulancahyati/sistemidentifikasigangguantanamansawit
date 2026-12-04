@extends('templates.admin')
@section('title', 'Model & Evaluasi')
@section('content')
<a class="btn btn-primary mb-3" href="{{ route('experiments.index') }}">Training &amp; Versi Model</a>
<div class="card"><div class="card-body">
<h4>Model &amp; Evaluasi</h4>
<p>Status: {{ ($info['model_loaded'] ?? false) ? 'Model siap' : 'Layanan/model belum tersedia' }}</p>
@if($info['is_demo'] ?? false)<div class="alert alert-warning">Mode uji: model dummy, bukan hasil identifikasi valid</div>@endif
<p class="model-version">Versi: {{ $info['model_version'] ?? 'Belum tersedia' }}</p>
<h5>Mapping kelas</h5>
<ol start="0">@foreach(($info['class_names'] ?? []) as $class)<li>{{ $class }}</li>@endforeach</ol>
<p>{{ $info['preprocessing'] ?? '' }}</p>
<pre>{{ json_encode($info['feature_config'] ?? null, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
@if(!($info['is_demo'] ?? false) && ($evaluation = $info['evaluation'] ?? null))
<h5>Evaluasi data test</h5>
<p>Accuracy: <strong>{{ number_format(100 * $evaluation['accuracy'], 2) }}%</strong></p>
<div class="table-responsive"><table class="table">
<thead><tr><th>Kelas</th><th>Precision</th><th>Recall</th><th>F1</th><th>Support</th></tr></thead>
<tbody>@foreach($evaluation['report'] as $label => $row)
<tr><th>{{ $label }}</th>@foreach(['precision','recall','f1-score'] as $key)<td>{{ number_format($row[$key], 3) }}</td>@endforeach<td>{{ $row['support'] }}</td></tr>
@endforeach</tbody></table></div>
<h5>Confusion matrix</h5><p>Baris menunjukkan label aktual. Kolom menunjukkan prediksi.</p>
<div class="table-responsive"><table class="table table-bordered">
<thead><tr><th>Aktual / prediksi</th>@foreach($info['class_names'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>@foreach($evaluation['confusion_matrix'] as $i => $row)<tr><th>{{ $info['class_names'][$i] }}</th>@foreach($row as $count)<td>{{ $count }}</td>@endforeach</tr>@endforeach</tbody>
</table></div>
<details><summary>Riwayat training per epoch</summary><div class="table-responsive"><table class="table">
<thead><tr><th>Epoch</th><th>Loss train</th><th>Accuracy train</th><th>Loss validation</th><th>Accuracy validation</th></tr></thead>
<tbody>@foreach($evaluation['history']['loss'] as $i => $loss)
<tr><th>{{ $i + 1 }}</th>@foreach(['loss','accuracy','val_loss','val_accuracy'] as $key)<td>{{ number_format($evaluation['history'][$key][$i], 4) }}</td>@endforeach</tr>
@endforeach</tbody></table></div></details>
@else
<div class="alert alert-info">Belum ada hasil penelitian terverifikasi untuk model aktif.</div>
@endif
<p class="text-muted">Confidence adalah skor model yang belum terkalibrasi.</p>
</div></div>
<div class="card"><div class="card-body"><h4>Demonstrasi preprocessing & GLCM</h4>
<p>Unggah gambar aktual untuk melihat RGB, grayscale dan 24 fitur mentah sebelum normalisasi. Tidak memerlukan model dan tidak melatih model.</p>
@foreach($errors->all() as $error)<div class="alert alert-danger" role="alert">{{ $error }}</div>@endforeach
<form method="POST" enctype="multipart/form-data" action="{{ route('model.preprocess') }}">@csrf
<x-photo-upload id="feature-image" name="image" :dimensions="true" />
<button class="btn btn-primary">Hitung fitur GLCM</button></form></div></div>
@endsection

