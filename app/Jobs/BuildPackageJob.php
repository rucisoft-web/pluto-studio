<?php

namespace App\Jobs;

use App\Models\ExportJob;
use App\Services\PackageBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class BuildPackageJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;
    public int $tries = 1;

    public function __construct(public int $exportJobId) {}

    public function handle(): void
    {
        $job = ExportJob::find($this->exportJobId);
        if ($job && in_array($job->status, ['menunggu'], true)) {
            PackageBuilder::build($job);
        }
    }
}
