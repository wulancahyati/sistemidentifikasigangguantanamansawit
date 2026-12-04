@props(['id', 'name', 'limit' => 1, 'dimensions' => false])

<div class="form-group" data-photo-upload data-limit="{{ $limit }}">
    <div class="border rounded bg-light p-3">
        <label class="font-weight-bold d-block" for="{{ $id }}">{{ $name === 'image' ? 'Pilih foto sawit' : 'Pilih foto dataset' }}</label>
        <input id="{{ $id }}" class="form-control-file" type="file" name="{{ $name }}" accept="image/jpeg,image/png" aria-describedby="{{ $id }}-help {{ $id }}-status" @if($name !== 'image') multiple @endif required>
        <small id="{{ $id }}-help" class="form-text text-muted">
            JPEG atau PNG, maksimal 5 MB per foto.
            @if($name !== 'image') Pilih hingga {{ $limit }} foto. @endif
            @if($dimensions) Dimensi maksimal 5000 × 5000 piksel. @endif
        </small>
        <div id="{{ $id }}-status" class="small mt-2" data-upload-status aria-live="polite"></div>
        <div data-upload-selection hidden>
            <img data-upload-preview alt="Pratinjau foto terpilih" class="img-fluid rounded mb-2" style="max-height:220px" hidden>
            <ul class="small text-break pl-3 mb-2" data-upload-files></ul>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-upload-clear>Hapus pilihan</button>
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
            document.querySelectorAll('[data-photo-upload]').forEach(upload => {
                const input = upload.querySelector('input');
                const status = upload.querySelector('[data-upload-status]');
                const selection = upload.querySelector('[data-upload-selection]');
                const preview = upload.querySelector('[data-upload-preview]');
                const list = upload.querySelector('[data-upload-files]');
                let previewUrl;

                function showSelection() {
                    if (previewUrl) URL.revokeObjectURL(previewUrl);
                    preview.removeAttribute('src');
                    preview.hidden = true;
                    list.replaceChildren();

                    const files = Array.from(input.files);
                    selection.hidden = files.length === 0;
                    let error = '';
                    if (files.length > Number(upload.dataset.limit)) {
                        error = 'Pilih maksimal ' + upload.dataset.limit + ' foto.';
                    } else if (files.some(file => file.type.startsWith('image/') && !['image/jpeg', 'image/png'].includes(file.type))) {
                        error = 'Pilih file JPEG atau PNG.';
                    } else if (files.some(file => file.size > 5 * 1024 * 1024)) {
                        error = 'Ukuran setiap foto maksimal 5 MB.';
                    }
                    input.setCustomValidity(error);
                    status.classList.toggle('text-danger', Boolean(error));
                    status.textContent = error || (files.length ? files.length + ' foto dipilih.' : '');
                    if (error || !files.length) return;

                    files.forEach(file => {
                        const item = document.createElement('li');
                        item.textContent = file.name;
                        list.append(item);
                    });
                    if (files.length === 1) {
                        previewUrl = URL.createObjectURL(files[0]);
                        preview.src = previewUrl;
                        preview.hidden = false;
                    }
                }

                input.addEventListener('change', showSelection);
                upload.querySelector('[data-upload-clear]').addEventListener('click', () => {
                    input.value = '';
                    showSelection();
                    input.focus();
                });
                showSelection();
            });
        </script>
    @endpush
@endonce
