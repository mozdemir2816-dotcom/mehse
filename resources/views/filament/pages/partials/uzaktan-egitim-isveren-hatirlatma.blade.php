{{--
    İşverene online eğitim hatırlatması (14.12.2026, App\Support\OnlineEgitimIsverenHatirlatma):
    seçili firmada eğitimini bitirmeyen aktif personel → işverene e-posta + hazır WhatsApp metni.
--}}
@if ($this->firma && $this->isverenBekleyenler->isNotEmpty())
    @php
        $alici = $this->isverenAlici;
        $son = $this->isverenSonHatirlatma;
        $bekleyen = $this->isverenBekleyenler;
        $buton = 'display:inline-flex;align-items:center;gap:.4rem;min-height:2.75rem;padding:.5rem 1rem;border-radius:.55rem;font-size:.88rem;font-weight:600;text-decoration:none;cursor:pointer';
    @endphp
    <x-filament::section icon="heroicon-o-envelope" icon-color="warning" collapsible>
        <x-slot name="heading">İşverene hatırlat — eğitimi bitirmeyen {{ $bekleyen->count() }} çalışan</x-slot>
        <x-slot name="description">
            Liste işverene e-postayla gider; WhatsApp düğmesi aynı mesajı hazır açar, siz gönderirsiniz.
            @if ($this->isverenOtomatikAcik())
                Otomatik hatırlatma açık: atamadan {{ \App\Support\OnlineEgitimIsverenHatirlatma::ARALIK_GUN }} gün sonra başlar, en fazla {{ \App\Support\OnlineEgitimIsverenHatirlatma::ARALIK_GUN }} günde bir gider (Firma Ayarları'ndan kapatılır).
            @else
                Otomatik hatırlatma bu firma için kapalı (Firma Ayarları).
            @endif
        </x-slot>

        <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.6rem 1.2rem;font-size:.88rem;margin:0 0 .8rem">
            <div><dt class="mehse-soluk" style="font-size:.8rem">Alıcı e-posta</dt>
                <dd style="margin:0;font-weight:600">
                    @if ($alici['eposta']) {{ $alici['eposta'] }}
                    @else <span style="color:var(--mt-tehlike-koyu, #b91c1c)">Kayıtlı değil — firma kaydına e-posta girin</span>
                    @endif
                </dd></div>
            <div><dt class="mehse-soluk" style="font-size:.8rem">İşveren telefonu</dt>
                <dd style="margin:0;font-weight:600">{{ $alici['telefon'] ? \App\Filament\Pages\UzaktanEgitimAtama::telefonMaskele($alici['telefon']) : 'Kayıtlı değil — WhatsApp\'ta kişiyi siz seçersiniz' }}</dd></div>
            <div><dt class="mehse-soluk" style="font-size:.8rem">Son hatırlatma</dt>
                <dd style="margin:0;font-weight:600">
                    @if ($son) {{ $son->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} · {{ $son->otomatik ? 'otomatik' : 'elle' }} · {{ $son->kisi_sayisi }} kişi
                    @else Henüz gönderilmedi
                    @endif
                </dd></div>
        </dl>

        <details style="margin-bottom:.8rem;font-size:.85rem">
            <summary style="cursor:pointer;font-weight:600;min-height:2rem">Gidecek liste ({{ $bekleyen->count() }})</summary>
            <ol style="list-style:decimal;padding-left:1.4rem;margin:.4rem 0 0;display:flex;flex-direction:column;gap:.2rem">
                @foreach ($bekleyen as $a)
                    <li wire:key="ish-{{ $a->id }}">{{ $a->calisan->ad_soyad }} <span class="mehse-soluk">— {{ \App\Support\OnlineEgitimIsverenHatirlatma::durumMetni($a) }}</span></li>
                @endforeach
            </ol>
        </details>

        <div style="display:flex;gap:.6rem;flex-wrap:wrap">
            <x-filament::button icon="heroicon-o-envelope" wire:click="isverenHatirlat" wire:loading.attr="disabled" wire:target="isverenHatirlat"
                wire:confirm="Eğitimi bitirmeyen {{ $bekleyen->count() }} çalışanın listesi işverene e-postayla gönderilsin mi?"
                :disabled="! $alici['eposta']">
                <span wire:loading.remove wire:target="isverenHatirlat">E-postayla gönder</span>
                <span wire:loading wire:target="isverenHatirlat">Gönderiliyor…</span>
            </x-filament::button>
            <a href="{{ $this->isverenWhatsappLinki() }}" target="_blank" rel="noopener" style="{{ $buton }};border:1px solid rgb(107 114 128 / .4);color:inherit">
                <x-filament::icon icon="heroicon-o-chat-bubble-left-right" style="width:1.1rem;height:1.1rem" aria-hidden="true" />
                WhatsApp'ta aç
            </a>
        </div>
    </x-filament::section>
@endif
