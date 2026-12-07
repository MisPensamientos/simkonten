<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $notification->title }}</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            margin: 0;
            padding: 0;
            line-height: 1.6;
        }
        .container {
            max-width: 600px;
            margin: 20px auto;
            background-color: #ffffff;
            border-radius: 8px;
            overflow: hidden;
            border: 1px solid #e2e8f0;
        }
        .header {
            background-color: #1d4ed8;
            padding: 24px;
            text-align: center;
            color: #ffffff;
        }
        .header h1 {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }
        .content-body {
            padding: 28px 24px;
        }
        .greeting {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 12px;
            color: #0f172a;
        }
        .message-box {
            background-color: #f1f5f9;
            border-left: 4px solid #1d4ed8;
            padding: 14px 16px;
            margin: 16px 0;
            border-radius: 0 6px 6px 0;
            font-size: 15px;
            color: #334155;
        }
        .details-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            font-size: 14px;
        }
        .details-table th, .details-table td {
            padding: 10px 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        .details-table th {
            width: 35%;
            color: #64748b;
            font-weight: 500;
            background-color: #f8fafc;
        }
        .details-table td {
            color: #0f172a;
            font-weight: 600;
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            font-size: 12px;
            font-weight: 600;
            border-radius: 9999px;
            background-color: #e0e7ff;
            color: #3730a3;
        }
        .badge-draft { background-color: #f1f5f9; color: #475569; }
        .badge-in_progress { background-color: #dbeafe; color: #1e40af; }
        .badge-published { background-color: #dcfce7; color: #166534; }
        .badge-overdue { background-color: #fee2e2; color: #991b1b; }
        .button-wrapper {
            text-align: center;
            margin: 28px 0 16px;
        }
        .button {
            display: inline-block;
            background-color: #1d4ed8;
            color: #ffffff !important;
            text-decoration: none;
            padding: 12px 28px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 14px;
        }
        .footer {
            background-color: #f8fafc;
            padding: 18px 24px;
            text-align: center;
            font-size: 12px;
            color: #94a3b8;
            border-top: 1px solid #e2e8f0;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>SIMKONTEN</h1>
            <p style="margin: 4px 0 0; font-size: 13px; opacity: 0.9;">Sistem Informasi Manajemen &amp; Monitoring Konten</p>
        </div>

        <div class="content-body">
            <div class="greeting">Halo, {{ $recipient?->name ?? 'Admin' }}</div>

            <p style="margin: 0 0 12px; font-size: 14px; color: #475569;">
                Terdapat pembaruan notifikasi pada sistem SIMKONTEN:
            </p>

            <div class="message-box">
                <strong style="display: block; margin-bottom: 4px; color: #0f172a;">{{ $notification->title }}</strong>
                {{ $notification->message }}
            </div>

            <table class="details-table">
                <tr>
                    <th>Jenis Notifikasi</th>
                    <td>
                        <span class="badge">{{ $typeLabel }}</span>
                    </td>
                </tr>
                @if ($content)
                    <tr>
                        <th>Nama Konten</th>
                        <td>{{ $content->title }}</td>
                    </tr>
                    <tr>
                        <th>Status</th>
                        <td>
                            <span class="badge badge-{{ strtolower($content->status) }}">{{ $content->status }}</span>
                        </td>
                    </tr>
                    <tr>
                        <th>Jadwal Tayang</th>
                        <td>{{ $content->scheduled_at ? \App\Services\TimezoneService::formatHumanWita($content->scheduled_at) : 'Belum dijadwalkan' }}</td>
                    </tr>
                    @if ($content->contentType)
                        <tr>
                            <th>Jenis Konten</th>
                            <td>{{ $content->contentType->name }}</td>
                        </tr>
                    @endif
                @endif
                <tr>
                    <th>Waktu Notifikasi</th>
                    <td>{{ \App\Services\TimezoneService::formatHumanWita($notification->created_at ?? now()) }}</td>
                </tr>
            </table>

            <div class="button-wrapper">
                <a href="{{ $actionUrl }}" class="button" target="_blank">
                    {{ $content ? 'Buka Detail Konten' : 'Buka Pusat Notifikasi' }} &rarr;
                </a>
            </div>
        </div>

        <div class="footer">
            <p style="margin: 0 0 4px;">Email ini dikirimkan secara otomatis oleh sistem SIMKONTEN.</p>
            <p style="margin: 0;">&copy; {{ date('Y') }} SIMKONTEN. Semua hak dilindungi.</p>
        </div>
    </div>
</body>
</html>

