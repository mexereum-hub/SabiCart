<?php

namespace App\Jobs;

use App\Services\Worker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class RunStoreWorker implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 150;

    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'store-worker';
    }

    public function handle(Worker $worker): void
    {
        $worker->run();
        Cache::put('worker:last_run', now()->toIso8601String());
    }

    public static function dispatchIfConfigured(): bool
    {
        if (! config('services.worker.queue_enabled')) {
            return false;
        }

        if (config('queue.default') === 'sync') {
            throw new RuntimeException('WORKER_QUEUE_ENABLED requires a non-sync QUEUE_CONNECTION.');
        }

        self::dispatch()->onQueue((string) config('services.worker.queue', 'store-worker'));

        return true;
    }
}
