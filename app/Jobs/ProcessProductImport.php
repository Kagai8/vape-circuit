<?php

namespace App\Jobs;

use App\Models\ProductImport;
use App\Services\Catalogue\CatalogueImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessProductImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $importId) {}

    public function handle(CatalogueImportService $service): void
    {
        $import = ProductImport::query()->find($this->importId);

        if ($import === null) {
            return;
        }

        $service->run($import);
    }

    public function failed(?Throwable $exception): void
    {
        $import = ProductImport::query()->find($this->importId);

        if ($import === null) {
            return;
        }

        $import->update([
            'status' => ProductImport::STATUS_FAILED,
            'finished_at' => now(),
        ]);
    }
}
