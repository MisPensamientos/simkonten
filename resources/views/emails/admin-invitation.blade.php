<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Undangan Admin - SIMKONTEN</title>
</head>
<body style="margin:0;padding:24px;background-color:#f3f6fa;font-family:Arial,Helvetica,sans-serif;color:#0f233d;">
    <div style="max-width:560px;margin:0 auto;background-color:#ffffff;border:1px solid #cfd9e8;border-radius:12px;overflow:hidden;">
        <div style="height:4px;background-color:#144b8a;"></div>
        <div style="padding:28px 32px;">
            <p style="margin:0 0 6px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#144b8a;font-weight:700;">
                SIMKONTEN
            </p>
            <h1 style="margin:0 0 14px;font-size:22px;line-height:1.3;color:#0f233d;">
                Undangan Akun Administrator
            </h1>
            <p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#5c4d42;">
                Halo, <strong>{{ $inviterName }}</strong> mengundang Anda untuk bergabung sebagai <strong>Administrator</strong> pada aplikasi manajemen konten <strong>SIMKONTEN</strong> menggunakan email <strong>{{ $invitation->email }}</strong>.
            </p>
            <p style="margin:0 0 22px;font-size:14px;line-height:1.6;color:#5c4d42;">
                Klik tombol di bawah ini untuk melengkapi nama dan membuat kata sandi akun Anda. Tautan ini bersifat sekali pakai dan berlaku hingga <strong>{{ $expiresAtWita }}</strong>.
            </p>
            <div style="margin:0 0 22px;">
                <a href="{{ $acceptUrl }}" style="display:inline-block;padding:12px 22px;background-color:#144b8a;color:#f8fbff;text-decoration:none;border-radius:8px;font-size:14px;font-weight:600;">
                    Aktifkan Akun Admin &rarr;
                </a>
            </div>
            <p style="margin:0 0 8px;font-size:12px;line-height:1.5;color:#4f627a;">
                Jika tombol tidak berfungsi, salin dan buka tautan berikut di peramban Anda:
            </p>
            <p style="margin:0;font-size:11px;line-height:1.5;word-break:break-all;color:#144b8a;">
                {{ $acceptUrl }}
            </p>
        </div>
        <div style="padding:16px 32px;background-color:#f8fafd;border-top:1px solid #e2e9f2;font-size:12px;color:#4f627a;">
            <p style="margin:0;">Jika Anda tidak merasa diundang, abaikan email ini. &copy; {{ date('Y') }} SIMKONTEN.</p>
        </div>
    </div>
</body>
</html>
