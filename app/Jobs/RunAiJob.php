<?php

namespace App\Jobs;

use App\Models\AiJob;
use App\Services\Ai\AiService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunAiJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 240;
    public int $tries = 1;

    public function __construct(public int $aiJobId) {}

    public function handle(): void
    {
        $job = AiJob::find($this->aiJobId);
        if ($job && $job->status === 'menunggu') {
            AiService::run($job);
        }
    }
}
