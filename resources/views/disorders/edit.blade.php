@extends('templates.admin')
@section('title', 'Edit Kategori Gangguan')
@section('content')
@include('admin.feedback')
<div class="card">
    <div class="card-body">
        <h5>{{ $disorder->name }}</h5>
        <p class="text-muted">{{ $disorder->slug }}</p>
        <form method="POST" action="{{ route('disorders.update', $disorder) }}">
            @csrf
            @method('PUT')
            @foreach(['scientific_name' => ['Nama ilmiah', 150], 'risk_level' => ['Tingkat risiko', 30]] as $field => [$label, $limit])
                <div class="form-group">
                    <label for="{{ $field }}">{{ $label }}</label>
                    <input id="{{ $field }}" class="form-control" name="{{ $field }}" maxlength="{{ $limit }}" value="{{ old($field, $disorder->$field) }}">
                </div>
            @endforeach
            @foreach(['description' => 'Deskripsi', 'initial_treatment' => 'Penanganan awal'] as $field => $label)
                <div class="form-group">
                    <label for="{{ $field }}">{{ $label }}</label>
                    <textarea id="{{ $field }}" class="form-control" name="{{ $field }}" maxlength="10000" rows="4">{{ old($field, $disorder->$field) }}</textarea>
                </div>
            @endforeach
            <a href="{{ route('disorders.index') }}" class="btn btn-outline-secondary mr-2">Batal</a>
            <button class="btn btn-primary">Simpan</button>
        </form>
    </div>
</div>
@endsection
