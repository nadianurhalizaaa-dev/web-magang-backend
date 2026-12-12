<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\PendaftaranBaruMail;
use App\Mail\SuratPenerimaanMail;
use App\Models\Magang;
use App\Models\Pendaftaran;
use App\Services\GmailApiMailer;
use App\Services\InternshipStatusService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PendaftaranController extends Controller
{
    // Admin views all
    public function index()
    {
        InternshipStatusService::syncPeriodStatuses();
        $pendaftarans = Pendaftaran::with(['user', 'periode', 'pembimbing'])->get();
        return response()->json(['data' => $pendaftarans]);
    }

    public function updateParticipantIdentity(Request $request, $id)
    {
        $pendaftaran = $this->findManageableRegistration($request, $id);

        if (! $pendaftaran->user) {
            return response()->json(['message' => 'Akun peserta pada pendaftaran ini tidak ditemukan.'], 422);
        }

        $oldNim = trim((string) $pendaftaran->user->nim);
        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'nim' => trim((string) $request->input('nim', '')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nim' => [
                'required',
                'string',
                'max:50',
                Rule::unique('users', 'nim')->ignore($pendaftaran->user->id),
                Rule::unique('magangs', 'participant_code')->ignore($oldNim, 'participant_code'),
            ],
        ]);

        DB::transaction(function () use ($pendaftaran, $validated, $oldNim) {
            if ($oldNim !== '') {
                $legacyMagangs = Magang::where('participant_code', $oldNim)
                    ->when($pendaftaran->periode_id, fn ($query) => $query->where('periode_id', $pendaftaran->periode_id))
                    ->get();

                foreach ($legacyMagangs as $legacyMagang) {
                    $legacyMagang->absensis()->update([
                        'participant_code' => $validated['nim'],
                        'participant_name' => $validated['name'],
                    ]);
                    $legacyMagang->update([
                        'participant_code' => $validated['nim'],
                        'participant_name' => $validated['name'],
                    ]);
                }
            }

            $pendaftaran->user->update([
                'name' => $validated['name'],
                'nim' => $validated['nim'],
            ]);
        });

        return response()->json([
            'data' => $pendaftaran->load(['user', 'periode', 'pembimbing']),
            'message' => 'Identitas peserta berhasil diperbarui.',
        ]);
    }

    public function removeParticipantFromPeriod(Request $request, $id)
    {
        $pendaftaran = $this->findManageableRegistration($request, $id);

        if (! $pendaftaran->periode_id) {
            return response()->json(['message' => 'Peserta ini tidak terdaftar pada periode.'], 422);
        }

        $pendaftaran->update(['periode_id' => null]);

        return response()->json([
            'message' => 'Peserta berhasil dikeluarkan dari periode. Akun dan riwayat absensi tetap tersimpan.',
        ]);
    }

    // Admin deletes the internship application while keeping the participant account.
    public function destroy($id)
    {
        $pendaftaran = Pendaftaran::find($id);
        if (! $pendaftaran) {
            return response()->json(['message' => 'Data pendaftaran tidak ditemukan.'], 404);
        }

        $files = array_filter([
            $pendaftaran->file_surat_pengantar,
            $pendaftaran->file_surat_balasan,
            $pendaftaran->penilaian_akhir_pdf,
        ]);

        DB::transaction(function () use ($pendaftaran) {
            $pendaftaran->delete();
        });

        foreach ($files as $file) {
            $relativePath = str_starts_with($file, 'storage/')
                ? substr($file, strlen('storage/'))
                : $file;
            if (str_starts_with($relativePath, 'surat_pengantar/')
                || str_starts_with($relativePath, 'surat_balasan/')
                || str_starts_with($relativePath, 'penilaian_akhir/')) {
                Storage::disk('public')->delete($relativePath);
            }
        }

        return response()->json([
            'message' => 'Data pendaftaran berhasil dihapus. Akun peserta tetap tersimpan.',
        ]);
    }

    private function findManageableRegistration(Request $request, $id): Pendaftaran
    {
        $pendaftaran = Pendaftaran::with('user')->find($id);
        if (! $pendaftaran) {
            abort(404, 'Pendaftaran tidak ditemukan.');
        }

        $pembimbingId = (int) $request->user()->id;
        if ((int) $pendaftaran->pembimbing_id === $pembimbingId) {
            return $pendaftaran;
        }

        if ($pendaftaran->periode_id
            && ! in_array($pendaftaran->status, ['Dibatalkan', 'Ditolak'], true)
            && ! $pendaftaran->pembimbing_id) {
            $periodPembimbingIds = Pendaftaran::query()
                ->where('periode_id', $pendaftaran->periode_id)
                ->whereNotIn('status', ['Dibatalkan', 'Ditolak'])
                ->whereNotNull('pembimbing_id')
                ->distinct()
                ->pluck('pembimbing_id')
                ->map(fn ($assignedId) => (int) $assignedId);

            if ($periodPembimbingIds->count() === 1
                && $periodPembimbingIds->contains($pembimbingId)) {
                return $pendaftaran;
            }
        }

        abort(403, 'Anda hanya dapat mengelola peserta bimbingan Anda.');
    }

    // User views own registration
    public function myRegistration()
    {
        InternshipStatusService::syncPeriodStatuses();
        $user = Auth::user();
        $pendaftaran = Pendaftaran::with(['user', 'periode', 'pembimbing'])->where('user_id', $user->id)->first();
        return response()->json(['data' => $pendaftaran]);
    }

    public function downloadReplyLetter()
    {
        $pendaftaran = Pendaftaran::query()
            ->where('user_id', Auth::id())
            ->where('status', 'Pemagang Aktif')
            ->latest('id')
            ->first();

        if (! $pendaftaran || ! $pendaftaran->file_surat_balasan) {
            return response()->json(['message' => 'Surat balasan belum tersedia.'], 404);
        }

        $storedPath = $pendaftaran->file_surat_balasan;
        if (! str_starts_with($storedPath, 'storage/surat_balasan/')) {
            return response()->json(['message' => 'Lokasi surat balasan tidak valid.'], 404);
        }

        $relativePath = 'surat_balasan/' . basename($storedPath);
        $disk = Storage::disk('public');
        if (! $disk->exists($relativePath)) {
            $disk = Storage::disk('local');
            $relativePath = 'public/' . $relativePath;
            if (! $disk->exists($relativePath)) {
                return response()->json(['message' => 'Berkas surat balasan tidak ditemukan.'], 404);
            }
        }

        $pendaftaran->surat_balasan_diterima_at = now();
        if ($resolved = InternshipStatusService::resolveStatusForRegistration($pendaftaran)) {
            $pendaftaran->status = $resolved;
        }

        $pendaftaran->save();

        return $disk->download($relativePath, basename($relativePath));
    }

    public function previewReplyLetter($id)
    {
        $pendaftaran = Pendaftaran::with(['user', 'periode'])->findOrFail($id);
        $storedPath = (string) $pendaftaran->file_surat_balasan;

        if (str_starts_with($storedPath, 'storage/surat_balasan/')) {
            $relativePath = 'surat_balasan/' . basename($storedPath);
            $disk = Storage::disk('public');
            if ($disk->exists($relativePath)) {
                return response()->file($disk->path($relativePath), [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . basename($relativePath) . '"',
                ]);
            }

            $legacyDisk = Storage::disk('local');
            $legacyPath = 'public/' . $relativePath;
            if ($legacyDisk->exists($legacyPath)) {
                return response()->file($legacyDisk->path($legacyPath), [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . basename($relativePath) . '"',
                ]);
            }
        }

        if (! class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            return response()->json([
                'message' => 'Berkas surat belum tersedia dan fitur pembuat PDF belum terpasang.',
            ], 422);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('surat.penerimaan', [
            'pendaftaran' => $pendaftaran,
            'tanggalSurat' => now(),
        ])->setPaper('a4');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="pratinjau-surat-penerimaan-' . $pendaftaran->id . '.pdf"',
        ]);
    }

    public function downloadSuratPengantar()
    {
        $pendaftaran = Pendaftaran::query()
            ->where('user_id', Auth::id())
            ->latest('id')
            ->first();

        if (! $pendaftaran || ! $pendaftaran->file_surat_pengantar) {
            return response()->json(['message' => 'Surat pengantar belum diunggah.'], 404);
        }

        return $this->serveSuratPengantar($pendaftaran->file_surat_pengantar);
    }

    public function downloadSuratPengantarById($id)
    {
        $user = Auth::user();
        $pendaftaran = Pendaftaran::findOrFail($id);

        if ($user->role === 'peserta' && $pendaftaran->user_id !== $user->id) {
            return response()->json(['message' => 'Tidak memiliki izin untuk mengakses berkas ini.'], 403);
        }

        if (! $pendaftaran->file_surat_pengantar) {
            return response()->json(['message' => 'Surat pengantar tidak ditemukan.'], 404);
        }

        return $this->serveSuratPengantar($pendaftaran->file_surat_pengantar);
    }

    private function serveSuratPengantar($storedPath)
    {
        $filename = basename($storedPath);

        // 1. Storage disk public
        $publicPath = 'surat_pengantar/' . $filename;
        if (Storage::disk('public')->exists($publicPath)) {
            return response()->file(Storage::disk('public')->path($publicPath), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        }

        // 2. Storage disk local (folder private/public/surat_pengantar)
        $privatePath = 'public/surat_pengantar/' . $filename;
        if (Storage::disk('local')->exists($privatePath)) {
            return response()->file(Storage::disk('local')->path($privatePath), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        }

        // 3. Fallback disk local direct
        $altPath = 'surat_pengantar/' . $filename;
        if (Storage::disk('local')->exists($altPath)) {
            return response()->file(Storage::disk('local')->path($altPath), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        }

        // 4. Fallback path absolut
        $candidate = storage_path('app/private/public/surat_pengantar/' . $filename);
        if (file_exists($candidate)) {
            return response()->file($candidate, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        }

        return response()->json(['message' => 'Berkas surat pengantar tidak ditemukan pada penyimpanan server.'], 404);
    }

    // Pemagang submit registration
    public function store(Request $request)
    {
        $settings = \Illuminate\Support\Facades\Schema::hasTable('compression_settings')
            ? \Illuminate\Support\Facades\DB::table('compression_settings')->orderBy('id')->first()
            : null;
        $maxLetterKb = ((int) ($settings->max_file_size_mb ?? 4)) * 1024;
        $maxPhotoKb = max(2048, (int) ($settings->photo_target_size_kb ?? 100));

        $request->validate([
            'periode_id' => 'required|exists:periode_magangs,id',
            'asal_instansi' => 'required|string|max:150',
            'no_hp' => 'required|string|max:20',
            'program_studi' => 'required|string|max:150',
            'alamat' => 'required|string|max:1000',
            'pas_foto' => "required|image|mimes:jpg,jpeg,png|max:{$maxPhotoKb}",
            'file_surat_pengantar' => "required|file|mimes:pdf|max:{$maxLetterKb}",
        ]);

        $user = Auth::user();

        // Check if already registered
        $existing = Pendaftaran::where('user_id', $user->id)->first();
        if ($existing) {
            return response()->json(['message' => 'Anda sudah mendaftar magang'], 400);
        }

        $photoPath = $request->file('pas_foto')->store('pas_foto', 'public');

        $user->update([
            'no_hp' => $request->input('no_hp'),
            'program_studi' => $request->input('program_studi'),
            'alamat' => $request->input('alamat'),
            'foto' => $photoPath,
        ]);

        // Handle file upload
        $file = $request->file('file_surat_pengantar');
        $filename = time() . '_' . $file->getClientOriginalName();
        $file->storeAs('surat_pengantar', $filename, 'public');

        $pendaftaran = Pendaftaran::create([
            'user_id' => $user->id,
            'periode_id' => $request->periode_id,
            'asal_instansi' => $request->asal_instansi,
            'file_surat_pengantar' => 'storage/surat_pengantar/' . $filename,
            'tanggal_daftar' => now(),
            'status' => 'Calon Pemagang',
        ]);
        $pendaftaran->load(['user', 'periode', 'pembimbing']);

        $adminEmail = config('mail.admin_address');
        $suratPengantarUrl = Storage::disk('public')->url('surat_pengantar/' . $filename);
        $emailNotification = $this->sendEmailWithGmailFallback(
            $adminEmail,
            new PendaftaranBaruMail($pendaftaran, $suratPengantarUrl),
            'Pendaftaran Magang Baru - ' . ($pendaftaran->user->name ?? 'Peserta'),
            'emails.pendaftaran-baru',
            [
                'pendaftaran' => $pendaftaran,
                'fileSuratPengantarUrl' => $suratPengantarUrl,
                'loginUrl' => rtrim((string) config('services.frontend.url'), '/') . '/login',
            ],
            'Pendaftaran tersimpan, tetapi email notifikasi admin gagal dikirim.',
        );
        $adminWhatsAppNotification = WhatsAppService::createAdminRegistrationLink(
            (string) config('services.whatsapp.admin_number', ''),
            (string) ($pendaftaran->user->name ?? 'Peserta'),
            $pendaftaran->user->nim,
            (string) ($pendaftaran->asal_instansi ?? '-'),
            (string) ($pendaftaran->periode->nama_periode ?? '-'),
        );

        return response()->json([
            'data' => $pendaftaran,
            'message' => 'Pendaftaran berhasil dikirim',
            'email_notification' => $emailNotification,
            'admin_whatsapp_notification' => $adminWhatsAppNotification,
        ]);
    }

    // Admin updates status
    public function update(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|string|in:Calon Pemagang,Pemagang Aktif,Ditolak,Alumni',
            'pembimbing_id' => [
                'nullable',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'pembimbing')),
            ],
            'tanggal_selesai' => 'nullable|date',
            'file_surat_balasan' => 'nullable|file|mimes:pdf|max:2048',
        ]);

        $pendaftaran = Pendaftaran::findOrFail($id);
        $hasEmailTimestamp = Schema::hasColumn('pendaftarans', 'surat_balasan_email_terkirim_at');
        $statusSebelumnya = $pendaftaran->status;
        $baruDiterima = ! in_array($statusSebelumnya, ['Pemagang Aktif', 'Alumni'], true)
            && $request->status === 'Pemagang Aktif';

        $pendaftaran->status = $request->status;
        $pendaftaran->pembimbing_id = $request->pembimbing_id;
        $pendaftaran->tanggal_selesai = $request->tanggal_selesai;

        $suratBaru = false;
        if ($request->hasFile('file_surat_balasan')) {
            $file = $request->file('file_surat_balasan');
            $filename = time() . '_' . $file->getClientOriginalName();
            $file->storeAs('surat_balasan', $filename, 'public');
            $pendaftaran->file_surat_balasan = 'storage/surat_balasan/' . $filename;
            $pendaftaran->surat_balasan_diterima_at = null;
            if ($hasEmailTimestamp) {
                $pendaftaran->surat_balasan_email_terkirim_at = null;
            }
            $suratBaru = true;
        } elseif ($request->status === 'Pemagang Aktif') {
            if ($baruDiterima && $hasEmailTimestamp) {
                $pendaftaran->surat_balasan_email_terkirim_at = null;
            }
            $existingRelative = $pendaftaran->file_surat_balasan
                ? 'surat_balasan/' . basename($pendaftaran->file_surat_balasan)
                : null;
            $suratTersedia = $existingRelative && Storage::disk('public')->exists($existingRelative);

            if (($baruDiterima || ! $suratTersedia) && class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
                $pendaftaran->load(['user', 'periode']);
                $filename = 'surat-penerimaan-' . $pendaftaran->id . '-' . now()->format('YmdHis') . '.pdf';
                $relativePath = 'surat_balasan/' . $filename;
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('surat.penerimaan', [
                    'pendaftaran' => $pendaftaran,
                    'tanggalSurat' => now(),
                ])->setPaper('a4');
                Storage::disk('public')->put($relativePath, $pdf->output());
                $pendaftaran->file_surat_balasan = 'storage/' . $relativePath;
                $pendaftaran->surat_balasan_diterima_at = null;
                $suratBaru = true;
            }
        }

        if ($resolved = InternshipStatusService::resolveStatusForRegistration($pendaftaran)) {
            $pendaftaran->status = $resolved;
        }

        $pendaftaran->save();

        $emailNotification = ['sent' => false];
        $perluKirimEmail = $suratBaru || ! $hasEmailTimestamp || empty($pendaftaran->surat_balasan_email_terkirim_at);

        if ($request->status === 'Pemagang Aktif' && $perluKirimEmail) {
            $pendaftaran->loadMissing(['user', 'periode']);
            $recipient = $pendaftaran->user->email ?? null;
            $relativePath = $pendaftaran->file_surat_balasan
                ? 'surat_balasan/' . basename($pendaftaran->file_surat_balasan)
                : null;
            $attachmentFullPath = ($relativePath && Storage::disk('public')->exists($relativePath))
                ? Storage::disk('public')->path($relativePath)
                : null;

            $emailNotification = $this->sendEmailWithGmailFallback(
                $recipient,
                new SuratPenerimaanMail($pendaftaran, $relativePath),
                'Surat Penerimaan Magang - ' . ($pendaftaran->user->name ?? 'Peserta'),
                'emails.surat-penerimaan',
                [
                    'pendaftaran' => $pendaftaran,
                    'loginUrl' => rtrim((string) config('services.frontend.url'), '/') . '/login',
                ],
                'Status tersimpan, tetapi email peserta gagal dikirim. Periksa konfigurasi SMTP / Gmail Anda.',
                $attachmentFullPath,
                $attachmentFullPath ? 'Surat_Penerimaan_Magang.pdf' : null,
            );

            if ($emailNotification['sent'] && $hasEmailTimestamp) {
                $pendaftaran->surat_balasan_email_terkirim_at = now();
                if ($resolved = InternshipStatusService::resolveStatusForRegistration($pendaftaran)) {
            $pendaftaran->status = $resolved;
        }

        $pendaftaran->save();
            }
        } elseif ($request->status === 'Pemagang Aktif') {
            $emailNotification['already_sent'] = true;
        }

        $updatedPendaftaran = $pendaftaran->fresh(['user', 'periode', 'pembimbing']);
        $whatsappNotification = null;
        if ($request->status === 'Pemagang Aktif') {
            $whatsappNotification = WhatsAppService::createAcceptanceLink(
                (string) ($updatedPendaftaran->user->no_hp ?? ''),
                (string) ($updatedPendaftaran->user->name ?? 'Peserta'),
            );
        }

        return response()->json([
            'data' => $updatedPendaftaran,
            'message' => 'Status pendaftaran berhasil diupdate',
            'email_notification' => $emailNotification,
            'whatsapp_notification' => $whatsappNotification,
        ]);
    }

    private function sendEmailWithGmailFallback(
        ?string $recipient,
        \Illuminate\Mail\Mailable $mailable,
        string $subject,
        string $view,
        array $viewData,
        string $failureMessage,
        ?string $attachmentPath = null,
        ?string $attachmentName = null,
    ): array {
        $result = ['sent' => false];

        if (! $recipient) {
            $result['message'] = 'Alamat email tujuan tidak tersedia.';
            return $result;
        }

        try {
            Mail::to($recipient)->send($mailable);
            $result['sent'] = true;
            $result['method'] = 'smtp';
            return $result;
        } catch (\Throwable $smtpException) {
            Log::warning('SMTP failed, trying Gmail API fallback.', [
                'recipient' => $recipient,
                'error' => $smtpException->getMessage(),
            ]);

            try {
                $credentialsPath = storage_path('app/google/credentials.json');
                $tokenPath = storage_path('app/google/token.json');
                if (! class_exists(\Google\Client::class) || ! file_exists($credentialsPath) || ! file_exists($tokenPath)) {
                    throw new \RuntimeException('Gmail API credentials/token or google/apiclient not configured.');
                }

                $htmlBody = view($view, $viewData)->render();
                $sent = (new GmailApiMailer())->send(
                    $recipient,
                    $subject,
                    $htmlBody,
                    null,
                    $attachmentPath,
                    $attachmentName,
                );

                if (! $sent) {
                    throw new \RuntimeException('Gmail API send returned false.');
                }

                $result['sent'] = true;
                $result['method'] = 'gmail_api';
                return $result;
            } catch (\Throwable $apiException) {
                Log::error('Failed to send email via SMTP and Gmail API.', [
                    'recipient' => $recipient,
                    'smtp_error' => $smtpException->getMessage(),
                    'api_error' => $apiException->getMessage(),
                ]);
                $result['message'] = $failureMessage;
                return $result;
            }
        }
    }

    // Pemagang membatalkan pendaftaran
    public function cancelRegistration()
    {
        $user = Auth::user();

        $pendaftaran = Pendaftaran::where('user_id', $user->id)->first();

        if (!$pendaftaran) {
            return response()->json(['message' => 'Data pendaftaran tidak ditemukan'], 404);
        }

        if ($pendaftaran->status != 'Calon Pemagang') {
            return response()->json(['message' => 'Tidak dapat membatalkan pendaftaran pada tahap ini'], 400);
        }

        $pendaftaran->status = 'Dibatalkan';
        if ($resolved = InternshipStatusService::resolveStatusForRegistration($pendaftaran)) {
            $pendaftaran->status = $resolved;
        }

        $pendaftaran->save();

        return response()->json([
            'data' => $pendaftaran,
            'message' => 'Pengajuan magang berhasil dibatalkan'
        ]);
    }
}
