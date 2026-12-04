<?php

namespace App\Console\Commands;

use App\Models\DatasetImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ImportAugmentedDataset extends Command
{
    protected $signature = 'dataset:import-augmentasi {folder : Folder hasil ekstrak ZIP} {baseline : Manifest JSON eksperimen asal}';

    protected $description = 'Impor variasi foto training dan pertahankan split eksperimen asal';

    public function handle(): int
    {
        $folder = rtrim($this->argument('folder'), '/\\');
        $baseline = json_decode(file_get_contents($this->argument('baseline')), true, flags: JSON_THROW_ON_ERROR);
        $counts = array_count_values(array_column($baseline['rows'], 'split'));
        ksort($counts);
        if ($counts !== ['test' => 41, 'train' => 190, 'validation' => 41]
            || count(array_unique(array_column($baseline['rows'], 'id'))) !== 272) {
            throw new RuntimeException('Manifest asal harus berisi 272 foto unik dengan split 190/41/41.');
        }
        $disk = Storage::disk('local');
        $written = [];

        try {
            DB::transaction(function () use ($folder, $baseline, $disk, &$written) {
                foreach ($baseline['rows'] as $row) {
                    $original = DatasetImage::with('disorderClass')->lockForUpdate()->findOrFail($row['id']);
                    if ($original->checksum_sha256 !== $row['checksum_sha256'] || $original->disorderClass->slug !== $row['label']) {
                        throw new RuntimeException("Foto sumber #{$original->id} berbeda dari manifest.");
                    }
                    $original->update(['split' => $row['split']]);
                    if ($row['split'] !== 'train') {
                        continue;
                    }

                    foreach (['flip', 'flip_light'] as $transform) {
                        $name = "{$original->id}_{$transform}.png";
                        $file = "$folder/train/{$row['label']}/$name";
                        $dimensions = is_file($file) ? getimagesize($file) : false;
                        if (! $dimensions || array_slice($dimensions, 0, 3) !== [128, 128, IMAGETYPE_PNG]) {
                            throw new RuntimeException("PNG 128×128 tidak valid: $name");
                        }
                        $contents = file_get_contents($file);
                        $hash = hash('sha256', $contents);
                        $path = "dataset/augmentation/$hash.png";
                        $existing = DatasetImage::where('checksum_sha256', $hash)->first();
                        if ($existing && ($existing->file_path !== $path || $existing->disorder_class_id !== $original->disorder_class_id)) {
                            throw new RuntimeException("Gambar bertabrakan dengan entri dataset: $name");
                        }
                        if (! $disk->exists($path)) {
                            $written[] = $path;
                            if (! $disk->put($path, $contents)) {
                                throw new RuntimeException("Gagal menyimpan $name");
                            }
                        }
                        DatasetImage::updateOrCreate(['checksum_sha256' => $hash], [
                            'disorder_class_id' => $original->disorder_class_id,
                            'disk' => 'local',
                            'file_path' => $path,
                            'original_filename' => $name,
                            'mime_type' => 'image/png',
                            'file_size' => strlen($contents),
                            'source' => $original->source,
                            'source_note' => "Augmentasi $transform dari foto #{$original->id}",
                            'photo_group' => $original->photo_group,
                            'split' => 'train',
                        ]);
                    }
                }
            });
        } catch (Throwable $e) {
            $disk->delete($written);
            throw $e;
        }

        $this->table(['Split', 'Jumlah'], DatasetImage::selectRaw('split, count(*) as total')->groupBy('split')->get()->toArray());

        return self::SUCCESS;
    }
}
