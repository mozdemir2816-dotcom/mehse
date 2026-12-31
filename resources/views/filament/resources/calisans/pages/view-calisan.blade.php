@php
    /** @var \App\Models\Calisan $calisan */
    $calisan = $this->getRecord();
    $ozet = $this->ozet;
    $yetkinlikler = $this->yetkinlikOzeti;
    $sonToolboxlar = $this->sonToolboxKatilimlari;
    $uygunluk = $ozet['uygunluk'];
    $egitim = $uygunluk['egitim'];
    $muayene = $uygunluk['muayene'];
    $hekim = (bool) auth()->user()?->hekimMi();

    $sinifEtiketi = match ($uygunluk['tehlike_sinifi']) {
        'cok_tehlikeli' => 'Çok Tehlikeli',
        'tehlikeli' => 'Tehlikeli',
        default => 'Az Tehlikeli',
    };

    $durumSinif = fn (string $durum): string => match ($durum) {
        'gecerli' => 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:ring-emerald-800',
        'yaklasan' => 'bg-amber-50 text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:ring-amber-800',
        default => 'bg-rose-50 text-rose-800 ring-1 ring-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:ring-rose-800',
    };

    $kalanGunMetni = function (?int $kalan): string {
        if ($kalan === null) {
            return 'Kayıt yok';
        }
        if ($kalan < 0) {
            return abs($kalan).' gün geçti';
        }
        if ($kalan === 0) {
            return 'Bugün son gün';
        }

        return $kalan.' gün kaldı';
    };
@endphp

<x-filament-panels::page>
    <div x-data="{ sekme: 'tumu' }" class="space-y-5">
        {{-- 1. Üst Çalışan Kimlik & İş İzni (PTW) Uygunluk Şeridi --}}
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ $calisan->ad_soyad }}</h2>
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $calisan->aktif ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">
                            {{ $calisan->aktif ? 'Aktif Personel' : 'Pasif Personel' }}
                        </span>
                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                            {{ $sinifEtiketi }}
                        </span>
                        @if ($calisan->ozel_durum)
                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950/50 dark:text-amber-300">
                                Özel Durum: {{ $calisan->ozel_durum }}
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-gray-600 dark:text-gray-400">
                        <span><strong>Firma:</strong> {{ $calisan->firma?->unvan ?? '—' }}</span>
                        <span><strong>T.C.:</strong> {{ $calisan->maskeliTc() ?? '—' }}</span>
                        <span><strong>Görev / Bölüm:</strong> {{ $calisan->gorev ?: '—' }}{{ $calisan->departman ? ' · '.$calisan->departman : '' }}</span>
                        <span><strong>İşe Giriş:</strong> {{ $calisan->ise_giris?->format('d.m.Y') ?? '—' }}</span>
                        @if ($calisan->telefon)
                            <span><strong>Telefon:</strong> {{ $calisan->telefon }}</span>
                        @endif
                    </div>
                </div>

                <div class="shrink-0">
                    @if ($uygunluk['uygun'])
                        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
                            ✅ İş İznine (PTW) Uygun
                        </div>
                    @else
                        <div class="rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs text-rose-800 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200">
                            <div class="font-semibold">⛔ İş İzni Bloklu — Eksik / Süresi Dolmuş Belge</div>
                            <ul class="mt-1 list-disc space-y-0.5 pl-4 text-[11px]">
                                @foreach ($uygunluk['engeller'] as $engel)
                                    <li>{{ $engel }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- 2. 4 Özet KPI Kartı (Eğitim, Muayene, KKD, Uyarı/Ceza) --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {{-- Temel İSG Eğitimi --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Temel İSG Eğitimi</span>
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $durumSinif($egitim['durum']) }}">
                        {{ $egitim['etiket'] }}
                    </span>
                </div>
                <div class="mt-3 space-y-1 text-xs text-gray-700 dark:text-gray-300">
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Son Tarih:</span>
                        <span class="font-medium">{{ $egitim['son_tarih']?->format('d.m.Y') ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Geçerlilik Bitiş:</span>
                        <span class="font-medium">{{ $egitim['bitis_tarihi']?->format('d.m.Y') ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Kalan / Periyot:</span>
                        <span class="font-semibold">{{ $kalanGunMetni($egitim['kalan_gun']) }} ({{ $egitim['periyot_yil'] }} yıl)</span>
                    </div>
                </div>
            </div>

            {{-- Periyodik Sağlık Muayenesi --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Sağlık Muayenesi</span>
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $durumSinif($muayene['durum']) }}">
                        {{ $muayene['etiket'] }}
                    </span>
                </div>
                <div class="mt-3 space-y-1 text-xs text-gray-700 dark:text-gray-300">
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Son Muayene:</span>
                        <span class="font-medium">{{ $muayene['son_tarih']?->format('d.m.Y') ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Geçerlilik Bitiş:</span>
                        <span class="font-medium">{{ $muayene['bitis_tarihi']?->format('d.m.Y') ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Kalan / Periyot:</span>
                        <span class="font-semibold">{{ $kalanGunMetni($muayene['kalan_gun']) }} ({{ $muayene['periyot_yil'] }} yıl)</span>
                    </div>
                </div>
            </div>

            {{-- KKD Zimmetleri --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">KKD Zimmetleri</span>
                    @if ($ozet['gecmis_kkd_sayisi'] > 0)
                        <span class="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-800 ring-1 ring-rose-200 dark:bg-rose-950/50 dark:text-rose-300">
                            {{ $ozet['gecmis_kkd_sayisi'] }} Süresi Geçmiş
                        </span>
                    @elseif ($ozet['yaklasan_kkd_sayisi'] > 0)
                        <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/50 dark:text-amber-300">
                            {{ $ozet['yaklasan_kkd_sayisi'] }} Yaklaşıyor
                        </span>
                    @elseif ($ozet['aktif_kkd_sayisi'] > 0)
                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300">
                            Güncel
                        </span>
                    @else
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                            Zimmet Yok
                        </span>
                    @endif
                </div>
                <div class="mt-3 space-y-1 text-xs text-gray-700 dark:text-gray-300">
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Aktif Zimmet:</span>
                        <span class="font-semibold">{{ $ozet['aktif_kkd_sayisi'] }} kalem</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Yenilemesi Geçmiş:</span>
                        <span class="font-semibold {{ $ozet['gecmis_kkd_sayisi'] > 0 ? 'text-rose-600 dark:text-rose-400' : '' }}">{{ $ozet['gecmis_kkd_sayisi'] }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">≤30 Gün Kalan:</span>
                        <span class="font-semibold {{ $ozet['yaklasan_kkd_sayisi'] > 0 ? 'text-amber-600 dark:text-amber-400' : '' }}">{{ $ozet['yaklasan_kkd_sayisi'] }}</span>
                    </div>
                </div>
            </div>

            {{-- Uyarı / Ceza Kayıtları --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Uyarı / Ceza Kaydı</span>
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $ozet['cezalar']->isEmpty() ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-rose-50 text-rose-800 ring-1 ring-rose-200 dark:bg-rose-950/50 dark:text-rose-300' }}">
                        {{ $ozet['cezalar']->count() }} Tutanak
                    </span>
                </div>
                <div class="mt-3 space-y-1 text-xs text-gray-700 dark:text-gray-300">
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Son Tutanak:</span>
                        <span class="font-medium">{{ $ozet['cezalar']->first()?->olay_tarihi?->format('d.m.Y') ?? $ozet['cezalar']->first()?->tutanak_tarihi?->format('d.m.Y') ?? 'Yok' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Mesleki Belge:</span>
                        <span class="font-medium">{{ count($ozet['mesleki_belgeler']) }} kayıt</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500 dark:text-gray-400">Acil Ekip / Kurul:</span>
                        <span class="font-medium">{{ $calisan->acilEkipUyelikleri->count() }} / {{ $calisan->kurulUyelikleri->where('aktif', true)->count() }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- 3. Sekme Seçici --}}
        <div class="flex flex-wrap gap-2 border-b border-gray-200 pb-2 dark:border-gray-700">
            @foreach ([
                'tumu' => 'Tümü (360°)',
                'yetkinlik' => 'Yetkinlik Matrisi ('.count($yetkinlikler).')',
                'egitim' => 'Temel İSG Eğitimi ('.$ozet['egitimler']->count().')',
                'muayene' => 'Sağlık Muayenesi ('.$ozet['muayeneler']->count().')',
                'kkd' => 'KKD Zimmetleri ('.$ozet['kkdler']->count().')',
                'ceza' => 'Uyarı / Ceza ('.$ozet['cezalar']->count().')',
            ] as $anahtar => $etiket)
                <button
                    type="button"
                    @click="sekme = '{{ $anahtar }}'"
                    :class="sekme === '{{ $anahtar }}'
                        ? 'bg-primary-600 text-white shadow-sm'
                        : 'bg-white text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50 dark:bg-gray-900 dark:text-gray-300 dark:ring-gray-700 dark:hover:bg-gray-800'"
                    class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                >
                    {{ $etiket }}
                </button>
            @endforeach
        </div>

        {{-- 3b. Bölüm Yetkinlik Matrisi (Çalışan Özel Yetkinlikleri & Sertifikalar) --}}
        <div x-show="sekme === 'tumu' || sekme === 'yetkinlik'" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">🧩 Yetkinlik &amp; Eğitim Matrisi Kayıtları</h3>
                @unless ($hekim)
                    <a href="{{ $this->yetkinlikMatrisiUrl() }}" class="inline-flex items-center rounded-lg bg-primary-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-primary-500">
                        Matriste Yönet →
                    </a>
                @endunless
            </div>

            @if (empty($yetkinlikler))
                <p class="text-xs text-gray-500 dark:text-gray-400">Bu çalışan için matriste tanımlı zorunlu yetkinlik bulunmuyor.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                        <thead class="bg-gray-50 text-left text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Yetkinlik / Eğitim</th>
                                <th class="px-3 py-2 font-semibold">Durum</th>
                                <th class="px-3 py-2 font-semibold">Bitiş Tarihi</th>
                                <th class="px-3 py-2 font-semibold">Belge No / Kaynak</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($yetkinlikler as $yk)
                                <tr>
                                    <td class="px-3 py-2 font-medium text-gray-900 dark:text-white">
                                        {{ $yk['ad'] }}
                                        @if ($yk['zorunlu'])
                                            <span class="ml-1 text-[10px] font-semibold text-indigo-600 dark:text-indigo-400">(Zorunlu)</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $durumSinif($yk['durum']) }}">
                                            {{ $yk['etiket'] }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $yk['bitis_tarihi']?->format('d.m.Y') ?? '—' }}</td>
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-400">
                                        {{ $yk['belge_no'] ?: ($yk['kaynak'] ?: '—') }}
                                        @if (! empty($yk['dosya_yolu']))
                                            <a href="{{ url('/storage/'.$yk['dosya_yolu']) }}" target="_blank" class="ml-1.5 font-semibold text-primary-600 underline">📎 Belge</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- 4. Bölüm A: Temel İSG Eğitimi ve Eğitim Kayıtları --}}
        <div x-show="sekme === 'tumu' || sekme === 'egitim'" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="mb-3 flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">🎓 Temel İSG Eğitimi & Eğitim Kayıtları</h3>
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $durumSinif($egitim['durum']) }}">
                    {{ $egitim['etiket'] }} · {{ $kalanGunMetni($egitim['kalan_gun']) }}
                </span>
            </div>

            @if ($ozet['egitimler']->isEmpty())
                <p class="text-xs text-rose-600 dark:text-rose-400">Bu çalışan için kayıtlı İSG eğitimi bulunmuyor. İş izni onayı eğitim kaydı girilene kadar bloklanır.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                        <thead class="bg-gray-50 text-left text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Eğitim Türü</th>
                                <th class="px-3 py-2 font-semibold">Eğitim Tarihi</th>
                                <th class="px-3 py-2 font-semibold">Geçerlilik Bitiş</th>
                                <th class="px-3 py-2 font-semibold">Süre / Not</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($ozet['egitimler'] as $ek)
                                @php
                                    $gec = $ek->gecerlilikTarihi() ?? $ek->tarih?->copy()->addYears($egitim['periyot_yil']);
                                @endphp
                                <tr>
                                    <td class="px-3 py-2 font-medium text-gray-900 dark:text-white">{{ $ek->turEtiketi() }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $ek->tarih?->format('d.m.Y') ?? '—' }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $gec?->format('d.m.Y') ?? '—' }}</td>
                                    <td class="px-3 py-2 text-gray-500 dark:text-gray-400">{{ $ek->not ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($sonToolboxlar->isNotEmpty())
                <div class="mt-4 border-t border-gray-100 pt-3 dark:border-gray-800">
                    <div class="mb-2 text-xs font-semibold text-gray-700 dark:text-gray-300">🗣️ Katıldığı Son Toolbox Konuşmaları ({{ $sonToolboxlar->count() }})</div>
                    <ul class="space-y-1 text-xs text-gray-700 dark:text-gray-300">
                        @foreach ($sonToolboxlar as $tk)
                            <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-gray-50 px-3 py-1.5 dark:bg-gray-800/60">
                                <span class="font-medium">{{ $tk->oturum->baslik }}</span>
                                <span class="text-[11px] text-gray-500 dark:text-gray-400">
                                    {{ $tk->oturum->tarih?->format('d.m.Y') ?? '—' }}{{ $tk->oturum->calisma_alani ? ' · '.$tk->oturum->calisma_alani : '' }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        {{-- 5. Bölüm B: Periyodik Sağlık Muayenesi (KVKK-Güvenli) --}}
        <div x-show="sekme === 'tumu' || sekme === 'muayene'" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="mb-3 flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">🩺 Periyodik Sağlık Muayenesi (EK-2)</h3>
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $durumSinif($muayene['durum']) }}">
                    {{ $muayene['etiket'] }} · {{ $kalanGunMetni($muayene['kalan_gun']) }}
                </span>
            </div>

            @if (! $hekim)
                <p class="mb-3 rounded-lg bg-slate-50 px-3 py-1.5 text-[11px] text-slate-600 dark:bg-slate-800/70 dark:text-slate-300">
                    KVKK koruması gereği yalnızca muayene tarihleri ve geçerlilik durumu gösterilir; klinik bulgular yalnız İşyeri Hekimi ekranında erişilebilir.
                </p>
            @endif

            @if ($ozet['muayeneler']->isEmpty())
                <p class="text-xs text-rose-600 dark:text-rose-400">Bu çalışan için kayıtlı EK-2 sağlık muayenesi bulunmuyor. İş izni onayı muayene kaydı girilene kadar bloklanır.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                        <thead class="bg-gray-50 text-left text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Muayene Türü</th>
                                <th class="px-3 py-2 font-semibold">Muayene Tarihi</th>
                                <th class="px-3 py-2 font-semibold">Geçerlilik Bitiş ({{ $muayene['periyot_yil'] }} yıl)</th>
                                <th class="px-3 py-2 font-semibold">Önerilen Kontrol</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($ozet['muayeneler'] as $mf)
                                <tr>
                                    <td class="px-3 py-2 font-medium text-gray-900 dark:text-white">{{ $mf->muayene_turu ?: 'Periyodik Muayene' }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $mf->muayene_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $mf->muayene_tarihi?->copy()->addYears($muayene['periyot_yil'])->format('d.m.Y') ?? '—' }}</td>
                                    <td class="px-3 py-2 text-gray-500 dark:text-gray-400">{{ $mf->onerilen_kontrol_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- 6. Bölüm C: KKD Zimmetleri --}}
        <div x-show="sekme === 'tumu' || sekme === 'kkd'" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="mb-3 flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">🦺 KKD Zimmetleri & Yenileme Takibi</h3>
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    {{ $ozet['aktif_kkd_sayisi'] }} aktif · {{ $ozet['gecmis_kkd_sayisi'] }} süresi geçmiş
                </span>
            </div>

            @if ($ozet['kkdler']->isEmpty())
                <p class="text-xs text-gray-500 dark:text-gray-400">Bu çalışana ait KKD zimmet kaydı bulunmuyor.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                        <thead class="bg-gray-50 text-left text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Ekipman / Tür</th>
                                <th class="px-3 py-2 font-semibold">Marka / Model</th>
                                <th class="px-3 py-2 font-semibold">Teslim Tarihi</th>
                                <th class="px-3 py-2 font-semibold">Yenileme / SKT</th>
                                <th class="px-3 py-2 font-semibold">Durum</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($ozet['kkdler'] as $z)
                                @php
                                    $takip = $z->takipDurumu();
                                    $kalan = $z->kalanGun();
                                    $vade = $z->vade();
                                    $rozetSinif = match ($takip) {
                                        'gecikmis' => 'bg-rose-50 text-rose-800 ring-1 ring-rose-200 dark:bg-rose-950/50 dark:text-rose-300',
                                        'yaklasan' => 'bg-amber-50 text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/50 dark:text-amber-300',
                                        'aktif' => 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300',
                                        default => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
                                    };
                                @endphp
                                <tr>
                                    <td class="px-3 py-2 font-medium text-gray-900 dark:text-white">{{ $z->tur ?: $z->kategoriEtiketi() }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $z->markaModel() ?: '—' }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $z->teslim_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-300">
                                        {{ $vade?->format('d.m.Y') ?? '—' }}
                                        @if ($kalan !== null && $z->aktifMi())
                                            <span class="ml-1 text-[11px] {{ $kalan < 0 ? 'font-semibold text-rose-600 dark:text-rose-400' : 'text-gray-500' }}">
                                                ({{ $kalan < 0 ? abs($kalan).'g geçti' : $kalan.'g kaldı' }})
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $rozetSinif }}">
                                            {{ $z->takipEtiketi() }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- 7. Bölüm D: Uyarı / Ceza ve Tebliğ Tutanakları + Mesleki Belgeler --}}
        <div x-show="sekme === 'tumu' || sekme === 'ceza'" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="mb-3 flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">⚠️ İSG Uyarı / Ceza ve Tebliğ Kayıtları</h3>
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $ozet['cezalar']->count() }} kayıt</span>
            </div>

            @if ($ozet['cezalar']->isEmpty())
                <p class="text-xs text-emerald-700 dark:text-emerald-400">Bu çalışan için kayıtlı İSG uyarı veya ceza tutanağı bulunmuyor.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                        <thead class="bg-gray-50 text-left text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Tutanak No</th>
                                <th class="px-3 py-2 font-semibold">Olay / Tutanak Tarihi</th>
                                <th class="px-3 py-2 font-semibold">Yaptırım / Uyarı</th>
                                <th class="px-3 py-2 font-semibold">Tebliğ / İmza</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($ozet['cezalar'] as $ct)
                                <tr>
                                    <td class="px-3 py-2 font-semibold text-gray-900 dark:text-white">{{ $ct->tutanak_no }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ ($ct->olay_tarihi ?? $ct->tutanak_tarihi)?->format('d.m.Y') ?? '—' }}</td>
                                    <td class="px-3 py-2 text-rose-700 dark:text-rose-300">{{ $ct->yaptirimEtiketi() }}</td>
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-400">
                                        {{ $ct->teblig_tarihi?->format('d.m.Y') ?? '—' }}
                                        @if ($ct->imza_durumu)
                                            · {{ $ct->imza_durumu }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if (! empty($ozet['mesleki_belgeler']) || ! empty($calisan->rol_etiketleri))
                <div class="mt-4 border-t border-gray-100 pt-3 dark:border-gray-800">
                    <div class="mb-2 text-xs font-semibold text-gray-700 dark:text-gray-300">Mesleki Belgeler & İSG Görev Rolleri</div>
                    <div class="flex flex-wrap gap-2">
                        @foreach (($calisan->rol_etiketleri ?? []) as $rol)
                            <span class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-[11px] font-medium text-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-300">
                                {{ \App\Models\Calisan::ROL_ETIKETLERI[$rol] ?? $rol }}
                            </span>
                        @endforeach
                        @foreach ($ozet['mesleki_belgeler'] as $belge)
                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $durumSinif($belge['durum']) }}">
                                {{ $belge['ad'] }}: {{ $belge['tarih'] }} ({{ $kalanGunMetni($belge['kalan_gun']) }})
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
