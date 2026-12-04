@extends('templates.admin')
@section('title', 'Akun Petani')
@section('description', 'Kelola akses petani ke identifikasi sawit.')
@section('content')
@include('admin.feedback')
<div class="card">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
            <div class="mr-3">
                <h4 class="card-title">Daftar petani</h4>
                <p class="text-muted">{{ $farmers->total() }} akun terdaftar</p>
            </div>
            <a class="btn btn-primary" href="{{ route('petani.create') }}">Tambah petani</a>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th scope="col">Nama</th><th scope="col">Email</th><th scope="col">Tindakan</th></tr></thead>
                <tbody>
                    @forelse($farmers as $farmer)
                        <tr>
                            <td>{{ $farmer->name }}</td>
                            <td>{{ $farmer->email }}</td>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('petani.edit', $farmer) }}">Kelola akun</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="empty-state">Belum ada akun petani. Tambahkan akun untuk memberi akses identifikasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $farmers->links('pagination::bootstrap-4') }}
    </div>
</div>
@endsection
