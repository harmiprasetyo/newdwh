<div class="bph-notice mb-3">
    <span class="badge bg-warning text-dark">PREVIEW · NOT APPROVED</span>
    <span>Data {{ \Carbon\Carbon::parse($period['from'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($period['to'])->format('d/m/Y') }}.
        @if($period['partial']) Cakupan bulan parsial. @endif
        Angka hanya dari baris yang lolos aturan preview; data tanpa mapping valid atau masih ambigu tidak dihitung.
    </span>
</div>
