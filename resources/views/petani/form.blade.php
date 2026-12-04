@extends('templates.admin')
@section('title', $farmer->exists ? 'Edit Akun Petani' : 'Tambah Akun Petani')
@section('description', 'Atur data dan kata sandi untuk login petani.')
@section('content')
<div class="row">
    <div class="col-lg-8 col-xl-6">
        @include('admin.feedback')
        <div class="card">
            <div class="card-body">
                <h4 class="card-title mb-3">Data akun</h4>
                <form method="POST" action="{{ $farmer->exists ? route('petani.update', $farmer) : route('petani.store') }}">
                    @csrf
                    @if($farmer->exists) @method('PUT') @endif
                    <div class="form-group">
                        <label for="farmer-name">Nama lengkap</label>
                        <input id="farmer-name" class="form-control" name="name" autocomplete="name" maxlength="255" value="{{ old('name', $farmer->name) }}" required>
                    </div>
                    <div class="form-group">
                        <label for="farmer-email">Email login</label>
                        <input id="farmer-email" class="form-control" type="email" name="email" autocomplete="email" maxlength="255" value="{{ old('email', $farmer->email) }}" required>
                    </div>
                    <div class="form-group">
                        <label for="farmer-password">{{ $farmer->exists ? 'Kata sandi baru' : 'Kata sandi' }}</label>
                        <input id="farmer-password" class="form-control" type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" aria-describedby="farmer-password-help" @required(!$farmer->exists)>
                        <small id="farmer-password-help" class="form-text text-muted">Minimal 8 karakter. @if($farmer->exists) Kosongkan untuk mempertahankan kata sandi saat ini. @endif</small>
                    </div>
                    <div class="form-group">
                        <label for="farmer-confirmation">Ulangi kata sandi</label>
                        <input id="farmer-confirmation" class="form-control" type="password" name="password_confirmation" autocomplete="new-password" @required(!$farmer->exists)>
                    </div>
                    <a href="{{ route('petani.index') }}" class="btn btn-outline-secondary mr-2">Kembali</a>
                    <button class="btn btn-primary" type="submit">Simpan akun</button>
                </form>
            </div>
        </div>
        @if($farmer->exists)
            <div class="card border-danger">
                <div class="card-body">
                    <h4 class="card-title">Hapus akun</h4>
                    <p>Penghapusan akun {{ $farmer->name }} juga menghapus foto dan riwayat identifikasinya secara permanen.</p>
                    <form method="POST" action="{{ route('petani.destroy', $farmer) }}" onsubmit="return confirm('Hapus akun petani beserta foto dan riwayatnya secara permanen?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-outline-danger" type="submit">Hapus akun</button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
