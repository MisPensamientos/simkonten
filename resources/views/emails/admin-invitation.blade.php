<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Undangan Admin - SIMKONTEN</title>
</head>
<body style="margin:0;padding:24px;background-color:#faf6f1;font-family:Arial,Helvetica,sans-serif;color:#2d241e;">
    <div style="max-width:560px;margin:0 auto;background-color:#ffffff;border:1px solid #ddd0c2;border-radius:12px;overflow:hidden;">
        <div style="height:4px;background-color:#9e6547;"></div>
        <div style="padding:28px 32px;">
            <p style="margin:0 0 6px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#865339;font-weight:700;">
                SIMKONTEN &middot; Kantor Imigrasi TPI I Banjarbaru
            </p>
            <h1 style="margin:0 0 14px;font-size:22px;line-height:1.3;color:#2d241e;">
                Undangan Akun Administrator
            </h1>
            <p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#5c4d42;">
                Halo, <strong>{{ $inviterName }}</strong> mengundang Anda untuk bergabung sebagai <strong>Administrator</strong> pada aplikasi manajemen konten <strong>SIMKONTEN</strong> menggunakan email <strong>{{ $invitation->email }}</strong>.
            </p>
            <p style="margin:0 0 22px;font-size:14px;line-height:1.6;color:#5c4d42;">
                Klik tombol di bawah ini untuk melengkapi nama dan membuat kata sandi akun Anda. Tautan ini bersifat sekali pakai dan berlaku hingga <strong>{{ $expiresAtWita }}</strong>.
            </p>
            <div style="margin:0 0 22px;">
                <a href="{{ $acceptUrl }}" style="display:inline-block;padding:12px 22px;background-color:#9e6547;color:#fffbf7;text-decoration:none;border-radius:8px;font-size:14px;font-weight:600;">
                    Aktifkan Akun Admin &rarr;
                </a>
            </div>
            <p style="margin:0 0 8px;font-size:12px;line-height:1.5;color:#66584d;">
                Jika tombol tidak berfungsi, salin dan buka tautan berikut di peramban Anda:
            </p>
            <p style="margin:0;font-size:11px;line-height:1.5;word-break:break-all;color:#865339;">
                {{ $acceptUrl }}
            </p>
        </div>
        <div style="padding:16px 32px;background-color:#fdfbf8;border-top:1px solid #e9dfd4;font-size:12px;color:#66584d;">
            <p style="margin:0;">Jika Anda tidak merasa diundang, abaikan email ini. &copy; {{ date('Y') }} SIMKONTEN.</p>
        </div>
    </div>
</body>
</html>
