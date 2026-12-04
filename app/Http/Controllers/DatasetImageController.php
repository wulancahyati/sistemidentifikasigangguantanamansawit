<?php

namespace App\Http\Controllers;

use App\Models\DatasetImage;
use App\Models\DisorderClass;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DatasetImageController extends Controller
{
    public function index(Request $r)
    {
        $filters = $r->validate(['class' => 'nullable|exists:disorder_classes,id', 'q' => 'nullable|string|max:100']);
        $images = DatasetImage::with('disorderClass')
            ->when($filters['class'] ?? null, fn ($query, $id) => $query->where('disorder_class_id', $id))
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where('original_filename', 'like', '%'.$term.'%'))
            ->latest()->orderByDesc('id')->paginate(20)->withQueryString();

        return view('dataset.index', ['classes' => DisorderClass::withCount('datasetImages')->get(), 'images' => $images]);
    }

    public function create()
    {
        return view('dataset.form', ['image' => null, 'classes' => DisorderClass::all()]);
    }

    public function edit(DatasetImage $dataset)
    {
        return view('dataset.form', ['image' => $dataset, 'classes' => DisorderClass::all()]);
    }

    public function store(Request $r)
    {
        $data = $r->validate(['disorder_class_id' => 'required|exists:disorder_classes,id', 'images' => 'required|array|min:1|max:30', 'images.*' => 'required|image|mimes:jpg,jpeg,png|max:5120', 'source' => 'nullable|in:kaggle,field,other', 'photo_group' => 'nullable|string|max:100', 'source_note' => 'nullable|string|max:255']);
        $hashes = [];
        foreach ($r->file('images') as $file) {
            $hash = hash_file('sha256', $file->getRealPath());
            if (in_array($hash, $hashes) || DatasetImage::where('checksum_sha256', $hash)->exists()) {
                throw ValidationException::withMessages(['images' => 'Gambar identik sudah tersedia.']);
            }$hashes[] = $hash;
        }
        $paths = [];
        try {
            DB::transaction(function () use ($r, $data, $hashes, &$paths) {
                foreach ($r->file('images') as $i => $file) {
                    $path = $file->store('dataset', 'local');
                    if (! $path) {
                        throw new \RuntimeException('Penyimpanan gagal.');
                    }$paths[] = $path;
                    DatasetImage::create(['disorder_class_id' => $data['disorder_class_id'], 'disk' => 'local', 'file_path' => $path, 'original_filename' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize(), 'checksum_sha256' => $hashes[$i], 'source' => $data['source'] ?? null, 'photo_group' => $data['photo_group'] ?? null, 'source_note' => $data['source_note'] ?? null, 'created_by' => $r->user()->id]);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        return redirect()->route('dataset.index')->with('status', 'Gambar diimpor.');
    }

    public function show(DatasetImage $dataset)
    {
        return Storage::disk($dataset->disk)->response($dataset->file_path);
    }

    public function update(Request $r, DatasetImage $dataset)
    {
        $dataset->update($r->validate(['disorder_class_id' => 'required|exists:disorder_classes,id', 'source' => 'nullable|in:kaggle,field,other', 'photo_group' => 'nullable|string|max:100', 'source_note' => 'nullable|string|max:255']));

        return redirect()->route('dataset.index')->with('status', 'Perubahan foto disimpan.');
    }

    public function destroy(DatasetImage $dataset)
    {
        if (Storage::disk($dataset->disk)->exists($dataset->file_path) && ! Storage::disk($dataset->disk)->delete($dataset->file_path)) {
            abort(500, 'Gagal menghapus file.');
        }$dataset->delete();

        return redirect()->route('dataset.index')->with('status', 'Gambar dihapus.');
    }
}
