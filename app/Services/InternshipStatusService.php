<?php

namespace App\Services;

use App\Models\Pendaftaran;

class InternshipStatusService
{
    public static function resolveStatusForRegistration(Pendaftaran $pendaftaran, ?string $today = null): ?string
    {
        if (! in_array($pendaftaran->status, ['Pemagang Aktif', 'Alumni'], true)) {
            return null;
        }

        $pendaftaran->loadMissing('periode');
        $rawEndDate = $pendaftaran->periode?->tanggal_selesai ?? $pendaftaran->tanggal_selesai;
        if (! $rawEndDate) {
            return null;
        }

        $endDate = substr((string) $rawEndDate, 0, 10);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            return null;
        }

        $referenceDate = $today ?: now()->toDateString();

        return $endDate < $referenceDate ? 'Alumni' : 'Pemagang Aktif';
    }

    public static function syncPeriodStatuses(?string $today = null): int
    {
        $referenceDate = $today ?: now()->toDateString();
        $updated = 0;

        $registrations = Pendaftaran::with('periode')
            ->whereIn('status', ['Pemagang Aktif', 'Alumni'])
            ->get();

        foreach ($registrations as $registration) {
            $targetStatus = self::resolveStatusForRegistration($registration, $referenceDate);
            if ($targetStatus !== null && $registration->status !== $targetStatus) {
                $registration->status = $targetStatus;
                $registration->save();
                $updated++;
            }
        }

        return $updated;
    }
}
