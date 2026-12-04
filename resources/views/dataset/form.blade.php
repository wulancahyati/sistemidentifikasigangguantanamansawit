@extends('templates.admin')
@section('title', $image ? 'Edit Foto' : 'Tambah Foto')
@section('content')
@include('admin.feedback')
<div class="card">
    <div class="card-body">
        @if($image)
            <img src="{{ route('dataset.show', $image) }}" alt="{{ $image->original_filename }}" class="img-fluid rounded mb-2" style="max-height:240px">
            <p class="text-muted text-break">{{ $image->original_filename }}</p>
        @else
            <p class="text-muted">Pilih kelas untuk semua foto yang akan diunggah.</p>
        @endif
        <p class="small text-muted">Isian bertanda <span class="text-danger" aria-hidden="true">*</span> wajib diisi.</p>
        <form method="POST" action="{{ $image ? route('dataset.update', $image) : route('dataset.store') }}" @unless($image) enctype="multipart/form-data" @endunless>
            @csrf
            @if($image) @method('PUT') @endif
            <div class="form-row">
                <div class="form-group col-md-6">
                    <label for="photo-class">Kelas <span class="text-danger" aria-hidden="true">*</span></label>
                    <select id="photo-class" class="form-control" name="disorder_class_id" required>
                        <option value="">Pilih kelas</option>
                        @foreach($classes as $class)
                            <option value="{{ $class->id }}" @selected(old('disorder_class_id', $image?->disorder_class_id) == $class->id)>{{ $class->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-6">
                    <label for="photo-source">Sumber <small class="text-muted">(opsional saat menyimpan)</small></label>
                    <select id="photo-source" class="form-control" name="source" aria-describedby="photo-source-help">
                        <option value="">Belum diketahui</option>
                        @foreach(['kaggle' => 'Kaggle', 'field' => 'Lapangan', 'other' => 'Lainnya'] as $source => $label)
                            <option value="{{ $source }}" @selected(old('source', $image?->source) === $source)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <small id="photo-source-help" class="form-text text-muted">Lengkapi sumber sebelum memakai foto ini untuk training.</small>
                </div>
            </div>
            <div class="form-group">
                <label for="photo-group">Kelompok foto <small class="text-muted">(opsional)</small></label>
                <input id="photo-group" class="form-control" name="photo_group" maxlength="100" value="{{ old('photo_group', $image?->photo_group) }}" aria-describedby="photo-group-help">
                <small id="photo-group-help" class="form-text text-muted">Pakai ID yang sama untuk foto dari tanaman atau kejadian yang sama.</small>
            </div>
            <div class="form-group">
                <label for="photo-note">Catatan sumber <small class="text-muted">(opsional)</small></label>
                <textarea id="photo-note" class="form-control" name="source_note" maxlength="255" rows="2">{{ old('source_note', $image?->source_note) }}</textarea>
            </div>
            @unless($image)
                <x-photo-upload id="photo-files" name="images[]" :limit="min(30, (int) (ini_get('max_file_uploads') ?: 30))" />
            @endunless
            <a href="{{ route('dataset.index') }}" class="btn btn-outline-secondary mr-2">Batal</a>
            <button class="btn btn-primary">{{ $image ? 'Simpan perubahan' : 'Unggah foto' }}</button>
        </form>
    </div>
</div>
@endsection
