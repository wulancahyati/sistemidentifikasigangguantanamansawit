@extends('templates.admin')
@section('title', 'Dataset Citra')
@section('content')
@include('admin.feedback')
<div class="card">
    <div class="card-body">
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
            <div class="mr-3 mb-2">
                <h5 class="mb-1">Daftar Foto</h5>
                <p class="text-muted mb-0">{{ $classes->sum('dataset_images_count') }} foto dalam dataset</p>
            </div>
            <div class="d-flex flex-wrap align-items-center">
                <a class="btn btn-outline-secondary mr-2 mb-2" href="{{ route('experiments.index') }}">Training &amp; Versi Model</a>
                <form method="POST" action="{{ route('experiments.snapshot') }}" class="mr-2 mb-2">
                    @csrf
                    <button class="btn btn-outline-primary">Buat Snapshot Dataset</button>
                </form>
                <a class="btn btn-primary mb-2" href="{{ route('dataset.create') }}">Tambah Foto</a>
            </div>
        </div>
        <form action="{{ route('dataset.index') }}" class="form-inline mb-3" method="GET">
            <label for="dataset-search" class="sr-only">Nama file</label>
            <input id="dataset-search" class="form-control mr-2 mb-2" name="q" value="{{ request('q') }}" maxlength="100" placeholder="Cari nama file">
            <label for="dataset-class" class="sr-only">Kelas</label>
            <select id="dataset-class" class="form-control mr-2 mb-2" name="class">
                <option value="">Semua kelas</option>
                @foreach($classes as $class)
                    <option value="{{ $class->id }}" @selected(request('class') == $class->id)>{{ $class->name }} ({{ $class->dataset_images_count }})</option>
                @endforeach
            </select>
            <button class="btn btn-outline-primary mr-2 mb-2">Filter</button>
            @if(request()->filled('class') || request()->filled('q'))
                <a class="btn btn-link mb-2" href="{{ route('dataset.index') }}">Reset</a>
            @endif
        </form>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="thead-light">
                    <tr><th scope="col">Foto</th><th scope="col">Nama file</th><th scope="col">Kelas</th><th scope="col">Sumber</th><th scope="col">Kelompok</th><th scope="col">Aksi</th></tr>
                </thead>
                <tbody>
                    @forelse($images as $image)
                        <tr>
                            <td class="align-middle">
                                <a href="{{ route('dataset.show', $image) }}" target="_blank" rel="noopener">
                                    <img src="{{ route('dataset.show', $image) }}" alt="{{ $image->original_filename }}" width="56" height="56" loading="lazy" class="rounded" style="object-fit:cover">
                                </a>
                            </td>
                            <td class="align-middle text-break">{{ $image->original_filename }}</td>
                            <td class="align-middle">{{ $image->disorderClass->name }}</td>
                            <td class="align-middle">{{ $image->source ?: 'Belum diketahui' }}</td>
                            <td class="align-middle">{{ $image->photo_group ?: 'Belum diisi' }}</td>
                            <td class="align-middle text-nowrap">
                                <a href="{{ route('dataset.edit', $image) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                <form class="d-inline" method="POST" action="{{ route('dataset.destroy', $image) }}" onsubmit="return confirm('Hapus foto ini dari Dataset Citra?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">{{ request()->filled('class') || request()->filled('q') ? 'Tidak ada foto yang cocok dengan filter.' : 'Belum ada foto. Klik Tambah Foto untuk mengisi dataset.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($images->hasPages())
            <div class="mt-3">{{ $images->links('pagination::bootstrap-4') }}</div>
        @endif
    </div>
</div>
@endsection
