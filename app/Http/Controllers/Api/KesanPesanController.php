<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlumniMagang;
use App\Models\Pendaftaran;
use App\Models\User;
use App\Services\InternshipStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class KesanPesanController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $registration = $this->getCompletedRegistration($user);

        if (! $registration) {
            return response()->json([
                'success' => false,
                'eligible' => false,
                'message' => 'Menu Kesan & Pesan hanya tersedia setelah peserta menyelesaikan masa magang.',
            ], 403);
        }

        $periodLabel = $this->resolvePeriodLabel($registration);
        $alumni = $this->findAlumniEntry($user, $registration, $periodLabel);

        return response()->json([
            'success' => true,
            'eligible' => true,
            'profile' => [
                'nama' => $user->name,
                'asal_instansi' => $registration->asal_instansi ?: '',
                'jurusan' => $user->program_studi ?: '',
                'periode_magang' => $periodLabel,
                'status' => $registration->status,
            ],
            'data' => $alumni ? $this->serializeAlumni($alumni) : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $registration = $this->getCompletedRegistration($user);

        if (! $registration) {
            return response()->json([
                'success' => false,
                'eligible' => false,
                'message' => 'Kesan & Pesan hanya dapat dikirim setelah masa magang Anda selesai.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'kesan' => ['required', 'string', 'min:5', 'max:2000'],
            'pesan' => ['required', 'string', 'min:5', 'max:2000'],
            'asal_instansi' => ['nullable', 'string', 'max:255'],
            'jurusan' => ['nullable', 'string', 'max:255'],
            'periode_magang' => ['nullable', 'string', 'max:255'],
        ], [
            'kesan.required' => 'Kesan selama magang wajib diisi.',
            'kesan.min' => 'Kesan selama magang minimal 5 karakter.',
            'pesan.required' => 'Pesan dan saran wajib diisi.',
            'pesan.min' => 'Pesan dan saran minimal 5 karakter.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();
        $periodLabel = trim((string) ($validated['periode_magang'] ?? '')) ?: $this->resolvePeriodLabel($registration);
        $instansi = trim((string) ($validated['asal_instansi'] ?? '')) ?: ($registration->asal_instansi ?: '-');
        $jurusan = trim((string) ($validated['jurusan'] ?? '')) ?: ($user->program_studi ?: '-');
        $formattedText = "Kesan: " . trim($validated['kesan']) . "\nPesan: " . trim($validated['pesan']);

        $existing = $this->findAlumniEntry($user, $registration, $periodLabel);
        $hasUserId = Schema::hasColumn('alumni_magang', 'user_id');

        $payload = [
            'nama' => $user->name,
            'asal_instansi' => $instansi,
            'jurusan' => $jurusan,
            'periode_magang' => $periodLabel,
            'kesan_pesan' => $formattedText,
        ];

        if ($hasUserId) {
            $payload['user_id'] = $user->id;
        }

        if ($existing) {
            $existing->update($payload);
            $record = $existing->refresh();
            $isNew = false;
        } else {
            if (Schema::hasColumn('alumni_magang', 'status')) {
                $payload['status'] = 'published';
            }
            $record = AlumniMagang::create($payload);
            $isNew = true;
        }

        return response()->json([
            'success' => true,
            'message' => $isNew
                ? 'Terima kasih! Kesan dan pesan Anda berhasil disimpan.'
                : 'Kesan dan pesan Anda berhasil diperbarui.',
            'data' => $this->serializeAlumni($record),
        ], $isNew ? 201 : 200);
    }

    private function getCompletedRegistration(?User $user): ?Pendaftaran
    {
        if (! $user) {
            return null;
        }

        InternshipStatusService::syncPeriodStatuses();

        $pendaftaran = Pendaftaran::with(['periode'])
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->first();

        if (! $pendaftaran) {
            return null;
        }

        $status = strtolower(trim((string) $pendaftaran->status));
        if (in_array($status, ['alumni', 'selesai', 'selesai magang'], true)) {
            return $pendaftaran;
        }

        return null;
    }

    private function resolvePeriodLabel(Pendaftaran $registration): string
    {
        $periodName = trim((string) ($registration->periode?->nama_periode ?? ''));
        if ($periodName !== '') {
            return $periodName;
        }

        $start = substr((string) ($registration->periode?->tanggal_mulai ?? $registration->tanggal_mulai ?? ''), 0, 10);
        $end = substr((string) ($registration->periode?->tanggal_selesai ?? $registration->tanggal_selesai ?? ''), 0, 10);

        if ($start !== '' && $end !== '') {
            return "{$start} s/d {$end}";
        }

        return now()->format('Y');
    }

    private function findAlumniEntry(User $user, Pendaftaran $registration, string $periodLabel): ?AlumniMagang
    {
        if (Schema::hasColumn('alumni_magang', 'user_id')) {
            $byUser = AlumniMagang::where('user_id', $user->id)->latest('id')->first();
            if ($byUser) {
                return $byUser;
            }
        }

        return AlumniMagang::where('nama', $user->name)
            ->where('asal_instansi', $registration->asal_instansi ?: '-')
            ->where('periode_magang', $periodLabel)
            ->latest('id')
            ->first();
    }

    private function serializeAlumni(AlumniMagang $alumni): array
    {
        $raw = str_replace('\\n', "\n", (string) $alumni->kesan_pesan);
        $kesan = '';
        $pesan = '';

        if (preg_match('/Kesan:\s*([\s\S]*?)(?=Pesan:|$)/i', $raw, $m)) {
            $kesan = trim($m[1]);
        }
        if (preg_match('/Pesan:\s*([\s\S]*)/i', $raw, $m)) {
            $pesan = trim($m[1]);
        }

        if ($kesan === '' && $pesan === '' && trim($raw) !== '') {
            $kesan = trim($raw);
        }

        return [
            'id' => $alumni->id,
            'nama' => $alumni->nama,
            'asal_instansi' => $alumni->asal_instansi,
            'jurusan' => $alumni->jurusan,
            'periode_magang' => $alumni->periode_magang,
            'kesan_pesan' => $alumni->kesan_pesan,
            'kesan' => $kesan,
            'pesan' => $pesan,
            'created_at' => $alumni->created_at,
            'updated_at' => $alumni->updated_at,
        ];
    }
}
