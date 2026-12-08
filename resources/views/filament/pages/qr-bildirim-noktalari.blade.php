<x-filament-panels::page>
    <p class="mehse-bolum-aciklama">
        Her firma ve çalışma bölümü için giriş gerektirmeyen benzersiz <strong>/bildir/{token}</strong> bağlantısı ve indirilebilir
        <strong>SVG / PNG QR kodu</strong> üretin. Çalışanlar telefon kamerasıyla okutup <em>Ramak Kala</em> veya <em>Tehlikeli Durum</em>
        bildirdiğinde ilgili işverene ve atanan İSG uzmanına eşzamanlı <strong>sistem içi bildirim, e-posta ve WhatsApp Cloud API</strong> uyarısı gider.
    </p>

    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:4px">
        <span class="mehse-badge mehse-badge-dusuk">✓ Sistem İçi Bildirim (DB) Aktif</span>
        <span class="mehse-badge mehse-badge-dusuk">✓ E-posta Bildirimi Aktif</span>
        @if ($this->whatsappHazirMi)
            <span class="mehse-badge mehse-badge-dusuk">✓ WhatsApp Cloud API Bağlı</span>
        @else
            <span class="mehse-badge mehse-badge-orta" title=".env dosyasında WHATSAPP_CLOUD_ENABLED=true, WHATSAPP_CLOUD_PHONE_NUMBER_ID ve WHATSAPP_CLOUD_ACCESS_TOKEN tanımlandığında otomatik aktif olur.">
                ⓘ WhatsApp Cloud API (.env anahtarları bekleniyor)
            </span>
        @endif
    </div>

    @if (! $this->tabloHazirMi)
        <div style="padding:14px 16px;border-radius:10px;border:1px solid #FCA5A5;background:#FEE2E2;color:#991B1B;font-size:13.5px">
            <strong>Kurulum bekleniyor:</strong> <code>qr_bildirim_noktalari</code> tablosu henüz oluşturulmamış (<code>php artisan kurulum:qr-bildirim</code>).
        </div>
    @else
        {{-- FİRMA SEÇİMİ VE YENİ BÖLÜM QR OLUŞTURMA --}}
        <x-filament::section icon="heroicon-o-qr-code" icon-color="primary">
            <x-slot name="heading">Firma &amp; Bölüm İçin Yeni QR Bildirim Noktası Oluştur</x-slot>
            <x-slot name="description">Her bölüm (örn. Pres Hattı, Depo, B Blok İskele, Kaynak Atölyesi) için ayrı benzersiz token ve QR kodu oluşturabilirsiniz.</x-slot>

            <div class="mehse-izgara">
                <div>
                    <label class="mehse-etiket">Firma <span class="mehse-hata">*</span></label>
                    <select wire:model.live="firmaId" class="mehse-girdi">
                        <option value="">— Firma seçin —</option>
                        @foreach ($this->firmalar as $id => $ad)
                            <option value="{{ $id }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mehse-etiket">Bölüm / Çalışma Alanı <span class="mehse-hata">*</span></label>
                    <input type="text" wire:model="bolum" placeholder="Örn: Pres Hattı, B Blok İskele, Sevkiyat Deposu" class="mehse-girdi">
                    @error('bolum') <div class="mehse-hata" style="font-size:12px;margin-top:4px">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label class="mehse-etiket">Konum Notu (Opsiyonel)</label>
                    <input type="text" wire:model="aciklama" placeholder="Örn: Giriş panosu yanı" class="mehse-girdi">
                </div>
            </div>

            <div style="margin-top:14px">
                <x-filament::button wire:click="noktaOlustur" color="primary" icon="heroicon-o-plus-circle">
                    Benzersiz QR Kodu Oluştur
                </x-filament::button>
            </div>
        </x-filament::section>

        @if ($this->firma)
            <x-filament::section icon="heroicon-o-squares-2x2" icon-color="gray">
                <x-slot name="heading">{{ $this->firma->unvan }} — QR Bildirim Noktaları ({{ $this->noktalar->count() }})</x-slot>

                @if ($this->noktalar->isEmpty())
                    <p style="font-size:13.5px;color:#64748B">Bu firma için henüz QR bildirim noktası oluşturulmadı. Yukarıdan bölüm adı girerek ilk QR kodunu üretebilirsiniz.</p>
                @else
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,340px),1fr));gap:16px">
                        @foreach ($this->noktalar as $n)
                            @php
                                $url = $n->bildirimUrl();
                                $qrSrc = \App\Support\QrBildirimKoduUretici::svgDataUri($url);
                            @endphp
                            <div wire:key="qr-nokta-{{ $n->id }}" style="border:1px solid #E2E8F0;border-radius:12px;padding:16px;background:#FFFFFF;display:flex;flex-direction:column;gap:12px">
                                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px">
                                    <div>
                                        <div style="font-size:15px;font-weight:700;color:#0F172A">{{ $n->bolum }}</div>
                                        @if ($n->aciklama)
                                            <div style="font-size:12px;color:#64748B">{{ $n->aciklama }}</div>
                                        @endif
                                    </div>
                                    <span class="mehse-badge {{ $n->aktif ? 'mehse-badge-dusuk' : 'mehse-badge-orta' }}">
                                        {{ $n->aktif ? 'Aktif' : 'Pasif' }}
                                    </span>
                                </div>

                                <div style="display:flex;gap:14px;align-items:center">
                                    <div style="width:112px;height:112px;flex-shrink:0;border:1px solid #E2E8F0;border-radius:8px;padding:6px;background:#FFFFFF">
                                        <img src="{{ $qrSrc }}" alt="{{ $n->bolum }} QR Kodu" style="width:100%;height:100%;display:block">
                                    </div>
                                    <div style="min-width:0;flex:1;font-size:12.5px;color:#475569;display:flex;flex-direction:column;gap:6px">
                                        <div>
                                            <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:#64748B">Public Bildirim Adresi</div>
                                            <a href="{{ $url }}" target="_blank" class="mehse-mono" style="font-size:11.5px;color:#1D4ED8;word-break:break-all;text-decoration:underline">{{ $url }}</a>
                                        </div>
                                        <div>
                                            <strong>Bildirim Sayısı:</strong> {{ $n->bildirim_sayisi }}
                                            @if ($n->son_bildirim_at)
                                                · Son: {{ $n->son_bildirim_at->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <div style="display:flex;flex-wrap:wrap;gap:6px;padding-top:10px;border-top:1px solid #F1F5F9">
                                    <x-filament::button size="xs" color="primary" icon="heroicon-o-arrow-down-tray" wire:click="svgIndir({{ $n->id }})">
                                        SVG İndir
                                    </x-filament::button>
                                    <x-filament::button size="xs" color="gray" outlined icon="heroicon-o-photo" wire:click="pngIndir({{ $n->id }})">
                                        PNG İndir
                                    </x-filament::button>
                                    <x-filament::button size="xs" color="gray" outlined wire:click="durumDegistir({{ $n->id }})">
                                        {{ $n->aktif ? 'Pasife Al' : 'Aktifleştir' }}
                                    </x-filament::button>
                                    <x-filament::button size="xs" color="warning" outlined wire:click="tokenYenile({{ $n->id }})" wire:confirm="Token yenilendiğinde önceki QR afişi geçersiz olur. Devam edilsin mi?">
                                        Token Yenile
                                    </x-filament::button>
                                    <x-filament::button size="xs" color="danger" outlined wire:click="sil({{ $n->id }})" wire:confirm="Bu QR bildirim noktası silinsin mi?">
                                        Sil
                                    </x-filament::button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
