<?php

namespace App\Http\Middleware;

use App\Services\InternshipStatusService;
use Closure;
use Illuminate\Http\Request;

class RequireActiveInternship
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        // Admin and pembimbing access is governed by the role middleware.
        if ($user && ! in_array(strtolower((string) $user->role), ['peserta', 'pemagang', 'calon pemagang'], true)) {
            return $next($request);
        }

        if ($user) {
            InternshipStatusService::syncPeriodStatuses();
        }

        $isActive = $user && (
            $user->pendaftarans()->where('status', 'Pemagang Aktif')->exists()
            || $user->magang()->where('status', 'Aktif')->exists()
        );

        if (! $isActive) {
            return response()->json([
                'message' => 'Absensi hanya tersedia untuk peserta dengan pendaftaran magang aktif.',
            ], 403);
        }

        return $next($request);
    }
}
