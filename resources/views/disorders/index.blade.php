@extends('templates.admin')
@section('title', 'Kategori Gangguan')
@section('content')
@include('admin.feedback')
<div class="card">
    <div class="card-body">
        <p class="text-muted">Enam label klasifikasi. Informasi penanganan ditinjau oleh peneliti.</p>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="thead-light"><tr><th>Kategori</th><th>Nama ilmiah</th><th>Tingkat risiko</th><th>Jumlah foto</th><th>Aksi</th></tr></thead>
                <tbody>
                    @foreach($classes as $class)
                        <tr>
                            <th scope="row">{{ $class->name }}<small class="d-block text-muted">{{ $class->slug }}</small></th>
                            <td>{{ $class->scientific_name ?: 'Belum diisi' }}</td>
                            <td>{{ $class->risk_level ?: 'Belum diisi' }}</td>
                            <td>{{ $class->dataset_images_count }}</td>
                            <td><a href="{{ route('disorders.edit', $class) }}" class="btn btn-sm btn-outline-primary">Edit</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
