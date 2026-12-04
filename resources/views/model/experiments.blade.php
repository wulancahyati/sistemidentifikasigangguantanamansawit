@extends('templates.admin')
@use('Illuminate\Support\Carbon')
@section('title', 'Training & Versi Model')
@section('content')
@include('admin.feedback')
<div class="card">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between">
            <div class="mr-3">
                <h5>Model aktif</h5>
                <p class="mb-1">
                    @if(!$active)
                        API belum terhubung
                    @elseif(($active['run_id'] ?? null) === 'baseline')
                        Baseline penelitian
                    @elseif(!empty($active['run_id']))
                        <a href="{{ route('experiments.show', $active['run_id']) }}">Lihat model yang sedang dipakai</a>
                    @else
                        Belum ada model aktif
                    @endif
                </p>
                @if(!empty($active['model_version']))
                    <code class="text-break">{{ $active['model_version'] }}</code>
                @endif
                @if($active['is_demo'] ?? false)
                    <span class="badge badge-warning">Demo</span>
                @endif
            </div>
            <div class="mt-2">
                <a href="{{ route('dataset.index') }}" class="btn btn-outline-secondary mr-2 mb-2">Dataset Citra</a>
            </div>
        </div>
    </div>
</div>
<div class="card">
    <div class="card-body">
        <h5>Snapshot Dataset</h5>
        @if($snapshots)
            <form action="{{ route('experiments.index') }}" method="GET" class="form-inline mb-3">
                <label for="snapshot-select" class="sr-only">Pilih snapshot</label>
                <select class="form-control mr-2 mb-2" id="snapshot-select" name="snapshot" required>
                    <option value="">Pilih snapshot</option>
                    @foreach($snapshots as $saved => $label)
                        <option value="{{ $saved }}" @selected($saved === $snapshot)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="btn btn-outline-primary mb-2">Buka Snapshot</button>
            </form>
        @else
            <p class="text-muted mb-0">Buat snapshot dari menu Dataset Citra untuk mulai training.</p>
        @endif
        @if($audit)
            <div class="table-responsive mb-3">
                <table class="table table-sm">
                    <thead class="thead-light"><tr><th>Kelas</th><th>Total</th><th>Latih</th><th>Validasi</th><th>Uji</th></tr></thead>
                    <tbody>
                        @foreach($audit['counts'] as $label => $count)
                            <tr><th scope="row">{{ $label }}</th><td>{{ $count }}</td><td>{{ $audit['split_counts'][$label]['train'] ?? '-' }}</td><td>{{ $audit['split_counts'][$label]['validation'] ?? '-' }}</td><td>{{ $audit['split_counts'][$label]['test'] ?? '-' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @foreach($audit['issues'] as $issue)
                <div class="alert alert-danger">{{ $issue }}</div>
            @endforeach
            @foreach($audit['warnings'] as $warning)
                <div class="alert alert-warning">{{ $warning }}</div>
            @endforeach
            @if(!$audit['issues'])
                <form method="POST" action="{{ route('experiments.store') }}">
                    @csrf
                    <input type="hidden" name="snapshot" value="{{ $snapshot }}">
                    @if(config('experiments.demo'))
                        <p class="badge badge-warning">Demo / fixture sintetis</p>
                    @endif
                    <fieldset class="mb-3">
                        <legend class="h6">Konfirmasi kesiapan dataset</legend>
                        <label class="d-block"><input type="checkbox" name="labels" value="1" @checked(old('labels')) required> Saya telah memeriksa label seluruh foto.</label>
                        <label class="d-block"><input type="checkbox" name="provenance" value="1" @checked(old('provenance')) required> Saya telah memeriksa dan mencatat sumber seluruh foto.</label>
                        <label class="d-block"><input type="checkbox" name="groups" value="1" @checked(old('groups')) required> Saya telah memeriksa kelompok foto dan memahami keterbatasan ID yang kosong.</label>
                    </fieldset>
                    <div class="form-inline">
                        <label for="training-epochs" class="mr-2">Batas epoch</label>
                        <input id="training-epochs" class="form-control mr-2" type="number" name="epochs" value="{{ old('epochs', config('experiments.demo') ? 1 : 30) }}" min="1" required>
                        <button class="btn btn-primary">Latih Model Baru</button>
                    </div>
                </form>
            @endif
        @endif
    </div>
</div>
<div class="card">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">Riwayat Training</h5>
            <a href="{{ request()->fullUrl() }}" class="btn btn-outline-secondary btn-sm">Perbarui status</a>
        </div>
        @if($differentTestSets)
            <div class="alert alert-warning">Riwayat ini memakai test set berbeda. Periksa sidik jari data uji di halaman detail sebelum membandingkan skor.</div>
        @endif
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="thead-light"><tr><th>Run</th><th>Dibuat (WIB)</th><th>Snapshot</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse($runs as $run)
                        <tr>
                            <th scope="row">
                                Training (maks. {{ $run['request']['epochs'] }} epoch)
                                @if($run['request']['demo'])<span class="badge badge-warning">Demo</span>@endif
                                @if(($active['run_id'] ?? null) === $run['id'])<span class="badge badge-success">Aktif</span>@endif
                            </th>
                            <td>{{ Carbon::parse($run['request']['created'])->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                            <td><a href="{{ route('experiments.index', ['snapshot' => $run['request']['snapshot']]) }}">{{ $snapshots[$run['request']['snapshot']] ?? 'Snapshot lama' }}</a></td>
                            <td>@include('model.run-status', ['status' => $run['status']])</td>
                            <td><a href="{{ route('experiments.show', $run['id']) }}" class="btn btn-sm btn-outline-primary">Lihat Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada run.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($runs->hasPages())
            <div class="mt-3">{{ $runs->links('pagination::bootstrap-4') }}</div>
        @endif
    </div>
</div>
@endsection
