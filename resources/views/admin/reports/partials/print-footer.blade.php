@php
    $printedDate = \App\Services\TimezoneService::formatHumanWita(now(), 'd F Y');
    $signerName = auth()->user()?->name ?? 'Administrator';
    $reportTitle = $title ?? trim($__env->yieldContent('page-title', 'Laporan'));
@endphp

<div data-print-only class="hidden">
    <table class="print-report-sign-table" aria-label="Pengesahan laporan">
        <tbody>
            <tr>
                <td>
                    <p>Dibuat oleh,</p>
                    <p>Administrator SIMKONTEN</p>
                    <div class="print-report-signature-space"></div>
                    <p class="print-report-signature-name">{{ $signerName }}</p>
                </td>
                <td>
                    <p>Banjarbaru, {{ $printedDate }}</p>
                    <p>Mengetahui, Kepala Seksi TIKIM</p>
                    <div class="print-report-signature-space"></div>
                    <p class="print-report-signature-name">( .................................................. )</p>
                </td>
            </tr>
        </tbody>
    </table>

    <div class="print-report-footer-line">
        Kantor Imigrasi Kelas I TPI Banjarmasin &mdash; {{ $reportTitle }}
    </div>
</div>
