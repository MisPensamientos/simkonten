<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atur Ulang Kata Sandi — SIMKONTEN</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f6f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#111827;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f4f6f9;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="padding:26px 32px 20px;border-bottom:1px solid #eef2f6;">
                            <div style="font-size:21px;font-weight:700;letter-spacing:-0.02em;color:#0f294a;">SIMKONTEN.</div>
                            <div style="font-size:12px;color:#64748b;margin-top:2px;">Kantor Imigrasi Kelas I TPI Banjarmasin</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px 32px;">
                            <h1 style="margin:0 0 12px;font-size:19px;font-weight:600;color:#0f294a;">Permintaan Atur Ulang Kata Sandi</h1>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#334155;">
                                Halo <strong>{{ $user->name }}</strong> ({{ '@' . ($user->username ?: $user->email) }}), kami menerima permintaan atur ulang kata sandi pada <strong>{{ $requestedAt }}</strong>.
                            </p>
                            <p style="margin:0 0 24px;font-size:14px;line-height:1.6;color:#334155;">
                                Klik tombol di bawah ini untuk membuat kata sandi baru. Tautan ini berlaku selama <strong>{{ $expireMinutes }} menit</strong>.
                            </p>
                            <table role="presentation" cellspacing="0" cellpadding="0" style="margin:0 0 24px;">
                                <tr>
                                    <td style="border-radius:8px;background-color:#1e4d8c;">
                                        <a href="{{ $resetUrl }}" style="display:inline-block;padding:12px 22px;font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;">
                                            Atur Ulang Kata Sandi
                                        </a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:0 0 8px;font-size:12px;line-height:1.5;color:#64748b;">
                                Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di browser Anda:
                            </p>
                            <p style="margin:0 0 20px;font-size:12px;line-height:1.5;word-break:break-all;color:#1e4d8c;">
                                {{ $resetUrl }}
                            </p>
                            <p style="margin:0;font-size:12px;line-height:1.5;color:#64748b;">
                                Jika Anda tidak meminta pengaturan ulang kata sandi, abaikan email ini. Kata sandi akun Anda tidak akan berubah.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 32px;background-color:#f8fafc;border-top:1px solid #eef2f6;font-size:11px;color:#64748b;">
                            Email otomatis dari sistem internal SIMKONTEN &middot; https://simkonten.web.id
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
