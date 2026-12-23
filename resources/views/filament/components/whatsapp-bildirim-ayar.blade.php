{{--
    Ayarlar > WhatsApp Bildirim & Test bölümü.
    Gizli anahtar/token değerleri kesinlikle render edilmez; yalnızca Tanımlı/Eksik durumu ve son gönderim logları gösterilir.
--}}
@php
    /** @var array{aktif: bool, token_tanimli: bool, phone_number_id_tanimli: bool, business_account_id_tanimli: bool, webhook_token_tanimli: bool, api_version: string, timeout: int, template_lang: string, hazir: bool} $ozet */
    /** @var array<int, array{tarih: string, firma: string, tur: string, telefon: string, sablon: string, durum: string, meta_id: ?string, hata: ?string}> $loglar */
    /** @var bool $testYetkili */
@endphp

<div style="display:flex;flex-direction:column;gap:14px">
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px;border:1px solid #E2E8F0;border-radius:10px;background:#F8FAFC">
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            @if ($ozet['hazir'])
                <span class="mehse-badge mehse-badge-dusuk">Aktif · Gönderime Hazır</span>
            @elseif ($ozet['aktif'])
                <span class="mehse-badge mehse-badge-orta">Aktif · Eksik .env Anahtarı</span>
            @else
                <span class="mehse-badge mehse-badge-bilgi">Pasif (WHATSAPP_ENABLED=false)</span>
            @endif
            <span style="font-size:12.5px;color:#64748B">
                Graph API: <strong class="mehse-mono" style="color:#334155">{{ $ozet['api_version'] }}</strong> ·
                Zaman Aşımı: <strong class="mehse-mono" style="color:#334155">{{ $ozet['timeout'] }} sn</strong> ·
                Dil: <strong class="mehse-mono" style="color:#334155">{{ $ozet['template_lang'] }}</strong>
            </span>
        </div>
        @if ($testYetkili)
            <x-filament::button
                type="button"
                color="accent"
                size="sm"
                icon="heroicon-o-paper-airplane"
                wire:click="mountAction('whatsappTestGonder')"
            >
                Test Mesajı Gönder
            </x-filament::button>
        @else
            <span style="font-size:12px;color:#64748B">Test mesajı gönderimi yalnızca Sahip / Admin rolüne açıktır.</span>
        @endif
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px">
        @foreach ([
            ['WHATSAPP_ACCESS_TOKEN', $ozet['token_tanimli']],
            ['WHATSAPP_PHONE_NUMBER_ID', $ozet['phone_number_id_tanimli']],
            ['WHATSAPP_BUSINESS_ACCOUNT_ID', $ozet['business_account_id_tanimli']],
            ['WHATSAPP_WEBHOOK_VERIFY_TOKEN', $ozet['webhook_token_tanimli']],
        ] as [$anahtarAdi, $tanimli])
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;border:1px solid #E2E8F0;border-radius:8px;background:#FFFFFF">
                <span class="mehse-mono" style="font-size:11.5px;color:#334155;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="{{ $anahtarAdi }}">{{ $anahtarAdi }}</span>
                <span class="mehse-badge {{ $tanimli ? 'mehse-badge-dusuk' : 'mehse-badge-orta' }}">{{ $tanimli ? 'Tanımlı' : 'Eksik' }}</span>
            </div>
        @endforeach
    </div>

    <div>
        <div style="font-size:12.5px;font-weight:600;color:#1E293B;margin-bottom:6px">Son WhatsApp Gönderim Logları</div>
        @if ($loglar === [])
            <p style="font-size:13px;color:#64748B;margin:0">Henüz kayıtlı WhatsApp gönderim logu bulunmuyor.</p>
        @else
            <div class="mehse-tablo-sarici">
                <table class="mehse-tablo">
                    <thead>
                        <tr>
                            <th class="mehse-th">Tarih</th>
                            <th class="mehse-th">Firma</th>
                            <th class="mehse-th">Tür</th>
                            <th class="mehse-th">Telefon</th>
                            <th class="mehse-th">Şablon</th>
                            <th class="mehse-th">Durum</th>
                            <th class="mehse-th">Meta ID / Not</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($loglar as $satir)
                            @php
                                $rozetSinif = match ($satir['durum']) {
                                    'gonderildi' => 'mehse-badge-dusuk',
                                    'basarisiz' => 'mehse-badge-kritik',
                                    default => 'mehse-badge-orta',
                                };
                                $durumEtiketi = match ($satir['durum']) {
                                    'gonderildi' => 'Gönderildi',
                                    'basarisiz' => 'Başarısız',
                                    default => 'Atlandı',
                                };
                            @endphp
                            <tr>
                                <td class="mehse-td mehse-mono" style="white-space:nowrap;font-size:12.5px">{{ $satir['tarih'] }}</td>
                                <td class="mehse-td">{{ $satir['firma'] }}</td>
                                <td class="mehse-td">{{ $satir['tur'] }}</td>
                                <td class="mehse-td mehse-mono" style="font-size:12.5px">{{ $satir['telefon'] }}</td>
                                <td class="mehse-td mehse-mono" style="font-size:12px">{{ $satir['sablon'] }}</td>
                                <td class="mehse-td"><span class="mehse-badge {{ $rozetSinif }}">{{ $durumEtiketi }}</span></td>
                                <td class="mehse-td" style="font-size:12px;color:#64748B;max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="{{ $satir['meta_id'] ?: ($satir['hata'] ?: '') }}">
                                    {{ $satir['meta_id'] ?: ($satir['hata'] ?: '—') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
