<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriDofler;
use App\Filament\Isyeri\Pages\IsyeriZorunluPlanlar;
use App\Models\AcilDurumPlani;
use App\Models\AcilEkip;
use App\Models\DofRaporu;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\MuayeneFormu;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\RiskDegerlendirmesi;
use App\Models\Teblig;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * İSG Uzmanı / Admin vs İşveren Kesin Rol & Ekran Ayrımı Testleri:
 *  1) Doğrudan URL Testi (İşveren /admin/* veya uzman rotasına girerse 403 Forbidden)
 *  2) Buton Temizliği (Salt okunur İşveren ekranlarında Düzenle / Sil / Yeni Ekle / Kapat yok + KVKK tıbbi gizlilik)
 *  3) Boş Grup Kontrolü (İşveren yan menüsünde boş grup veya uzman/sistem grupları render edilmez)
 */
class RolEkranAyrimiTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    private Firma $digerFirma;

    private IsyeriHesabi $isyeriHesap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->uzman = User::factory()->create([
            'rol' => 'sahip',
            'name' => 'Mehmet Özdemir',
        ]);

        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Marmara Çelik A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'aktif' => true,
        ]);

        $this->digerFirma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Başka Firma Ltd.',
            'aktif' => true,
        ]);

        $this->isyeriHesap = IsyeriHesabi::firmaIcin($this->firma);
    }

    /** Kontrol 1: Doğrudan URL Testi — İşveren uzman/admin URL'lerini elle yazarsa 403 Forbidden alır */
    public function test_dogrudan_url_testi_isveren_uzman_linklerine_girerse_403_alir(): void
    {
        $teblig = Teblig::create([
            'company_id' => $this->firma->id,
            'sender_user_id' => $this->uzman->id,
            'receiver_user_id' => $this->isyeriHesap->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Taslak Tebliğ',
            'content' => 'İçerik metni',
            'status' => 'DRAFT',
        ]);
        $nokta = QrBildirimNoktasi::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'Depo',
            'aktif' => true,
        ]);
        $rk = RamakKalaBildirimi::create([
            'company_id' => $this->firma->id,
            'qr_noktasi_id' => $nokta->id,
            'bolum' => 'Depo',
            'bildirim_turu' => 'ramak_kala',
            'aciliyet' => 'yuksek',
            'aciklama' => 'Forklift geçişinde ayna eksikliği.',
            'status' => RamakKalaBildirimi::STATUS_NEW,
        ]);

        $this->actingAs($this->isyeriHesap, 'isyeri');

        // Admin paneli uzman sayfaları doğrudan URL → 403 Forbidden
        foreach ([
            '/admin',
            '/admin/dof',
            '/admin/isveren-tebligleri',
            '/admin/risk-degerlendirme',
            '/admin/qr-bildirim-noktalari',
            '/admin/kullanici-yonetimi',
            '/admin/ayarlar',
            '/admin/firmalar',
            '/admin/firmalar/'.$this->digerFirma->id.'/edit',
            '/admin/acil-durum-plani',
        ] as $url) {
            $this->get($url)->assertForbidden();
        }

        // Uzman API / indirme rotaları → 403 Forbidden
        $this->postJson(route('mehse.teblig.gonder', $teblig))->assertForbidden();
        $this->get(route('mehse.qr-bildirim.svg', $nokta))->assertForbidden();
        $this->get(route('mehse.qr-bildirim.png', $nokta))->assertForbidden();
        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $rk), [
            'termin' => now()->addDays(5)->toDateString(),
            'oncelik' => 'yuksek',
            'sorumlu' => 'Yetkili',
        ])->assertForbidden();
        $this->getJson(route('mehse.notlar.liste'))->assertForbidden();
        $this->postJson(route('mehse.konum.bildir'), ['aktif' => true])->assertForbidden();
    }

    /** Ters yön doğrulaması: Uzman/Admin oturumuyla /isyeri paneline doğrudan erişim → 403 Forbidden */
    public function test_uzman_oturumuyla_isyeri_paneline_dogrudan_erisim_403_doner(): void
    {
        $teblig = Teblig::create([
            'company_id' => $this->firma->id,
            'sender_user_id' => $this->uzman->id,
            'receiver_user_id' => $this->isyeriHesap->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Gönderilmiş Tebliğ',
            'content' => 'İçerik',
            'status' => 'SENT',
            'sent_at' => now(),
            'content_hash' => str_repeat('a', 64),
        ]);

        $this->actingAs($this->uzman, 'web');

        $this->get('/isyeri')->assertForbidden();
        $this->get('/isyeri/dofler')->assertForbidden();
        $this->get('/isyeri/zorunlu-planlar')->assertForbidden();
        $this->postJson(route('mehse.teblig.tebellug', $teblig), [
            'onaylayan_ad' => 'Mehmet Özdemir',
            'onay_kutusu' => true,
        ])->assertForbidden();
    }

    /** Kontrol 2: Buton Temizliği — Salt okunur İşveren ekranlarında Düzenle/Sil/Yeni Ekle/Kapat yok + IDOR & KVKK */
    public function test_buton_temizligi_salt_okunur_isveren_ekranlari_ve_idor_kvkk(): void
    {
        $kendiDof = DofRaporu::create([
            'firma_id' => $this->firma->id,
            'alan_bolge' => 'Pres Hattı',
            'rapor_tarihi' => now()->toDateString(),
            'maddeler' => [
                [
                    'tespit' => 'Pres makinesi ışık bariyeri kalibrasyonu gecikmiş.',
                    'oncelik' => 'kritik',
                    'oneri' => 'Derhal yetkili servis kalibrasyonu yaptırılmalı.',
                    'sorumlu' => 'Bakım Şefi',
                    'termin' => now()->addDays(3)->toDateString(),
                    'durum' => 'acik',
                ],
                [
                    'tespit' => 'Kablo kanalı kapağı eksikti.',
                    'oncelik' => 'orta',
                    'oneri' => 'Kapak takıldı.',
                    'sorumlu' => 'Elektrik Ekibi',
                    'termin' => now()->subDays(2)->toDateString(),
                    'durum' => 'tamamlandi',
                ],
            ],
        ]);
        $digerDof = DofRaporu::create([
            'firma_id' => $this->digerFirma->id,
            'alan_bolge' => 'Başka Firma Sahası',
            'rapor_tarihi' => now()->toDateString(),
            'maddeler' => [[
                'tespit' => 'Gizli başka firma uygunsuzluğu',
                'oncelik' => 'yuksek',
                'durum' => 'acik',
            ]],
        ]);

        $kendiRd = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'proje_adi' => '2026 Marmara Çelik Risk Değerlendirmesi',
            'rapor_tarihi' => now()->toDateString(),
            'gecerlilik_tarihi' => now()->addYears(2)->toDateString(),
        ]);
        $digerRd = RiskDegerlendirmesi::create([
            'firma_id' => $this->digerFirma->id,
            'proje_adi' => 'Başka Firma Gizli Risk Analizi',
            'rapor_tarihi' => now()->toDateString(),
        ]);

        AcilDurumPlani::create([
            'firma_id' => $this->firma->id,
            'rapor_tarihi' => now()->toDateString(),
            'gecerlilik_tarihi' => now()->addYears(2)->toDateString(),
        ]);

        AcilEkip::create([
            'firma_id' => $this->firma->id,
            'ad' => 'Söndürme Ekibi',
            'tur' => 'sondurme',
        ]);

        EgitimKatilim::create([
            'firma_id' => $this->firma->id,
            'belge_tarihi' => now()->subMonths(11)->toDateString(),
            'katilimcilar' => [['ad_soyad' => 'Ahmet Demir']],
        ]);

        MuayeneFormu::create([
            'firma_id' => $this->firma->id,
            'calisan_ad_soyad' => 'Ahmet Demir',
            'muayene_turu' => 'periyodik',
            'muayene_tarihi' => now()->subMonths(11)->toDateString(),
            'onerilen_kontrol_tarihi' => now()->addDays(15)->toDateString(),
            'ozgecmis' => 'GIZLI_TIBBI_TANI_HIPERTANSIYON_KVKK',
        ]);

        $this->actingAs($this->isyeriHesap, 'isyeri');
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));

        // 1) Açık & Arşiv DÖF'ler (Salt okunur)
        $dofHtml = $this->get('/isyeri/dofler')->assertOk()->getContent();
        $this->assertStringContainsString('Pres makinesi ışık bariyeri', $dofHtml);
        $this->assertStringContainsString('PDF İndir', $dofHtml);
        $this->assertStringNotContainsString('Gizli başka firma uygunsuzluğu', $dofHtml);
        foreach (['Yeni Ekle', 'Fotoğraflı Kapat', "Resmi DÖF'e Dönüştür", 'Madde Ekle', 'wire:click="gecmisSil'] as $yasak) {
            $this->assertStringNotContainsString($yasak, $dofHtml);
        }

        // Başka firmanın DÖF PDF'i indirilemez (IDOR)
        Livewire::test(IsyeriDofler::class)
            ->call('pdfIndir', $digerDof->id)
            ->assertNotified('DÖF raporu bulunamadı');

        // 2) Zorunlu Planlar — Risk Değerlendirmesi, ADEP, Ekipler (Salt okunur)
        $planHtml = $this->get('/isyeri/zorunlu-planlar')->assertOk()->getContent();
        $this->assertStringContainsString('2026 Marmara Çelik Risk Değerlendirmesi', $planHtml);
        $this->assertStringContainsString('Söndürme Ekibi', $planHtml);
        $this->assertStringContainsString('PDF İndir', $planHtml);
        $this->assertStringNotContainsString('Başka Firma Gizli Risk Analizi', $planHtml);
        foreach (['Yeni Ekle', 'Düzenle', 'Yeni Değerlendirme', 'wire:click="sil'] as $yasak) {
            $this->assertStringNotContainsString($yasak, $planHtml);
        }

        // Başka firmanın Risk PDF'i indirilemez (IDOR)
        Livewire::test(IsyeriZorunluPlanlar::class)
            ->call('riskPdfIndir', $digerRd->id)
            ->assertNotified('Risk değerlendirmesi bulunamadı');

        // 3) Eğitim & Sağlık Takvimi — Salt okunur + KVKK tıbbi gizlilik doğrulaması
        $takvimHtml = $this->get('/isyeri/egitim-saglik')->assertOk()->getContent();
        $this->assertStringContainsString('Ahmet Demir', $takvimHtml);
        $this->assertStringContainsString('Yaklaşıyor', $takvimHtml);
        $this->assertStringNotContainsString('GIZLI_TIBBI_TANI_HIPERTANSIYON_KVKK', $takvimHtml);

        // 4) Denetim Klasörü (PDF / ZIP)
        $klasorHtml = $this->get('/isyeri/denetim-klasoru')->assertOk()->getContent();
        $this->assertStringContainsString('Tüm Denetim Klasörünü İndir (ZIP)', $klasorHtml);
        $this->assertStringContainsString('PDF İndir', $klasorHtml);
    }

    /** Kontrol 3: Boş Grup Kontrolü — İşveren yan menüsünde boş grup başlığı ve uzman grupları render edilmez */
    public function test_bos_grup_kontrolu_isveren_yan_menusunde_bos_veya_yetkisiz_grup_yoktur(): void
    {
        $this->actingAs($this->isyeriHesap, 'isyeri');
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));

        $gruplar = collect(Filament::getNavigation());
        $this->assertTrue($gruplar->isNotEmpty());

        foreach ($gruplar as $grup) {
            $this->assertTrue(
                $grup->getItems()->isNotEmpty(),
                "İşveren yan menüsünde içi boş grup başlığı bulundu: {$grup->getLabel()}",
            );
        }

        $html = $this->get('/isyeri')->assertOk()->getContent();
        foreach (['Kullanıcı Yönetimi', 'QR Ramak Kala Bildirimleri', 'OSGB Cari & Tahsilat', 'Pazarlama & Talepler', 'Sistem Ayarları'] as $uzmanOgesi) {
            $this->assertStringNotContainsString($uzmanOgesi, $html);
        }
    }
}
