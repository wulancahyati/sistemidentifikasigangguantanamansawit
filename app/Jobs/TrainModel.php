<?php

namespace App\Jobs;

use App\Services\Experiments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class TrainModel implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $id)
    {
        $this->onConnection('model-training')->onQueue('model-training');
    }

    public function handle(): void
    {
        $folder = Experiments::folder('runs', $this->id);
        $log = $folder.'/training.log';
        Experiments::write($folder.'/status.json', ['stage' => 'preparing']);
        $process = Experiments::process('train', $folder, 7200);
        $heartbeat = $folder.'/heartbeat';
        touch($heartbeat);
        $renewed = time();
        $pending = '';
        $process->start(function ($type, $chunk) use ($folder, $log, $process, &$pending) {
            file_put_contents($log, $chunk, FILE_APPEND);
            $process->clearOutput();
            $process->clearErrorOutput();
            if ($type !== 'out') {
                return;
            }
            $pending .= str_replace("\r", "\n", $chunk);
            while (($end = strpos($pending, "\n")) !== false) {
                $line = trim(substr($pending, 0, $end));
                $pending = substr($pending, $end + 1);
                if (preg_match('/^STAGE (preparing|training|evaluating)$/', $line, $match)) {
                    Experiments::write($folder.'/status.json', ['stage' => $match[1]]);
                } elseif (preg_match('/^Epoch (\d+)\/(\d+)$/', $line, $match)) {
                    Experiments::write($folder.'/status.json', ['stage' => 'training', 'epoch' => $match[1].'/'.$match[2]]);
                }
            }
        });
        try {
            while ($process->isRunning()) {
                $process->checkTimeout();
                if (time() - $renewed >= 10) {
                    $renewed = time();
                    if (! DB::table('jobs')->where('id', $this->job->getJobId())
                        ->where('attempts', 1)->update(['reserved_at' => $renewed])) {
                        throw new \RuntimeException('Reservasi antrean berakhir.');
                    }
                    touch($heartbeat);
                }
                usleep(200000);
            }
            if (! $process->isSuccessful()) {
                throw new \RuntimeException('Python keluar dengan kode '.$process->getExitCode());
            }
            Experiments::write($folder.'/status.json', ['stage' => 'done']);
        } finally {
            $process->stop();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        $folder = Experiments::folder('runs', $this->id);
        if ((Experiments::read($folder.'/status.json')['stage'] ?? null) === 'done') {
            return;
        }
        Experiments::write($folder.'/status.json', ['stage' => 'failed']);
        file_put_contents($folder.'/training.log', "\n".$exception?->getMessage()."\n", FILE_APPEND);
    }
}
