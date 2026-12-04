@extends('templates.admin')
@use('Illuminate\Support\Carbon')
@section('title', 'Detail Training')
@section('content')
@include('admin.feedback')
<div class="card">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start">
            <div class="mr-3">
                <h5>Training (maks. {{ $settings['epochs'] }} epoch)</h5>
                <p class="text-muted mb-1">{{ Carbon::parse($settings['created'])->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB</p>
                @include('model.run-status')
                @if($settings['demo'])<span class="badge badge-warning">Demo / fixture sintetis</span>@endif
                @if(($active['run_id'] ?? null) === $id)<span class="badge badge-success">Model aktif</span>@endif
            </div>
            <div class="mt-2">
                <a href="{{ route('experiments.index') }}" class="btn btn-outline-secondary btn-sm mr-2">Kembali ke Riwayat</a>
                <a href="{{ route('experiments.show', $id) }}" class="btn btn-outline-primary btn-sm">Perbarui status</a>
            </div>
        </div>
        <dl class="mt-3 mb-2">
            <dt>Snapshot</dt>
            <dd><a href="{{ route('experiments.index', ['snapshot' => $settings['snapshot']]) }}">{{ $snapshotLabel }}</a></dd>
        </dl>
        <details class="mb-3">
            <summary>ID dan sidik jari data uji</summary>
            <dl class="mt-2 mb-0">
                <dt>ID training</dt><dd><code class="text-break">{{ $id }}</code></dd>
                <dt>ID snapshot</dt><dd><code class="text-break">{{ $settings['snapshot'] }}</code></dd>
                <dt>Sidik jari data uji</dt><dd><code class="text-break">{{ $settings['test_sha256'] }}</code></dd>
            </dl>
        </details>
        @if($hasLog)
            <a href="{{ route('experiments.log', $id) }}" class="btn btn-outline-secondary btn-sm">Log training</a>
        @endif
    </div>
</div>

@if(($status['stage'] ?? null) === 'done' && $result)
    @php
        $evaluation = $result['evaluation'];
        $history = $evaluation['history'];
        $bestLoss = min($history['val_loss']);
        $bestEpoch = array_search($bestLoss, $history['val_loss'], true) + 1;
    @endphp
    <div class="card">
        <div class="card-body">
            <h5>Validasi</h5>
            <p>Validation loss terbaik <strong>{{ number_format($bestLoss, 4, ',', '.') }}</strong> pada epoch {{ $bestEpoch }}.</p>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="thead-light"><tr><th>Epoch</th><th>Loss latih</th><th>Akurasi latih</th><th>Loss validasi</th><th>Akurasi validasi</th></tr></thead>
                    <tbody>
                        @foreach($history['loss'] as $index => $loss)
                            <tr @class(['table-success' => $index + 1 === $bestEpoch])>
                                <th scope="row">{{ $index + 1 }}</th>
                                <td>{{ number_format($loss, 4, ',', '.') }}</td>
                                <td>{{ number_format(100 * $history['accuracy'][$index], 2, ',', '.') }}%</td>
                                <td>{{ number_format($history['val_loss'][$index], 4, ',', '.') }}</td>
                                <td>{{ number_format(100 * $history['val_accuracy'][$index], 2, ',', '.') }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <form method="POST" action="{{ route('experiments.activate', $id) }}" class="mt-3">
                @csrf
                <button class="btn btn-primary" @disabled(($active['run_id'] ?? null) === $id)>Aktifkan Model</button>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="card-body">
            <h5>Evaluasi Data Uji</h5>
            <p>Akurasi uji <strong>{{ number_format(100 * $evaluation['accuracy'], 2, ',', '.') }}%</strong></p>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead class="thead-light"><tr><th>Kelas</th><th>Precision</th><th>Recall</th><th>F1</th><th>Jumlah foto</th></tr></thead>
                    <tbody>
                        @foreach($evaluation['report'] as $label => $metrics)
                            <tr><th scope="row">{{ $label }}</th><td>{{ number_format($metrics['precision'], 3, ',', '.') }}</td><td>{{ number_format($metrics['recall'], 3, ',', '.') }}</td><td>{{ number_format($metrics['f1-score'], 3, ',', '.') }}</td><td>{{ $metrics['support'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <details>
                <summary>Matriks kebingungan</summary>
                <div class="table-responsive mt-2">
                    <table class="table table-sm mb-0">
                        <thead class="thead-light">
                            <tr><th scope="col">Aktual / Prediksi</th>
                                @foreach(array_keys($evaluation['report']) as $label)<th scope="col">{{ $label }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($evaluation['report'] as $label => $metrics)
                                <tr><th scope="row">{{ $label }}</th>
                                    @foreach($evaluation['confusion_matrix'][$loop->index] as $count)<td>{{ $count }}</td>@endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </div>
@else
    <div class="alert alert-info">
        {{ match($status['stage'] ?? null) {
            'done' => 'Laporan atau artifacts hilang atau tidak konsisten.',
            'failed' => 'Training gagal. Buka log training untuk melihat penyebabnya.',
            default => 'Laporan akan tersedia setelah training dan evaluasi selesai.',
        } }}
    </div>
@endif
@endsection
