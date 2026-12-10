@php
    $printedDate = \App\Services\TimezoneService::formatHumanWita(now(), 'd F Y');
    $signerName = auth()->user()?->name ?? 'Administrator';
@endphp

<div data-print-only class="hidden">
    <div class="print-report-signature">
        <div class="print-report-signature-box">
            <p>Dicetak pada {{ $printedDate }}</p>
            <p style="margin-top: 2px;">Administrator SIMKONTEN</p>
            <div class="print-report-signature-space"></div>
            <p class="print-report-signature-name">{{ $signerName }}</p>
        </div>
    </div>
</div>
