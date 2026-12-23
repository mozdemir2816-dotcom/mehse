<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriEgitimSaglik;
use App\Filament\Pages\IsverenTebligleri;
use App\Filament\Pages\MuayeneFormu;
use App\Filament\Pages\SaglikGozetimi;
use App\Filament\Resources\Calisans\CalisanResource;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\MuayeneFormu as MuayeneFormuModel;
use App\Models\SaglikTahlilDosyasi;
use App\Models\Teblig;
use App\Models\User;
use App\Policies\TebligPolicy;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class IsyeriHekimiKvkkTest extends TestCase
{
    use RefreshDatabase;

    private function hekimAta(User $hekim, Firma $firma): void
    {
        DB::table('kullanici_firmalar')->insert([
            'user_id' => $hekim->id,
            'firma_id' => $firma->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_tahlil_pdf_dosyasi_yalniz_atanmis_isyeri_hekimine_aciktir_digerlerine_403(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::factory()->create(['rol' => 'sahip', 'unvan' => 'a_sinifi', 'aktif' => true]);
        $uzman = User::factory()->create(['rol' => 'kullanici', 'unvan' => 'b_sinifi', 'aktif' => true]);
        $hekimA = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI, 'unvan' => 'isyeri_hekimi', 'aktif' => true]);
        $hekimB = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI, 'unvan' => 'isyeri_hekimi', 'aktif' => true]);

        $firma = Firma::factory()->create(['user_id' => $admin->id, 'aktif' => true]);
        $this->hekimAta($hekimA, $firma);
        DB::table('kullanici_firmalar')->insert([
            'user_id' => $uzman->id,
            'firma_id' => $firma->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $calisan = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Ali Yılmaz',
            'aktif' => true,
        ]);

        $isveren = IsyeriHesabi::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Firma İşvereni',
            'eposta' => 'isveren@firma.test',
            'sifre' => Hash::make('Sifre123!'),
            'aktif' => true,
            'sifre_degistirme_zorunlu' => false,
        ]);

        // 1. Atanmış İşyeri Hekimi tahlil PDF'ini yükler
        $this->actingAs($hekimA, 'web');
        $pdf = UploadedFile::fake()->create('hemogram-2026.pdf', 120, 'application/pdf');

        Livewire::test(MuayeneFormu::class, ['firmaId' => $firma->id])
            ->set('calisanHizliSecId', $calisan->id)
            ->set('yeniTahlilBaslik', '2026 Hemogram Sonucu')
            ->set('yeniTahlilTur', 'kan_idrar')
            ->set('yeniTahlilDosya', $pdf)
            ->call('tahlilDosyasiYukle')
            ->assertHasNoErrors();

        $dosya = SaglikTahlilDosyasi::first();
        $this->assertNotNull($dosya);
        Storage::disk('local')->assertExists($dosya->dosya_yolu);
        Storage::disk('public')->assertMissing($dosya->dosya_yolu);

        $indirmeUrl = $dosya->indirmeUrl();

        // 2. Atanmış Hekim indirebilir (200 OK)
        $this->actingAs($hekimA, 'web')->get($indirmeUrl)->assertOk();

        // 3. Atanmamış başka bir Hekim → 403 Forbidden
        $this->actingAs($hekimB, 'web')->get($indirmeUrl)->assertForbidden();

        // 4. İSG Uzmanı → 403 Forbidden
        $this->actingAs($uzman, 'web')->get($indirmeUrl)->assertForbidden();

        // 5. OSGB Admin (sahip) → 403 Forbidden
        $this->actingAs($admin, 'web')->get($indirmeUrl)->assertForbidden();

        // 6. İşveren (isyeri guard) → 403 Forbidden
        auth('web')->logout();
        $this->actingAs($isveren, 'isyeri')->get($indirmeUrl)->assertForbidden();
    }

    public function test_ortak_muayene_takvimi_tarih_ve_uygunluk_gosterir_tibbi_notlari_gizler(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip', 'unvan' => 'a_sinifi', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'aktif' => true]);
        $calisan = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Zeynep Kaya',
            'gorev' => 'Operatör',
            'aktif' => true,
        ]);

        MuayeneFormuModel::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'belge_no' => 'EK2-2026-001',
            'calisan_ad_soyad' => 'Zeynep Kaya',
            'calisan_gorevi' => 'Operatör',
            'muayene_tarihi' => now()->subMonths(11)->toDateString(),
            'muayene_turu' => 'periyodik',
            'sonuc_kanaati' => 'sartli_uygun',
            'sart_aciklamasi' => 'GIZLI_KARDIYOLOJI_NOTU_999',
            'ozgecmis' => 'GIZLI_ASTIM_TANISI_888',
            'onerilen_kontrol_tarihi' => now()->addDays(15)->toDateString(),
        ]);

        // 1. İSG Uzmanı (sahip DEĞİL — 10.12.2026 kararıyla sahip tıbbi veriyi görür): firmaya atanmış uzman
        //    SaglikGozetimi'nde 15 gün kaldı + Şartlı Uygun görür, tıbbi notları ASLA görmez
        $atananUzman = User::factory()->kisitli()->create(['unvan' => 'a_sinifi', 'aktif' => true]);
        $atananUzman->sayfaYetkileri()->create(['sayfa_anahtari' => 'saglik-gozetimi']);
        DB::table('kullanici_firmalar')->insert(['user_id' => $atananUzman->id, 'firma_id' => $firma->id]);
        $this->actingAs($atananUzman, 'web');
        Livewire::test(SaglikGozetimi::class, ['firmaId' => $firma->id])
            ->assertSee('Zeynep Kaya')
            ->assertSee('15 gün kaldı')
            ->assertSee('Şartlı Uygun')
            ->assertDontSee('GIZLI_KARDIYOLOJI_NOTU_999')
            ->assertDontSee('GIZLI_ASTIM_TANISI_888')
            ->assertDontSee('Protokol Defteri');

        // İSG Uzmanı EK-2 ve İşe Dönüş URL'lerine doğrudan girmeye çalışırsa → 403 Forbidden
        $this->get('/admin/muayene-formu')->assertForbidden();
        $this->get('/admin/ise-donus-belgesi')->assertForbidden();

        // 2. İşveren (/isyeri/egitim-saglik): 15 gün kaldı + Şartlı Uygun görür, tıbbi notları ASLA görmez
        auth('web')->logout();
        $isveren = IsyeriHesabi::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'İşveren Test',
            'eposta' => 'patron@firma.test',
            'sifre' => Hash::make('Sifre123!'),
            'aktif' => true,
            'sifre_degistirme_zorunlu' => false,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('isyeri'));
        $this->actingAs($isveren, 'isyeri');

        Livewire::test(IsyeriEgitimSaglik::class)
            ->assertSee('Zeynep Kaya')
            ->assertSee('15 gün kaldı')
            ->assertSee('Şartlı Uygun')
            ->assertDontSee('GIZLI_KARDIYOLOJI_NOTU_999')
            ->assertDontSee('GIZLI_ASTIM_TANISI_888');
    }

    public function test_isyeri_hekimi_atanmamis_firma_calisan_ve_muayenelerine_erisemez(): void
    {
        $admin = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $hekim = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI, 'unvan' => 'isyeri_hekimi', 'aktif' => true]);

        $atananFirma = Firma::factory()->create(['user_id' => $admin->id, 'unvan' => 'Atanan Firma A.Ş.', 'aktif' => true]);
        $atanmayanFirma = Firma::factory()->create(['user_id' => $admin->id, 'unvan' => 'Gizli Başka Firma A.Ş.', 'aktif' => true]);

        $this->hekimAta($hekim, $atananFirma);

        $calisanAtanan = Calisan::create(['firma_id' => $atananFirma->id, 'ad_soyad' => 'Hasan Atanan', 'aktif' => true]);
        $calisanGizli = Calisan::create(['firma_id' => $atanmayanFirma->id, 'ad_soyad' => 'Mehmet Gizli', 'aktif' => true]);

        $this->actingAs($hekim, 'web');

        // Çalışan Listesi yalnızca atanan firmanın çalışanını döner
        $sorgu = CalisanResource::getEloquentQuery()->pluck('ad_soyad')->all();
        $this->assertSame(['Hasan Atanan'], $sorgu);
        $this->assertNotContains('Mehmet Gizli', $sorgu);

        // Çalışan Listesi hekim için salt okunurdur (create/edit 403)
        $this->assertFalse(CalisanResource::canCreate());
        $this->assertFalse(CalisanResource::canEdit($calisanAtanan));
        $this->assertFalse(CalisanResource::canDelete($calisanAtanan));
        $this->get('/admin/calisanlar/create')->assertForbidden();
        $this->get('/admin/calisanlar/'.$calisanAtanan->id.'/edit')->assertForbidden();
        // Atanmamış firmanın çalışanı Eloquent sorgu kapsamına bile girmediği için 404 (veya 403) döner
        $this->assertContains($this->get('/admin/calisanlar/'.$calisanGizli->id.'/edit')->getStatusCode(), [403, 404]);

        // Atanmamış firma ID'si elle verilse bile MuayeneFormu ve SaglikGozetimi null döner
        $muayeneSayfa = Livewire::test(MuayeneFormu::class, ['firmaId' => $atanmayanFirma->id]);
        $this->assertNull($muayeneSayfa->get('firma'));

        $gozetimSayfa = Livewire::test(SaglikGozetimi::class, ['firmaId' => $atanmayanFirma->id]);
        $this->assertNull($gozetimSayfa->get('firma'));
    }

    public function test_isyeri_hekimi_sidebar_dashboard_saglik_tebligi_ve_url_403_matrisi(): void
    {
        $admin = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $hekim = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI, 'unvan' => 'isyeri_hekimi', 'aktif' => true]);

        $firma = Firma::factory()->create(['user_id' => $admin->id, 'unvan' => 'Sağlık Takip A.Ş.', 'aktif' => true]);
        $digerFirma = Firma::factory()->create(['user_id' => $admin->id, 'unvan' => 'Atanmamış Firma A.Ş.', 'aktif' => true]);
        $this->hekimAta($hekim, $firma);

        MuayeneFormuModel::create([
            'firma_id' => $firma->id,
            'belge_no' => 'EK2-H-01',
            'calisan_ad_soyad' => 'Ayşe Atanan',
            'muayene_tarihi' => now()->subYear()->toDateString(),
            'muayene_turu' => 'periyodik',
            'sonuc_kanaati' => 'uygun',
            'onerilen_kontrol_tarihi' => now()->addDays(10)->toDateString(),
        ]);
        MuayeneFormuModel::create([
            'firma_id' => $digerFirma->id,
            'belge_no' => 'EK2-H-02',
            'calisan_ad_soyad' => 'Fatma Gizli',
            'muayene_tarihi' => now()->subYear()->toDateString(),
            'muayene_turu' => 'periyodik',
            'sonuc_kanaati' => 'uygun',
            'onerilen_kontrol_tarihi' => now()->addDays(5)->toDateString(),
        ]);

        $this->actingAs($hekim, 'web');

        // Dashboard: yalnızca atandığı firmanın muayenesi görünür, atanmayan görünmez
        $this->get('/admin')
            ->assertOk()
            ->assertSee('Ayşe Atanan')
            ->assertSee('Sağlık Takip A.Ş.')
            ->assertDontSee('Fatma Gizli')
            ->assertDontSee('Atanmamış Firma A.Ş.');

        // Sidebar: izinli gruplar var, içi boş gruplar (2. Plan ve Dokümanlar, 3. Saha Denetim) hiç render edilmez;
        // Sistem grubunda hekim yalnızca self-service "Profil & Kaşe/İmza" öğesini görür.
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $nav = collect(Filament::getNavigation());
        $gruplar = $nav->map(fn ($g) => $g->getLabel())->filter()->values()->all();
        $this->assertContains('1. Firma ve Yasal Kimlik', $gruplar);
        $this->assertContains('2. Plan ve Dokümanlar', $gruplar);
        $this->assertContains('4. Eğitim ve Sağlık', $gruplar);
        $this->assertContains('5. Tebliğ ve Raporlama', $gruplar);
        $this->assertContains('Sistem', $gruplar);
        $this->assertNotContains('3. Saha Denetim ve DÖF', $gruplar);

        // 2. Plan ve Dokümanlar grubunda hekim salt-okunur Risk Değerlendirmesi, ADEP ve Yıllık Planlar'ı görür;
        // Acil Durum Ekipleri sol menüden kaldırılıp ADEP > Ekipler sekmesine alındığı için doğrudan URL + ADEP sekmesinden erişilebilir.
        $planOgeleri = $nav->first(fn ($g) => $g->getLabel() === '2. Plan ve Dokümanlar')
            ->getItems()->map(fn ($i) => $i->getLabel())->values()->all();
        $this->assertSame(['Risk Değerlendirmesi', 'ADEP (Acil Durum Planı)', 'Yıllık Planlar'], $planOgeleri);
        $adepAlt = \App\Support\SayfaAileleri::sekmeGruplari([\App\Filament\Pages\AcilDurumPlani::class])['alt'] ?? [];
        $this->assertSame(['Acil Durum Planı', 'Ekipler'], array_column($adepAlt, 'etiket'));
        $this->get('/admin/risk-degerlendirme')->assertOk();
        $this->get('/admin/risk-degerlendirmelerim')->assertOk();
        $this->get('/admin/acil-durum-plani')->assertOk();
        $this->get('/admin/acil-durum-ekipleri')->assertOk();
        $this->get('/admin/yillik-calisma-plani')->assertOk();
        $this->get('/admin/yillik-egitim-plani')->assertOk();
        $this->get('/admin/yillik-degerlendirme-raporu')->assertOk();

        $sistemOgeleri = $nav->first(fn ($g) => $g->getLabel() === 'Sistem')
            ->getItems()->map(fn ($i) => $i->getLabel())->values()->all();
        $this->assertSame(['Profil & Kaşe/İmza'], $sistemOgeleri);
        $this->get('/admin/profilim')->assertOk();

        // Yasaklı URL'ler doğrudan yazılırsa 403 Forbidden (Grup 1, Risk, ADEP ve Ekipler salt-okunur açık; yazma ve diğerleri 403)
        foreach ([
            '/admin/hizli-saha-bulgusu',
            '/admin/dof',
            '/admin/periyodik-kontrol',
            '/admin/qr-bildirim-noktalari',
            '/admin/risk-degerlendirmelerim/create',
            '/admin/risk-degerlendirmelerim/excel-yukle',
            '/admin/acil-durum-krokisi',
            '/admin/tatbikat',
            '/admin/firmalar/create',
            '/admin/firmalar/'.$firma->id.'/edit',
            '/admin/isg-profesyonelleri/create',
            '/admin/ayarlar',
            '/admin/kullanici-yonetimi',
            '/admin/firma-calisanlari',
        ] as $yasakUrl) {
            $this->get($yasakUrl)->assertForbidden();
        }

        // Tebliğ Policy: Hekim yalnızca sağlık kategorisi (SAGLIK_UYARI / HAYATI_TEHLIKE) tebliğlerini görür/gönderir
        $saglikTeblig = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $hekim->id,
            'receiver_user_id' => $admin->id,
            'category' => 'SAGLIK_UYARI',
            'title' => 'Periyodik Muayene Eksikliği',
            'content' => '5 çalışanın periyodik muayenesi gecikmiştir.',
            'status' => 'DRAFT',
        ]);
        $dofTeblig = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $admin->id,
            'receiver_user_id' => $admin->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Saha DÖF Uyarısı',
            'content' => 'Korkuluk eksikliği.',
            'status' => 'SENT',
            'sent_at' => now(),
            'content_hash' => hash('sha256', 'dof-test'),
        ]);

        $policy = new TebligPolicy;
        $this->assertTrue($policy->view($hekim, $saglikTeblig));
        $this->assertTrue($policy->send($hekim, $saglikTeblig));
        $this->assertFalse($policy->view($hekim, $dofTeblig));
        $this->assertFalse($policy->send($hekim, $dofTeblig));

        Livewire::test(IsverenTebligleri::class, ['firmaId' => $firma->id])
            ->assertSee('Periyodik Muayene Eksikliği')
            ->assertDontSee('Saha DÖF Uyarısı');
    }
}
