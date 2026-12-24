@php
    /** @var array{kaynak_yil: int, hedef_yil: int, toplam_firma: int, hazir_sayisi: int, eksik_sayisi: int, satirlar: array<int, array<string, mixed>>} $durum */
@endphp

<div style="display:flex;flex-direction:column;gap:.75rem;font-size:.82rem;">
    {{-- Üst KPI Özeti --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:.6rem;">
        <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:.65rem;padding:.6rem .85rem;">
            <div style="font-size:.72rem;color:#64748B;font-weight:600;text-transform:uppercase;letter-spacing:.03em;">Aktif Firma</div>
            <div style="font-size:1.25rem;font-weight:700;color:#0F172A;margin-top:.1rem;">{{ $durum['toplam_firma'] }}</div>
        </div>
        <div style="background:#ECFDF5;border:1px solid #A7F3D0;border-radius:.65rem;padding:.6rem .85rem;">
            <div style="font-size:.72rem;color:#065F46;font-weight:600;text-transform:uppercase;letter-spacing:.03em;">{{ $durum['hedef_yil'] }} Tam Hazır</div>
            <div style="font-size:1.25rem;font-weight:700;color:#059669;margin-top:.1rem;">{{ $durum['hazir_sayisi'] }}</div>
        </div>
        <div style="background:#FFF7ED;border:1px solid #FED7AA;border-radius:.65rem;padding:.6rem .85rem;">
            <div style="font-size:.72rem;color:#9A3412;font-weight:600;text-transform:uppercase;letter-spacing:.03em;">Eksik / Devir Bekleyen</div>
            <div style="font-size:1.25rem;font-weight:700;color:#EA580C;margin-top:.1rem;">{{ $durum['eksik_sayisi'] }}</div>
        </div>
    </div>

    @if ($durum['satirlar'] === [])
        <div style="padding:1rem;border:1px dashed #CBD5E1;border-radius:.65rem;color:#64748B;text-align:center;">
            Portföyünüzde aktif firma bulunamadı.
        </div>
    @else
        <div style="max-height:290px;overflow:auto;border:1px solid #E2E8F0;border-radius:.65rem;background:#FFFFFF;">
            <table style="width:100%;border-collapse:collapse;font-size:.78rem;">
                <thead style="position:sticky;top:0;background:#F1F5F9;color:#334155;z-index:1;">
                    <tr>
                        <th style="text-align:left;padding:.5rem .7rem;border-bottom:1px solid #E2E8F0;">Firma</th>
                        <th style="text-align:center;padding:.5rem .5rem;border-bottom:1px solid #E2E8F0;white-space:nowrap;">Çalışma ({{ $durum['hedef_yil'] }})</th>
                        <th style="text-align:center;padding:.5rem .5rem;border-bottom:1px solid #E2E8F0;white-space:nowrap;">Eğitim ({{ $durum['hedef_yil'] }})</th>
                        <th style="text-align:center;padding:.5rem .5rem;border-bottom:1px solid #E2E8F0;white-space:nowrap;">Tatbikat ({{ $durum['hedef_yil'] }})</th>
                        <th style="text-align:left;padding:.5rem .7rem;border-bottom:1px solid #E2E8F0;">Genel Durum</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($durum['satirlar'] as $s)
                        <tr style="border-bottom:1px solid #F1F5F9;">
                            <td style="padding:.48rem .7rem;font-weight:600;color:#0F172A;">{{ $s['unvan'] }}</td>
                            <td style="padding:.48rem .5rem;text-align:center;white-space:nowrap;">
                                @if ($s['calisma_hazir'])
                                    <span style="display:inline-block;padding:.14rem .45rem;border-radius:999px;background:#059669;color:#FFFFFF;font-size:.7rem;font-weight:600;white-space:nowrap;">Hazır</span>
                                @else
                                    <span style="display:inline-block;padding:.14rem .45rem;border-radius:999px;background:#FFF7ED;color:#C2410C;border:1px solid #FDBA74;font-size:.7rem;font-weight:600;white-space:nowrap;">
                                        {{ $s['kaynak_calisma_var'] ? $durum['kaynak_yil'].'\'dan Devir' : 'Eksik' }}
                                    </span>
                                @endif
                            </td>
                            <td style="padding:.48rem .5rem;text-align:center;white-space:nowrap;">
                                @if ($s['egitim_hazir'])
                                    <span style="display:inline-block;padding:.14rem .45rem;border-radius:999px;background:#059669;color:#FFFFFF;font-size:.7rem;font-weight:600;white-space:nowrap;">Hazır</span>
                                @else
                                    <span style="display:inline-block;padding:.14rem .45rem;border-radius:999px;background:#FFF7ED;color:#C2410C;border:1px solid #FDBA74;font-size:.7rem;font-weight:600;white-space:nowrap;">
                                        {{ $s['kaynak_egitim_var'] ? $durum['kaynak_yil'].'\'dan Devir' : 'Eksik' }}
                                    </span>
                                @endif
                            </td>
                            <td style="padding:.48rem .5rem;text-align:center;white-space:nowrap;">
                                @if ($s['tatbikat_hazir'])
                                    <span style="display:inline-block;padding:.14rem .45rem;border-radius:999px;background:#059669;color:#FFFFFF;font-size:.7rem;font-weight:600;white-space:nowrap;">Hazır</span>
                                @else
                                    <span style="display:inline-block;padding:.14rem .45rem;border-radius:999px;background:#FFF7ED;color:#C2410C;border:1px solid #FDBA74;font-size:.7rem;font-weight:600;white-space:nowrap;">
                                        {{ $s['kaynak_tatbikat_var'] ? $durum['kaynak_yil'].'\'dan Devir' : 'Eksik' }}
                                    </span>
                                @endif
                            </td>
                            <td style="padding:.48rem .7rem;">
                                @if ($s['tam_hazir'])
                                    <span style="color:#059669;font-weight:600;">✓ Hazır (Korunur)</span>
                                @else
                                    <span style="color:#C2410C;font-weight:500;">{{ $s['durum_etiketi'] }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div style="font-size:.74rem;color:#475569;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:.5rem;padding:.5rem .7rem;">
        <strong>İdempotent Güvence:</strong> {{ $durum['hedef_yil'] }} yılı için zaten oluşturulmuş planlar ve tatbikat kayıtları <strong>asla ezilmez</strong>; yalnızca eksik bölümler {{ $durum['kaynak_yil'] }} yılından (veya standart şablondan) kilitleri (<code>elle_aylar</code>, <code>g_kaldirildi</code>) temizlenerek devredilir.
    </div>
</div>
