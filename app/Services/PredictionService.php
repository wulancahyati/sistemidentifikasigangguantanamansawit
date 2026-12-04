<?php

namespace App\Services;

use App\Models\DisorderClass;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PredictionService
{
    // ALUR 2 — PENGHUBUNG Laravel ke Python, dipanggil controller pada langkah 1B.
    // Tidak ada perhitungan CNN/GLCM di Laravel.
    public function predict($file): array
    {
        try {
            // 2A. POST multipart ke /predict. Lanjut baca ALUR 3 di ml-service/api.py.
            $response = Http::connectTimeout(3)->timeout(config('prediction.timeout'))->attach('image', file_get_contents($file->getRealPath()), 'image.'.$file->extension())->post(rtrim(config('prediction.url'), '/').'/predict');
        } catch (ConnectionException $e) {
            throw new RuntimeException('Layanan prediksi tidak dapat dihubungi atau waktu tunggu habis.');
        }
        if (! $response->successful()) {
            throw new RuntimeException($response->status() === 503 ? 'Model belum siap atau inferensi gagal. Hubungi pengelola.' : 'Layanan menolak gambar atau mengalami gangguan.');
        }
        // 2B. Setelah Python membalas, periksa struktur, mapping kelas dan skor.
        // Respons rusak/gagal ditolak; tidak ada prediksi acak sebagai fallback.
        $r = $response->json();
        $classes = ['dryness', 'fungal-disease', 'magnesium-deficiency', 'scale-insect', 'ganoderma', 'marasmius-palmivorus'];
        $valid = is_array($r) && isset($r['scores']) && is_array($r['scores']) && count($r['scores']) === 6 && ! array_diff($classes, array_keys($r['scores']));
        $number = fn ($v) => (is_int($v) || is_float($v)) && is_finite((float) $v) && $v >= 0 && $v <= 1;
        if (! $valid || ! in_array($r['predicted_class'] ?? null, $classes, true) || ! $number($r['confidence'] ?? null) || ! is_bool($r['is_demo'] ?? null) || ! is_string($r['model_version'] ?? null) || strlen($r['model_version']) > 100 || $r['model_version'] === '') {
            throw new RuntimeException('Respons layanan prediksi tidak valid.');
        }
        foreach ($r['scores'] as $score) {
            if (! $number($score)) {
                throw new RuntimeException('Skor layanan tidak valid.');
            }
        }
        if (abs(array_sum($r['scores']) - 1) > .001 || abs($r['scores'][$r['predicted_class']] - $r['confidence']) > .000001 || abs(max($r['scores']) - $r['confidence']) > .000001 || DisorderClass::whereIn('slug', $classes)->count() !== 6) {
            throw new RuntimeException('Mapping atau skor layanan tidak konsisten.');
        }

        // 2C. Kembalikan hasil tervalidasi ke controller, langkah 1C.
        return $r;
    }
}
