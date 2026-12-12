<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Penerimaan Magang</title>
</head>
<body style="margin:0;padding:24px 12px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#172033;">
    @php
        $peserta = $pendaftaran->user->name ?? $pendaftaran->user->nama ?? 'Peserta Magang';
        $periode = $pendaftaran->periode;
        $rentangPeriode = $periode && $periode->tanggal_mulai && $periode->tanggal_selesai
            ? \Illuminate\Support\Carbon::parse($periode->tanggal_mulai)->locale('id')->translatedFormat('d F Y')
                .' s/d '.\Illuminate\Support\Carbon::parse($periode->tanggal_selesai)->locale('id')->translatedFormat('d F Y')
            : 'Silakan hubungi admin untuk memastikan jadwal periode magang.';
    @endphp

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:760px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;">
        <tr>
            <td style="padding:28px 32px;background:#1e3a8a;color:#ffffff;">
                <div style="font-size:12px;font-weight:700;letter-spacing:1.5px;color:#bfdbfe;">PAM TECHNO &middot; PORTAL MAGANG</div>
                <h1 style="margin:12px 0 0;font-size:24px;line-height:1.3;">Penerimaan magang</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:28px 32px;">
                <p style="margin:0 0 12px;font-size:15px;line-height:1.7;">Hai {{ $peserta }},</p>
                <p style="margin:0 0 22px;font-size:14px;line-height:1.7;color:#475569;">
                    Selamat, Anda dinyatakan diterima untuk melaksanakan program magang di
                    <strong>CV Putra Anugrah Mandiri</strong>. Berikut ringkasan data pendaftaran Anda.
                </p>

                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:13px;">
                    <tr><td style="padding:10px 12px;width:155px;background:#f8fafc;color:#64748b;font-weight:700;">Nama peserta</td><td style="padding:10px 12px;border-bottom:1px solid #e2e8f0;">{{ $peserta }}</td></tr>
                    <tr><td style="padding:10px 12px;background:#f8fafc;color:#64748b;font-weight:700;">Email</td><td style="padding:10px 12px;border-bottom:1px solid #e2e8f0;">{{ $pendaftaran->user->email ?? '-' }}</td></tr>
                    <tr><td style="padding:10px 12px;background:#f8fafc;color:#64748b;font-weight:700;">NIM</td><td style="padding:10px 12px;border-bottom:1px solid #e2e8f0;">{{ $pendaftaran->user->nim ?: '-' }}</td></tr>
                    <tr><td style="padding:10px 12px;background:#f8fafc;color:#64748b;font-weight:700;">Asal kampus</td><td style="padding:10px 12px;border-bottom:1px solid #e2e8f0;">{{ $pendaftaran->asal_instansi ?: '-' }}</td></tr>
                    <tr><td style="padding:10px 12px;background:#f8fafc;color:#64748b;font-weight:700;">Program studi</td><td style="padding:10px 12px;border-bottom:1px solid #e2e8f0;">{{ $pendaftaran->user->program_studi ?: '-' }}</td></tr>
                    <tr>
                        <td style="padding:10px 12px;background:#f8fafc;color:#64748b;font-weight:700;">Periode magang</td>
                        <td style="padding:10px 12px;">{{ $periode->nama_periode ?? 'Periode magang' }}<br><span style="color:#64748b;">{{ $rentangPeriode }}</span></td>
                    </tr>
                </table>

                <p style="margin:22px 0 18px;font-size:14px;line-height:1.7;color:#475569;">
                    Surat penerimaan resmi terlampir pada email ini. Anda dapat melanjutkan ke portal peserta untuk melihat informasi magang dan mengunduh surat tersebut.
                </p>
                <a href="{{ $loginUrl }}" style="display:inline-block;padding:12px 20px;background:#2563eb;border-radius:8px;color:#ffffff;text-decoration:none;font-size:13px;font-weight:700;">Lanjut ke portal</a>

                <p style="margin:24px 0 0;font-size:14px;line-height:1.7;color:#475569;">
                    Selamat bergabung. Mohon menaati peraturan dan tata tertib yang berlaku selama program magang.
                </p>
                <p style="margin:16px 0 0;font-size:14px;line-height:1.7;">Hormat kami,<br><strong>Admin Penerimaan Magang</strong><br>CV Putra Anugrah Mandiri</p>
            </td>
        </tr>
        <tr>
            <td style="padding:18px 32px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:11px;line-height:1.6;color:#64748b;">
                Email ini dikirim otomatis oleh Portal Magang PAM TECHNO. Simpan email dan lampiran surat penerimaan ini sebagai arsip Anda.
            </td>
        </tr>
    </table>
</body>
</html>
