<?php

namespace App\Http\Controllers;

use App\Jobs\TrainModel;
use App\Models\DatasetImage;
use App\Services\Experiments;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExperimentController extends Controller
{
    public function snapshot()
    {
        $id = (string) Str::uuid();
        $folder = Experiments::folder('snapshots', $id);
        File::ensureDirectoryExists($folder.'/images');
        $rows = [];
        $issues = [];
        foreach (DatasetImage::with('disorderClass')->orderBy('id')->get() as $image) {
            $file = "images/{$image->id}";
            try {
                $stream = Storage::disk($image->disk)->readStream($image->file_path);
                if (! is_resource($stream)) {
                    throw new \RuntimeException('File tidak tersedia.');
                }
                try {
                    if (file_put_contents($folder.'/'.$file, $stream) === false) {
                        throw new \RuntimeException('Gagal menyalin file.');
                    }
                } finally {
                    fclose($stream);
                }
            } catch (\Throwable $e) {
                $issues[] = "Foto #{$image->id} gagal disalin.";
            }
            $rows[] = [
                'id' => $image->id, 'file' => $file, 'label' => $image->disorderClass->slug,
                'original_filename' => $image->original_filename, 'source' => $image->source,
                'source_note' => $image->source_note, 'group' => $image->photo_group,
                'split' => $image->split,
                'checksum_sha256' => $image->checksum_sha256,
            ];
        }
        Experiments::write($folder.'/inventory.json', $rows);
        try {
            Experiments::process('audit', $folder, 45)->mustRun();
        } catch (\Throwable $e) {
            report($e);
            $issues[] = 'Audit Python gagal. Periksa instalasi dan log Laravel.';
        }
        $audit = Experiments::read($folder.'/audit.json') ?? ['counts' => [], 'issues' => [], 'warnings' => []];
        $audit['issues'] = array_merge($audit['issues'], $issues);
        $audit['created_at'] = now()->toIso8601String();
        Experiments::write($folder.'/audit.json', $audit);

        return redirect()->route('experiments.index', ['snapshot' => $id]);
    }

    public function index(Request $request)
    {
        $snapshot = $request->query('snapshot');
        $audit = $snapshot ? Experiments::read(Experiments::folder('snapshots', $snapshot).'/audit.json') : null;
        $runs = [];
        foreach (glob(config('experiments.root').'/runs/*/request.json') ?: [] as $file) {
            $folder = dirname($file);
            $settings = Experiments::read($file);
            if (! $settings) {
                continue;
            }
            $runs[] = [
                'id' => basename($folder),
                'request' => $settings,
                'status' => Experiments::read($folder.'/status.json'),
            ];
        }
        usort($runs, fn ($a, $b) => strcmp($b['request']['created'], $a['request']['created']));
        $differentTestSets = collect($runs)->pluck('request.test_sha256')->unique()->count() > 1;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $runs = new LengthAwarePaginator(array_slice($runs, ($page - 1) * 15, 15), count($runs), 15, $page, [
            'path' => $request->url(),
        ]);
        $runs->withQueryString();
        $active = $this->activeModel();
        $snapshots = [];
        $files = glob(config('experiments.root').'/snapshots/*/audit.json') ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        foreach ($files as $file) {
            $snapshots[basename(dirname($file))] = $this->snapshotLabel($file);
        }

        return view('model.experiments', compact('snapshot', 'snapshots', 'audit', 'runs', 'active', 'differentTestSets'));
    }

    public function show(string $id)
    {
        $folder = Experiments::folder('runs', $id);
        $settings = Experiments::read($folder.'/request.json');
        abort_unless($settings, 404);

        return view('model.run', [
            'id' => $id,
            'settings' => $settings,
            'snapshotLabel' => $this->snapshotLabel(Experiments::folder('snapshots', $settings['snapshot']).'/audit.json'),
            'status' => Experiments::read($folder.'/status.json'),
            'result' => Experiments::result($folder),
            'hasLog' => is_file($folder.'/training.log'),
            'active' => $this->activeModel(),
        ]);
    }

    private function snapshotLabel(string $file): string
    {
        $audit = Experiments::read($file);
        if (! $audit) {
            return 'Snapshot lama';
        }

        $created = isset($audit['created_at'])
            ? Carbon::parse($audit['created_at'])
            : Carbon::createFromTimestamp(filemtime($file));

        return 'Snapshot '.$created->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB ('.array_sum($audit['counts']).' foto)';
    }

    private function activeModel(): ?array
    {
        try {
            $response = Http::connectTimeout(2)->timeout(3)->get(rtrim(config('prediction.url'), '/').'/health');

            $info = $response->successful() ? $response->json() : null;

            return is_array($info) ? $info : null;
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return null;
        }
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'snapshot' => 'required|uuid', 'labels' => 'accepted',
            'provenance' => 'accepted', 'groups' => 'accepted',
            'epochs' => 'required|integer|min:1',
        ]);
        $snapshot = Experiments::folder('snapshots', $data['snapshot']);
        $audit = Experiments::read($snapshot.'/audit.json');
        $split = Experiments::read($snapshot.'/split.json');
        abort_unless($audit && ! $audit['issues'] && $split, 422, 'Snapshot belum siap.');
        $root = config('experiments.root').'/runs';
        File::ensureDirectoryExists($root);
        $lock = fopen($root.'/admission.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            abort(503, 'Antrean belum dapat dikunci.');
        }
        try {
            if (DB::table('jobs')->where('queue', 'model-training')->exists()) {
                throw ValidationException::withMessages(['training' => 'Training sudah mengantre atau berjalan.']);
            }
            $id = (string) Str::uuid();
            $folder = Experiments::folder('runs', $id);
            File::ensureDirectoryExists($folder);
            Experiments::write($folder.'/split.json', $split);
            Experiments::write($folder.'/request.json', [
                'created' => now()->toIso8601String(), 'snapshot' => $data['snapshot'],
                'test_sha256' => $split['test_sha256'], 'admin' => $request->user()->id,
                'confirmations' => ['labels' => true, 'provenance' => true, 'groups' => true],
                'demo' => (bool) config('experiments.demo'), 'epochs' => (int) $data['epochs'],
                'weights' => config('experiments.demo') ? 'none' : 'imagenet',
            ]);
            Experiments::write($folder.'/status.json', ['stage' => 'queued']);
            try {
                TrainModel::dispatch($id);
            } catch (\Throwable $e) {
                Experiments::write($folder.'/status.json', ['stage' => 'failed']);
                throw $e;
            }
        } finally {
            fclose($lock);
        }

        return redirect()->route('experiments.show', $id)->with('status', 'Training masuk antrean.');
    }

    public function log(string $id)
    {
        $file = Experiments::folder('runs', $id).'/training.log';
        abort_unless(is_file($file), 404);

        return response()->download($file, 'training.log', ['Content-Type' => 'text/plain']);
    }

    public function activate(string $id)
    {
        $expected = null;
        if ($id !== 'baseline') {
            $folder = Experiments::folder('runs', $id);
            abort_unless((Experiments::read($folder.'/status.json')['stage'] ?? null) === 'done', 422);
            $expected = Experiments::result($folder)['version'] ?? null;
            if (! $expected) {
                return back()->withErrors(['training' => 'Artifacts atau laporan kandidat hilang atau tidak konsisten.']);
            }
        }
        $url = rtrim(config('prediction.url'), '/');
        try {
            $response = Http::withToken(config('experiments.activation_token') ?? '')
                ->connectTimeout(3)->timeout(60)->post($url.'/activate/'.$id);
            $actual = Http::connectTimeout(3)->timeout(5)->get($url.'/health')->json();
            if ($response->successful() && ($actual['model_loaded'] ?? false)
                && ($actual['run_id'] ?? null) === $id
                && ($actual['model_version'] ?? null) === ($expected ?? $response->json('model_version'))) {
                return back()->with('status', 'Versi aktif terverifikasi: '.$actual['model_version']);
            }
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return back()->withErrors(['training' => 'Aktivasi belum dapat diverifikasi. Periksa versi aktif yang dilaporkan API.']);
        }

        return back()->withErrors(['training' => 'Aktivasi ditolak atau versi aktif belum terverifikasi.']);
    }
}
