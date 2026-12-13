<x-filament-widgets::widget>
    <section class="mehse-hosgeldin mehse-kokpit" style="margin-bottom:.9rem">
        <div class="mehse-hosgeldin-sol">
            <div class="mehse-kokpit-baslik-satir">
                <h2 class="mehse-hosgeldin-baslik">Hoş geldiniz, Dr. {{ $hekimAdi }}</h2>
                <span class="mehse-kokpit-rozet">İşyeri Hekimi · KVKK İzole</span>
            </div>
            <p class="mehse-hosgeldin-alt">
                {{ $tarih }} · Atandığınız <strong>{{ $firmaSayisi }}</strong> aktif işyeri · <strong>{{ $calisanSayisi }}</strong> aktif çalışan
            </p>
            <div class="mehse-hosgeldin-eylemler">
                <a href="{{ $linkler['gozetim'] }}" class="mehse-hosgeldin-eylem mehse-hosgeldin-eylem-birincil">
                    <x-filament::icon icon="heroicon-o-heart" class="mehse-hosgeldin-eylem-ikon" />
                    <span>İşe Giriş &amp; Periyodik Muayeneler</span>
                </a>
                <a href="{{ $linkler['muayene'] }}" class="mehse-hosgeldin-eylem">
                    <x-filament::icon icon="heroicon-o-document-plus" class="mehse-hosgeldin-eylem-ikon" />
                    <span>EK-2 Muayene &amp; Tahlil</span>
                </a>
                <a href="{{ $linkler['meslek'] }}" class="mehse-hosgeldin-eylem">
                    <x-filament::icon icon="heroicon-o-exclamation-triangle" class="mehse-hosgeldin-eylem-ikon" />
                    <span>Meslek Hastalığı</span>
                </a>
                <a href="{{ $linkler['teblig'] }}" class="mehse-hosgeldin-eylem">
                    <x-filament::icon icon="heroicon-o-shield-check" class="mehse-hosgeldin-eylem-ikon" />
                    <span>Sağlık Tebliği Gönder</span>
                </a>
            </div>
        </div>
    </section>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.75rem;margin-bottom:1rem">
        <a href="{{ $linkler['gozetim'] }}" style="display:flex;align-items:center;justify-content:space-between;padding:.8rem 1rem;border-radius:.75rem;border:1px solid rgb(225 29 72 / .28);background:rgb(225 29 72 / .05);text-decoration:none">
            <div>
                <div style="font-size:.75rem;font-weight:700;color:var(--mt-tehlike, #BE123C);text-transform:uppercase">Süresi Geçen Muayene</div>
                <div style="font-size:.75rem;color:var(--mt-metin-soluk, #64748B);margin-top:.15rem">Acil yenileme gerekli</div>
            </div>
            <div style="font-size:1.6rem;font-weight:800;color:var(--mt-tehlike, #BE123C)">{{ $gecmisSayisi }}</div>
        </a>
        <a href="{{ $linkler['gozetim'] }}" style="display:flex;align-items:center;justify-content:space-between;padding:.8rem 1rem;border-radius:.75rem;border:1px solid rgb(217 119 6 / .28);background:rgb(217 119 6 / .06);text-decoration:none">
            <div>
                <div style="font-size:.75rem;font-weight:700;color:var(--mt-uyari, #B45309);text-transform:uppercase">Yaklaşan (30 Gün)</div>
                <div style="font-size:.75rem;color:var(--mt-metin-soluk, #64748B);margin-top:.15rem">Periyodik kontrol takvimi</div>
            </div>
            <div style="font-size:1.6rem;font-weight:800;color:var(--mt-uyari, #B45309)">{{ $yaklasanSayisi }}</div>
        </a>
        <a href="{{ $linkler['teblig'] }}" style="display:flex;align-items:center;justify-content:space-between;padding:.8rem 1rem;border-radius:.75rem;border:1px solid rgb(3 105 161 / .28);background:rgb(3 105 161 / .05);text-decoration:none">
            <div>
                <div style="font-size:.75rem;font-weight:700;color:var(--mt-vurgu, #0369A1);text-transform:uppercase">Onay Bekleyen Sağlık Tebliği</div>
                <div style="font-size:.75rem;color:var(--mt-metin-soluk, #64748B);margin-top:.15rem">İşveren tebellüğü bekleniyor</div>
            </div>
            <div style="font-size:1.6rem;font-weight:800;color:var(--mt-vurgu, #0369A1)">{{ $bekleyenTeblig }}</div>
        </a>
        <a href="{{ $linkler['calisan'] }}" style="display:flex;align-items:center;justify-content:space-between;padding:.8rem 1rem;border-radius:.75rem;border:1px solid rgb(4 120 87 / .28);background:rgb(4 120 87 / .05);text-decoration:none">
            <div>
                <div style="font-size:.75rem;font-weight:700;color:var(--mt-basari-koyu, #047857);text-transform:uppercase">Atanan Firmalar / Çalışan</div>
                <div style="font-size:.75rem;color:var(--mt-metin-soluk, #64748B);margin-top:.15rem">{{ $firmaSayisi }} firma (salt okunur liste)</div>
            </div>
            <div style="font-size:1.6rem;font-weight:800;color:var(--mt-basari-koyu, #047857)">{{ $calisanSayisi }}</div>
        </a>
    </div>

    <x-filament::section icon="heroicon-o-calendar-days" icon-color="danger">
        <x-slot name="heading">Atandığınız Firmalarda Yaklaşan ve Süresi Geçen Muayeneler ({{ $kalemler->count() }})</x-slot>

        @if ($kalemler->isEmpty())
            <p style="font-size:.84rem;color:var(--mt-metin-soluk, #64748B)">Atandığınız firmalarda 30 gün içinde dolacak veya süresi geçmiş periyodik muayene bulunmamaktadır.</p>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.83rem">
                    <thead>
                        <tr style="border-bottom:1px solid var(--mt-kenar, #E2E8F0);text-align:left;color:var(--mt-metin, #475569)">
                            <th style="padding:.5rem">Firma</th>
                            <th style="padding:.5rem">Çalışan</th>
                            <th style="padding:.5rem">Muayene Türü</th>
                            <th style="padding:.5rem">Geçerlilik / Kontrol</th>
                            <th style="padding:.5rem">Durum</th>
                            <th style="padding:.5rem;text-align:right">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($kalemler as $k)
                            <tr style="border-bottom:1px solid var(--mt-yuzey-2, #F1F5F9)">
                                <td style="padding:.5rem;font-weight:600">{{ $k['firma'] }}</td>
                                <td style="padding:.5rem">{{ $k['ad_soyad'] }}</td>
                                <td style="padding:.5rem">{{ $k['tur'] }}</td>
                                <td style="padding:.5rem;font-weight:600">{{ $k['sonraki'] }}</td>
                                <td style="padding:.5rem">
                                    <x-filament::badge :color="$k['durum'] === 'gecmis' ? 'danger' : 'warning'">
                                        {{ $k['kalan_gun'] < 0 ? abs($k['kalan_gun']).' gün geçti' : ($k['kalan_gun'] === 0 ? 'Bugün' : $k['kalan_gun'].' gün kaldı') }}
                                    </x-filament::badge>
                                </td>
                                <td style="padding:.5rem;text-align:right;white-space:nowrap">
                                    <a href="{{ \App\Filament\Pages\MuayeneFormu::getUrl(array_filter(['firma' => $k['firma_id'], 'calisan' => $k['calisan_id']])) }}"
                                       style="font-size:.76rem;font-weight:700;color:var(--mt-vurgu, #2563EB);text-decoration:none">EK-2 Aç →</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
