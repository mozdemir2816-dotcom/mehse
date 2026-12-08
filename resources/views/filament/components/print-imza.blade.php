{{--
    Tarayıcıdan doğrudan A4 yazdırma (Ctrl+P) için sayfa sonunda yalnızca baskıda
    (.print-only) görünen 3 sütunlu Resmi İmza Bloğu.
--}}
@php
    $aktifFirmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::oturumdaki();
    $baskiFirma = $aktifFirmaId ? \App\Models\Firma::query()->with(['igu', 'isyeriHekimi'])->find($aktifFirmaId) : null;
@endphp

<div class="print-only" aria-hidden="true">
    @include('pdf.partials.resmi-imza-blogu', [
        'firma' => $baskiFirma,
        'hekimDahil' => true,
        'tarih' => now()->format('d.m.Y'),
    ])
</div>
