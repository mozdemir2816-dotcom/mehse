@if ($pasifZimmetliler !== [])
    <div role="alert" style="border:1px solid var(--mt-tehlike, #dc2626);background:rgb(220 38 38 / .08);border-radius:.6rem;padding:.7rem 1rem;font-size:.85rem">
        <strong>⚠ Pasif çalışan üzerinde aktif zimmet var</strong> — KKD'leri iade alın. Pasif çalışana yeni zimmet verilemez.
        <ul style="margin:.35rem 0 0;padding-left:1.1rem;list-style:disc">
            @foreach ($pasifZimmetliler as $ad => $adet)
                <li>{{ $ad }}: {{ $adet }} kalem</li>
            @endforeach
        </ul>
    </div>
@endif
