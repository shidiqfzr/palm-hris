<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\TrainingImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessTrainingImportCommitJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(
        public string $token,
        public ?int $userId = null,
    ) {}

    public function handle(TrainingImportService $importService): void
    {
        $user = $this->userId ? User::find($this->userId) : null;

        $importService->processCommitJob($this->token, $user);
    }
}
