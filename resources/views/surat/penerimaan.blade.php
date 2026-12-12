<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 1cm 3cm 3cm 3cm; }
        body { font-family: DejaVu Sans, sans-serif; color: #263142; font-size: 10.5px; line-height: 1.7; }
        .letterhead { width: 100%; border-collapse: collapse; border-bottom: 3px solid #0b1f3a; margin-bottom: 24px; }
        .letterhead td { vertical-align: middle; padding-bottom: 9px; }
        .logo-cell { width: 76px; }
        .logo { width: 68px; height: 68px; }
        .chevron-cell { width: 195px; }
        .chevron { width: 58px; height: 62px; }
        .company-cell { text-align: right; }
        .company-name { color: #0b1f3a; font-size: 18px; font-weight: bold; font-style: italic; line-height: 1.4; }
        .company-details { color: #0b1f3a; font-size: 8.5px; font-weight: bold; line-height: 1.45; }
        .date { text-align: right; margin: 20px 0 22px; }
        .title { text-align: center; font-size: 13px; font-weight: bold; text-decoration: underline; margin: 0 0 24px; }
        p { margin: 0 0 11px; text-align: justify; }
        .identity { border-collapse: collapse; margin: 18px 0 19px 24px; }
        .identity td { padding: 1px 5px 1px 0; vertical-align: top; }
        .identity-label { width: 92px; }
        .identity-separator { width: 12px; }
        .period-dates { padding-left: 0 !important; }
        .signature { width: 230px; margin: 36px 0 0 auto; text-align: left; }
        .signature-name { margin-top: 55px; font-weight: bold; text-decoration: underline; }
        .footer { position: fixed; bottom: -47px; left: 0; right: 0; }
        .footer-table { width: 100%; border-collapse: collapse; }
        .footer-table td { vertical-align: middle; }
        .footer-chevron { width: 62px; color: #0b1f3a; font-size: 45px; font-weight: bold; line-height: 1; }
        .footer-content { border-top: 3px solid #0b1f3a; padding-top: 13px; text-align: center; color: #0b1f3a; font-size: 14px; font-weight: bold; }
    </style>
</head>
<body>
    <table class="letterhead">
        <tr>
            <td class="logo-cell">
                <img class="logo" src="{{ public_path('images/pam-techno-logo.png') }}" alt="Logo PAM TECHNO">
            </td>
            <td class="chevron-cell">
                <svg class="chevron" viewBox="0 0 76 80" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path fill="#0b1f3a" d="M0 0h22l27 40-27 40H0l27-40z"/>
                    <path fill="#0b1f3a" d="M31 0h22l27 40-27 40H31l27-40z"/>
                </svg>
            </td>
            <td class="company-cell">
                <div class="company-name">CV. PUTRA ANUGRAH MANDIRI</div>
                <div class="company-details">
                    Jl. M. Yunus No. 06 Kalawi<br>
                    Kel. Lubuk Lintah Padang<br>
                    +6285274828427 | +625274153595<br>
                    putra.anugrahmandiri2016@gmail.com<br>
                    www.pam-techno.co.id
                </div>
            </td>
        </tr>
    </table>

    <div class="date">Padang, {{ $tanggalSurat->locale('id')->translatedFormat('d F Y') }}</div>
    <div class="title">SURAT PENERIMAAN MAGANG</div>

    <p>Dengan hormat,</p>
    <p>
        Berdasarkan surat permohonan magang kerja yang diajukan oleh mahasiswa dari
        <strong>{{ $pendaftaran->asal_instansi ?: '-' }}</strong> kepada PAM TECHNO, dengan ini kami memberitahukan
        bahwa permohonan magang kerja tersebut dapat kami terima. Adapun data peserta adalah sebagai berikut:
    </p>

    <table class="identity">
        <tr>
            <td class="identity-label">Nama</td><td class="identity-separator">:</td>
            <td>{{ $pendaftaran->user->name ?? $pendaftaran->user->nama ?? '-' }}</td>
        </tr>
        <tr>
            <td class="identity-label">NIM</td><td class="identity-separator">:</td>
            <td>{{ $pendaftaran->user->nim ?? '-' }}</td>
        </tr>
        <tr>
            <td class="identity-label">Periode magang</td><td class="identity-separator">:</td>
            <td>
                {{ $pendaftaran->periode->nama_periode ?? 'Belum ditentukan' }}
                @if ($pendaftaran->periode?->tanggal_mulai && $pendaftaran->periode?->tanggal_selesai)
                    <br>
                    {{ \Illuminate\Support\Carbon::parse($pendaftaran->periode->tanggal_mulai)->locale('id')->translatedFormat('d F Y') }}
                    s.d.
                    {{ \Illuminate\Support\Carbon::parse($pendaftaran->periode->tanggal_selesai)->locale('id')->translatedFormat('d F Y') }}
                @endif
            </td>
        </tr>
    </table>

    <p>
        Dalam pelaksanaan magang kerja, peserta dimohon untuk menaati seluruh peraturan dan tata tertib yang berlaku
        di perusahaan.
    </p>
    <p>Demikian surat ini kami sampaikan. Atas perhatian dan kerja sama yang baik, kami ucapkan terima kasih.</p>

    <div class="signature">
        <div>Hormat kami,</div>
        <div>PAM TECHNO</div>
        <div class="signature-name">Admin Penerimaan Magang</div>
    </div>

    <div class="footer">
        <table class="footer-table">
            <tr>
                <td class="footer-chevron">&#187;</td>
                <td class="footer-content">IT DEVELOPER | MAINTENANCE | SUPPLIER</td>
            </tr>
        </table>
    </div>
</body>
</html>
