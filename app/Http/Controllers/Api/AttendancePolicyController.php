<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AttendancePolicyController extends Controller
{
    private const DEFAULT_ZOOM_NOTE = 'Peserta yang sedang mengikuti rapat/kegiatan Zoom atau WFH dapat melakukan absensi dengan melampirkan screenshot ruang Zoom.';

    private function currentPolicy(): array
    {
        $row = Schema::hasTable('attendance_policies')
            ? DB::table('attendance_policies')->orderBy('id')->first()
            : null;

        return [
            'allow_zoom' => $row ? (bool) $row->allow_zoom : true,
            'require_zoom_proof' => $row ? (bool) $row->require_zoom_proof : true,
            'zoom_note' => $row?->zoom_note ?? self::DEFAULT_ZOOM_NOTE,
        ];
    }

    public function show(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->currentPolicy(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'allow_zoom' => ['required', 'boolean'],
            'require_zoom_proof' => ['required', 'boolean'],
            'zoom_note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! Schema::hasTable('attendance_policies')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tabel kebijakan absensi belum dimigrasi.',
            ], 500);
        }

        $existing = DB::table('attendance_policies')->orderBy('id')->first();
        $now = now();
        $payload = [
            'allow_zoom' => (bool) $validated['allow_zoom'],
            'require_zoom_proof' => (bool) $validated['require_zoom_proof'],
            'zoom_note' => $validated['zoom_note'] ?? '',
            'updated_at' => $now,
        ];

        if ($existing) {
            DB::table('attendance_policies')->where('id', $existing->id)->update($payload);
        } else {
            DB::table('attendance_policies')->insert($payload + ['created_at' => $now]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Kebijakan absensi daring (Zoom) berhasil disimpan!',
            'data' => $this->currentPolicy(),
        ]);
    }
}
