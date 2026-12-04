<?php

namespace App\Http\Controllers;

use App\Models\DisorderClass;
use App\Models\Identification;
use App\Services\PredictionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class IdentificationController extends Controller
{
    // RIWAYAT: hanya mengambil hasil milik pengguna yang sedang login.
    public function index(Request $request)
    {
        return view('identifications.index', ['items' => Identification::with('disorderClass')->where('user_id', $request->user()->id)->latest()->paginate(15)]);
    }

    // ALUR 1 — MULAI DI SINI saat tombol Mulai identifikasi ditekan.
    // Urutan baca: controller ini → PredictionService.php → ml-service/api.py.
    public function store(Request $request, PredictionService $service)
    {
        // 1A. Tolak gambar yang format, ukuran file, atau dimensinya tidak sesuai.
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120', 'dimensions:max_width=5000,max_height=5000']]);
        try {
            // 1B. Kirim gambar ke Python; lanjut baca ALUR 2 di PredictionService.
            $r = $service->predict($request->file('image'));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['image' => $e->getMessage()]);
        }
        // 1C. Respons sudah valid: simpan gambar privat, lalu hasil dan versi model.
        // Upload identifikasi ini tidak dimasukkan ke dataset penelitian.
        $path = $request->file('image')->store('identifications', 'local');
        try {
            $item = Identification::create(['user_id' => $request->user()->id, 'image_path' => $path, 'disorder_class_id' => DisorderClass::where('slug', $r['predicted_class'])->firstOrFail()->id, 'confidence' => $r['confidence'], 'scores' => $r['scores'], 'model_version' => $r['model_version'], 'is_demo' => $r['is_demo']]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        // 1D. Arahkan pengguna ke detail hasil yang baru disimpan.
        return redirect()->route('identifications.show', $item);
    }

    public function show(Request $request, Identification $identification)
    {
        // Bahkan admin tidak boleh membuka riwayat/gambar milik akun lain lewat URL.
        abort_unless($identification->user_id === $request->user()->id, 403);

        return view('identifications.show', ['item' => $identification->load('disorderClass')]);
    }

    public function image(Request $request, Identification $identification)
    {
        // Bahkan admin tidak boleh membuka riwayat/gambar milik akun lain lewat URL.
        abort_unless($identification->user_id === $request->user()->id, 403);

        return Storage::disk('local')->response($identification->image_path);
    }
}
