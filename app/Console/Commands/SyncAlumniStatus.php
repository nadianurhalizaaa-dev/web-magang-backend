<?php

namespace App\Console\Commands;

use App\Services\InternshipStatusService;
use Illuminate\Console\Command;

class SyncAlumniStatus extends Command
{
    protected $signature = 'participants:sync-alumni';

    protected $description = 'Sinkronkan status peserta aktif/alumni berdasarkan tanggal selesai periode magang';

    public function handle(): int
    {
        $updated = InternshipStatusService::syncPeriodStatuses();
        $this->info("Status peserta disinkronkan ({$updated} data diperbarui).");

        return self::SUCCESS;
    }
}
