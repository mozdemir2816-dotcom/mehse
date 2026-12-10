<?php

namespace Tests\Feature;

use App\Filament\Pages\RiskSihirbazi;
use App\Filament\Resources\RiskDegerlendirmesis\RelationManagers\MaddelerRelationManager;
use App\Models\Firma;
use App\Models\RiskDegerlendirmesi;
use App\Models\RiskMaddesi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Support\RiskDegerlendirmesiUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RiskSihirbaziSuperYukseltmeTest extends TestCase
{
    use RefreshDatabase;

    private function hazirlaKullaniciVeFirma(): array
    {
        $user = User::factory()->create();
        $firma = Firma::create([
            'user_id' => $user->id,
            'unvan' => 'Test Metal Makina San. Tic. A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 35,
            'isveren_ad' => 'Ahmet Yılmaz',
            'aktif' => true,
        ]);

        return [$user, $firma];
    }

    public function test_sha256_belge_hash_ve_pdf_dof_cizelgesi_uretir(): void
    {
        [$user, $firma] = $this->hazirlaKullaniciVeFirma();

        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'yontem' => 'fine_kinney',
            'rapor_tarihi' => now()->toDateString(),
            'durum' => 'yayinlandi',
        ]);

        $rd->maddeler()->create([
            'sira' => 1,
            'bolum' => 'Pres Atölyesi',
            'faaliyet' => 'Sac kesim',
            'tehlike' => 'Pres kalıp koruyucusu bulunmaması',
            'risk' => 'Uzuv kopması ve ağır yaralanma',
            'olasilik' => 6,
            'frekans' => 6,
            'siddet' => 15,
            'oneri' => '[Mühendislik] Çift el kumanda ve ışık perdesi koruyucusu takılmalıdır.',
            'sorumlu' => 'Bakım Şefi',
            'termin' => 'Derhal',
            'durum' => 'acik',
        ]);

        $rd->maddeler()->create([
            'sira' => 2,
            'bolum' => 'Boyahane',
            'faaliyet' => 'Solvent temizliği',
            'tehlike' => 'Yüksek uçuculuklu solvent kullanımı',
            'risk' => 'Solunum yolu tahrişi ve parlama',
            'olasilik' => 3,
            'frekans' => 6,
            'siddet' => 7,
            'oneri' => '[İkame] Su bazlı daha az tehlikeli temizleyici ile değiştirilmelidir.',
            'durum' => 'acik',
        ]);

        $hash1 = $rd->fresh()->belgeHash();
        $this->assertSame(64, strlen($hash1));
        $this->assertSame($hash1, $rd->fresh()->belgeHash());

        $ozet = $rd->fresh()->riskOzeti();
        $this->assertSame(2, $ozet['toplam']);
        $this->assertGreaterThanOrEqual(1, $ozet['yuksek_kritik']);
        $this->assertGreaterThan(0, $ozet['risk_azaltma_yuzde']);
        $this->assertSame(1, $ozet['hiyerarsi']['muhendislik']);
        $this->assertSame(1, $ozet['hiyerarsi']['ikame']);
        $this->assertNotEmpty($ozet['dof_listesi']);

        $veri = RiskDegerlendirmesiUretici::veri($rd->fresh(), false);
        $this->assertSame($hash1, $veri['belgeHash']);

        $dikeyHtml = view('pdf.risk-degerlendirmesi', $veri + ['bolum' => 'dikey'])->render();
        $this->assertStringContainsString('Belge doğrulama (SHA-256)', $dikeyHtml);
        $this->assertStringContainsString(strtoupper(substr($hash1, 0, 32)), $dikeyHtml);

        $yatayHtml = view('pdf.risk-degerlendirmesi', $veri + ['bolum' => 'yatay'])->render();
        $this->assertStringContainsString('ISO 45001 Kontrol Hiyerarşisi Dağılımı', $yatayHtml);
        $this->assertStringContainsString('DÖF VE DÜZELTİCİ FAALİYET TAKİP ÇİZELGESİ', $yatayHtml);
        $this->assertStringContainsString('Pres kalıp koruyucusu bulunmaması', $yatayHtml);
    }

    public function test_kontrol_hiyerarsisi_bes_kademeyi_dogru_siniflar(): void
    {
        $this->assertSame('eliminasyon', RiskDegerlendirmesi::kontrolHiyerarsisiTahmin('[Eliminasyon] Tehlikeli işlem tamamen kaldırılmalıdır.'));
        $this->assertSame('ikame', RiskDegerlendirmesi::kontrolHiyerarsisiTahmin('Solvent yerine su bazlı alternatif madde kullanılmalıdır.'));
        $this->assertSame('muhendislik', RiskDegerlendirmesi::kontrolHiyerarsisiTahmin('Makineye acil stop ve koruyucu bariyer takılmalıdır.'));
        $this->assertSame('kkd', RiskDegerlendirmesi::kontrolHiyerarsisiTahmin('Çalışanlara baret ve çelik burunlu iş ayakkabısı verilmelidir.'));
        $this->assertSame('idari', RiskDegerlendirmesi::kontrolHiyerarsisiTahmin('Çalışma talimatı asılmalı ve periyodik eğitim verilmelidir.'));
    }

    public function test_risk_maddesinden_kapali_devre_dof_olusturulur_ve_kapaninca_senkronlanir(): void
    {
        [$user, $firma] = $this->hazirlaKullaniciVeFirma();
        $this->actingAs($user);

        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'yontem' => 'matris_5x5',
            'rapor_tarihi' => now()->toDateString(),
            'durum' => 'taslak',
        ]);

        $madde = $rd->maddeler()->create([
            'sira' => 1,
            'bolum' => 'Kaynak Hattı',
            'faaliyet' => 'Gazaltı kaynak',
            'tehlike' => 'Lokal egzoz havalandırması yok',
            'risk' => 'Kaynak dumanı maruziyeti',
            'olasilik' => 4,
            'siddet' => 5,
            'oneri' => 'Lokal havalandırma sistemi kurulmalıdır.',
            'durum' => 'acik',
        ]);

        $bulgu = MaddelerRelationManager::riskMaddesindenDofKaydet($madde);

        $this->assertSame('risk_maddesi', $bulgu->kaynak);
        $this->assertSame('risk_maddeleri', $bulgu->kaynak_tablo);
        $this->assertSame($madde->id, (int) $bulgu->kaynak_kayit_id);
        $this->assertSame('yuksek', $bulgu->oncelik);
        $this->assertSame('muhendislik', $bulgu->kontrol_hiyerarsisi);

        // DÖF kapatıldığında bağlı risk maddesi de otomatik kapanır
        $bulgu->update(['durum' => 'kapandi', 'kapanis_tarihi' => now()->toDateString(), 'kapanis_kaniti_dosya' => 'saha-bulgulari/kanit.jpg']);

        $madde->refresh();
        $this->assertSame('kapali', $madde->durum);
        $this->assertStringContainsString((string) $bulgu->bulgu_no, (string) $madde->aciklama);
    }

    public function test_risk_sihirbazi_hazirlik_filtre_toplu_doldurma_ve_canli_onizleme(): void
    {
        [$user, $firma] = $this->hazirlaKullaniciVeFirma();
        $this->actingAs($user);

        // Mevcut RD + 1 saha bulgusu oluşturalım
        $mevcutRd = RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'yontem' => 'fine_kinney',
            'rapor_tarihi' => now()->subMonths(2)->toDateString(),
            'durum' => 'yayinlandi',
        ]);
        $mevcutRd->maddeler()->create([
            'sira' => 1,
            'bolum' => 'Depo',
            'tehlike' => 'Raf sabitleme eksikliği',
            'olasilik' => 3,
            'frekans' => 6,
            'siddet' => 15,
            'oneri' => 'Raflar zemine sabitlenmelidir.',
        ]);

        SahaBulgusu::create([
            'firma_id' => $firma->id,
            'bolum' => 'Yükleme Rampası',
            'uygunsuzluk' => 'Rampa korkuluğu hasarlı',
            'durum' => 'acik',
        ]);

        $test = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5');

        $hazirlik = $test->get('firmaHazirlikOzeti');
        $this->assertNotNull($hazirlik);
        $this->assertSame(6, $hazirlik['toplam_rol']);
        $this->assertSame(1, $hazirlik['mevcut_rd_madde']);
        $this->assertSame(1, $hazirlik['acik_bulgu']);

        // Saha bulgusunun bolum alanı doğru gelmeli
        $sahaAdaylar = $test->get('sahaRiskAdaylari');
        $this->assertSame('Yükleme Rampası', $sahaAdaylar->first()['bolum']);

        // Adım 5 filtreleri, boş mevcut önlem doldurma ve kontrol hiyerarşisi etiketi
        $test->set('secilenler', [
            [
                'anahtar' => 'm1',
                'bolum' => 'Pres',
                'faaliyet' => 'Kesim',
                'tehlike' => 'Açık kayış kasnak',
                'risk' => 'Sıkışma',
                'mevcut_onlem' => '',
                'oneri' => 'Koruyucu kapak takılmalı',
                'olasilik' => 4,
                'frekans' => null,
                'siddet' => 5,
            ],
            [
                'anahtar' => 'm2',
                'bolum' => 'Ofis',
                'faaliyet' => 'Bilgisayar',
                'tehlike' => 'Ergonomik olmayan sandalye',
                'risk' => 'Bel ağrısı',
                'mevcut_onlem' => 'Standart sandalye mevcut',
                'oneri' => 'Ergonomik ayar yapılmalı',
                'olasilik' => 1,
                'frekans' => null,
                'siddet' => 2,
            ],
        ])
            ->set('adim', 5)
            ->assertSee('Hedef Risk Azaltma')
            ->call('eksikMevcutOnlemleriDoldur')
            ->call('hiyerarsiEtiketiUygula', 0, 'muhendislik');

        $secilenler = $test->get('secilenler');
        $this->assertNotEmpty($secilenler[0]['mevcut_onlem']);
        $this->assertStringStartsWith('[Mühendislik]', $secilenler[0]['oneri']);

        $test->set('riskFiltre', 'yuksek');
        $filtreli = $test->instance()->filtreliSecilenler();
        $this->assertCount(1, $filtreli);
        $this->assertArrayHasKey(0, $filtreli);

        // Adım 6 Canlı Belge Önizleme
        $test->set('riskFiltre', 'hepsi')
            ->set('adim', 6)
            ->assertSee('Canlı Belge Önizleme');

        // Tek tıkla mevcut RD'den yeni revizyon açma (maddeleri kopyalayarak)
        $test->call('mevcutRdYeniRevizyonAc');
        $this->assertSame(2, RiskDegerlendirmesi::where('firma_id', $firma->id)->count());
        $yeniRd = RiskDegerlendirmesi::where('firma_id', $firma->id)->latest('id')->first();
        $this->assertSame(1, $yeniRd->maddeler()->count());
        $this->assertSame('1', (string) $yeniRd->revizyon_no);
    }
}
