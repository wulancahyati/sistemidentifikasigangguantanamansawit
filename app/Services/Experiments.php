<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class Experiments
{
    public static function folder(string $type, string $id): string
    {
        abort_unless(\Illuminate\Support\Str::isUuid($id), 404);

        return config('experiments.root')."/$type/$id";
    }

    public static function read(string $file): ?array
    {
        $data = is_file($file) ? json_decode(file_get_contents($file), true) : null;

        return is_array($data) ? $data : null;
    }

    public static function result(string $folder): ?array
    {
        $result = self::read($folder.'/result.json');
        $evaluation = $result['evaluation'] ?? [];
        if (! isset($result['version'], $result['hashes']['model.keras'])
            || $result['version'] !== $result['hashes']['model.keras']
            || ! isset($evaluation['accuracy'], $evaluation['report'])
            || empty($evaluation['history']['val_loss'])) {
            return null;
        }
        $files = ['model.keras', 'class_names.json', 'feature_config.json', 'normalization.json',
            'training_history.json', 'metrics.json', 'manifest.json'];
        foreach ($files as $name) {
            $path = $folder.'/'.$name;
            if (! isset($result['hashes'][$name]) || ! is_file($path)
                || hash_file('sha256', $path) !== $result['hashes'][$name]) {
                return null;
            }
        }

        return $result;
    }

    public static function process(string $action, string $folder, int $timeout): Process
    {
        $environment = ['PYTHONIOENCODING' => 'utf-8', 'TF_NUM_INTRAOP_THREADS' => '2', 'TF_NUM_INTEROP_THREADS' => '2'];
        $cache = base_path('ml-service/artifacts/keras-cache');
        if ($action === 'train' && ! getenv('KERAS_HOME') && is_dir($cache.'/models')) {
            $environment['KERAS_HOME'] = $cache;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $environment['SystemRoot'] = getenv('SystemRoot', true) ?: getenv('WINDIR', true);
        }

        return new Process(
            [config('experiments.python'), '-u', base_path('ml-service/experiments.py'), $action, $folder],
            base_path('ml-service'),
            $environment,
            timeout: $timeout,
        );
    }

    public static function write(string $file, array $data): void
    {
        File::replace($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
