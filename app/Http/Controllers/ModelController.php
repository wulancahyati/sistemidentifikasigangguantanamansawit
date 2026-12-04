<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class ModelController extends Controller
{
    public function preprocess(Request $request)
    {
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120', 'dimensions:max_width=5000,max_height=5000']]);
        try {
            $response = Http::connectTimeout(3)->timeout(config('prediction.timeout'))
                ->attach('image', file_get_contents($request->file('image')->getRealPath()), 'image.png')
                ->post(rtrim(config('prediction.url'), '/').'/preprocess');
            $demo = $response->json();
            if (! $response->successful() || ! is_array($demo)
                || count($demo['features'] ?? []) !== 24 || count($demo['feature_names'] ?? []) !== 24) {
                return back()->withErrors(['image' => 'Layanan gagal menghitung fitur gambar.']);
            }
            foreach ($demo['features'] as $value) {
                if (! is_numeric($value) || ! is_finite((float) $value)) {
                    return back()->withErrors(['image' => 'Respons fitur tidak valid.']);
                }
            }
            foreach (['rgb_png', 'gray_png'] as $key) {
                $bytes = base64_decode($demo[$key] ?? '', true);
                if ($bytes === false || strlen($bytes) > 200000 || ! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
                    return back()->withErrors(['image' => 'Preview layanan tidak valid.']);
                }
            }
        } catch (ConnectionException $e) {
            return back()->withErrors(['image' => 'Layanan Python belum dapat dihubungi.']);
        }

        // Hasil hanya ditampilkan pada respons ini, tanpa menyimpan upload ke dataset.
        return view('model.preprocess', compact('demo'));
    }

    public function index()
    {
        try {
            $response = Http::connectTimeout(2)->timeout(5)->get(rtrim(config('prediction.url'), '/').'/model-info');
            $info = $response->successful() && is_array($response->json()) ? $response->json() : [];
        } catch (ConnectionException $e) {
            $info = [];
        }

        return view('model.index', compact('info'));
    }
}
