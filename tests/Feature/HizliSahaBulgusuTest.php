<?php

namespace Tests\Feature;

use App\Filament\Pages\AiSahaAnalizi;
use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\HizliSahaBulgusu;
use App\Models\Firma;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Support\SahaBulgusuUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class HizliSahaBulgusuTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create();
    }

    public function test_manuel_bulgu_fotograf_ve_konumla_kaydedilir(): void
    {
        Storage::fake('public');

        $sayfa = Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->set('bolum', 'Pres hattı')
            ->set('gozlemKonumu', 'Pres 3 önü')
            ->call('konumAyarla', 40.65512345678, 29.27654321)
            ->set('kategori', 'Makine koruyucuları')
            ->set('tehlike', 'Koruyucu sökülmüş')
            ->set('uygunsuzluk', 'Pres 3 iki el kumanda koruyucusu sökülmüş, çalışan elle besleme yapıyor.')
            ->set('olasilik', 4)
            ->set('siddet', 5)
            ->set('aksiyon', 'Koruyucu takılacak, sensör devreye alınacak.')
            ->set('sorumlu', 'Bakım şefi')
            ->set('termin', now()->addDays(3)->toDateString())
            ->set('yeniFotograflar', [UploadedFile::fake()->image('pres.jpg'), UploadedFile::fake()->image('pres2.jpg')])
            ->call('kaydet')
            ->assertHasNoErrors();

        $b = SahaBulgusu::sole();
        $this->assertSame(20, $b->skor());
        $this->assertSame('Çok Yüksek', $b->seviyeEtiketi());
        $this->assertSame(40.6551235, $b->enlem);
        $this->assertCount(2, $b->fotograflar);
        Storage::disk('public')->assertExists($b->fotograflar[0]);
        $this->assertStringStartsWith('SB-', $b->bulgu_no);
        $this->assertStringContainsString('google.com/maps?q=40.6551235', $b->konumLinki());

        // Firma ve bölüm sonraki bulgu için korunur, diğer alanlar temizlenir
        $sayfa->assertSet('bolum', 'Pres hattı')->assertSet('uygunsuzluk', null)->assertSet('olasilik', 3);
        $this->assertSame(['Pres hattı'], $sayfa->instance()->bolumOnerileri);
    }

    public function test_zorunlu_alanlar_ve_foto_siniri(): void
    {
        Livewire::test(HizliSahaBulgusu::class)
            ->set('uygunsuzluk', '')
            ->call('kaydet')
            ->assertHasErrors(['firmaId', 'uygunsuzluk']);

        Storage::fake('public');
        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->set('uygunsuzluk', 'Zemin yağlı, kayma riski.')
            ->set('yeniFotograflar', array_map(fn ($i) => UploadedFile::fake()->image("f{$i}.jpg"), range(1, 6)))
            ->call('kaydet');

        $this->assertSame(0, SahaBulgusu::count());
    }

    public function test_ai_ile_doldur_formu_taslakla_doldurur(): void
    {
        Storage::fake('public');
        config(['services.gemini.key' => 'test-key']);
        Http::fake([
            '*generativelanguage.googleapis.com*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([[
                    'foto_index' => 1,
                    'bina_bolge' => 'Merdiven boşluğu',
                    'kategori' => 'Merdivenler',
                    'tespit' => 'Merdiven önünde malzeme yığılmış.',
                    'oneriler' => ['Malzeme kaldırılmalı.', 'Geçiş yolu işaretlenmeli.'],
                    'yasal_gerekce' => '6331 m.4',
                    'risk_derecesi' => 2,
                ]])]]]]],
            ], 200),
        ]);

        $sayfa = Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->set('yeniFotograflar', [UploadedFile::fake()->image('m.jpg')])
            ->call('aiIleDoldur')
            ->assertSet('uygunsuzluk', 'Merdiven önünde malzeme yığılmış.')
            ->assertSet('kategori', 'Merdivenler')
            ->assertSet('siddet', 4)
            ->assertSet('kaynak', 'ai')
            ->assertSet('yeniFotograflar', []);

        $this->assertCount(1, $sayfa->get('kaydedilenFotolar'));

        $sayfa->call('kaydet')->assertHasNoErrors();
        $b = SahaBulgusu::sole();
        $this->assertSame('ai', $b->kaynak);
        $this->assertCount(1, $b->fotograflar);
    }

    public function test_isaretli_fotograf_taslaktaki_orijinalin_yerine_gecer(): void
    {
        Storage::fake('public');

        $sayfa = Livewire::test(HizliSahaBulgusu::class)
            ->set('yeniFotograflar', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')])
            ->assertSee('İşaretle')
            ->assertSee('Tehlike Noktası İşaretleme')
            ->set('isaretliFoto', UploadedFile::fake()->image('isaretli.jpg'))
            ->call('fotoIsaretliUygula', 'yeni', 0)
            ->assertHasNoErrors();

        // Yeni yükleme diske yazılmış işaretli kopyayla değişir; toplam sayı aynı kalır.
        $this->assertCount(1, $sayfa->get('yeniFotograflar'));
        $this->assertCount(1, $sayfa->get('kaydedilenFotolar'));
        Storage::disk('public')->assertExists($sayfa->get('kaydedilenFotolar')[0]);

        // Diske yazılmış bir fotoğraf da yerinde değiştirilir.
        $eski = $sayfa->get('kaydedilenFotolar')[0];
        $sayfa->set('isaretliFoto', UploadedFile::fake()->image('ikinci.jpg'))
            ->call('fotoIsaretliUygula', 'kayitli', 0)
            ->assertHasNoErrors();
        $this->assertCount(1, $sayfa->get('kaydedilenFotolar'));
        $this->assertNotSame($eski, $sayfa->get('kaydedilenFotolar')[0]);

        // Resim olmayan dosya reddedilir.
        $sayfa->set('isaretliFoto', UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'))
            ->call('fotoIsaretliUygula', 'yeni', 0)
            ->assertHasErrors(['isaretliFoto']);
    }

    public function test_kapat_arsivle_kilit_dofe_aktar_ve_ozet(): void
    {
        Storage::fake('public');

        $a = SahaBulgusu::create(['firma_id' => $this->firma->id, 'uygunsuzluk' => 'Kablo açıkta', 'olasilik' => 4, 'siddet' => 4, 'termin' => now()->subDay(), 'aksiyon' => 'Kanal içine alınacak', 'fotograflar' => ['saha-bulgu-foto/a.jpg']]);
        $b = SahaBulgusu::create(['firma_id' => $this->firma->id, 'uygunsuzluk' => 'Etiket eksik', 'olasilik' => 2, 'siddet' => 2]);
        SahaBulgusu::create(['firma_id' => Firma::factory()->for(User::factory())->create()->id, 'uygunsuzluk' => 'X']);

        $sayfa = Livewire::test(HizliSahaBulgusu::class);
        $this->assertSame(['toplam' => 2, 'acik' => 2, 'ertelenen' => 0, 'kritik' => 1, 'gecikmis' => 1, 'kapandi' => 0, 'basari' => 0], $sayfa->instance()->ozet);

        // Açık kayıt DÖF'e aktarılabilir
        $sayfa->call('dofeAktar', $a->id)->assertRedirect(DofOlustur::getUrl());
        $aktarim = session('dof_aktarim');
        $this->assertSame('kritik', $aktarim['maddeler'][0]['oncelik']);
        $this->assertSame('Kanal içine alınacak', $aktarim['maddeler'][0]['oneri']);
        $this->assertSame('saha-bulgu-foto/a.jpg', $aktarim['maddeler'][0]['foto_yolu']);

        // Kapanış fotoğrafı olmadan kapatılamaz
        $sayfa = Livewire::test(HizliSahaBulgusu::class);
        $sayfa->callAction('kapat', [
            'kapanis_tarihi' => now()->toDateString(),
            'kapanis_notu' => 'Kablo kanala alındı',
        ], ['id' => $a->id])->assertHasActionErrors(['kapanis_kaniti_dosya']);
        $this->assertSame('acik', $a->fresh()->durum);

        // Kapanış fotoğrafıyla kapatılınca closed_at + closed_by dolar ve Kapatılanlar (Arşiv) sekmesine geçer
        $sayfa = Livewire::test(HizliSahaBulgusu::class);
        $sayfa->callAction('kapat', [
            'kapanis_tarihi' => now()->toDateString(),
            'kapanis_kaniti_dosya' => UploadedFile::fake()->image('kapanis.jpg'),
            'kapanis_notu' => 'Kablo kanala alındı',
        ], ['id' => $a->id])->assertHasNoActionErrors();

        $a->refresh();
        $this->assertSame('kapandi', $a->durum);
        $this->assertNotNull($a->closed_at);
        $this->assertSame($this->uzman->id, $a->closed_by);
        $this->assertNotEmpty($a->kapanis_kaniti_dosya);
        $this->assertCount(1, $sayfa->instance()->bulgular); // Açık Kayıtlar sekmesinde yalnızca $b kaldı
        $this->assertSame(50, $sayfa->instance()->ozet['basari']); // 1 kapalı / 2 toplam

        // CLOSED kayıt yeniden açılamaz, değiştirilemez ve silinemez (backend + model kilidi)
        Livewire::test(HizliSahaBulgusu::class)->call('yenidenAc', $a->id)->assertForbidden();
        Livewire::test(HizliSahaBulgusu::class)->call('durumDegistir', $a->id, 'acik')->assertForbidden();
        Livewire::test(HizliSahaBulgusu::class)->call('sil', $a->id)->assertForbidden();
        $this->assertSame('kapandi', $a->fresh()->durum);

        // Kapatılanlar (Arşiv) sekmesinde kalıcı görünür ve PDF indirilebilir; Sil/Yeniden aç gösterilmez
        Livewire::test(HizliSahaBulgusu::class)
            ->call('sekmeSec', 'kapandi')
            ->assertSee($a->bulgu_no)
            ->assertSee('Kapatılanlar (Arşiv)')
            ->assertSee('PDF İndir')
            ->assertDontSee('Yeniden aç')
            ->assertDontSee('Açık bulgu ve fotoğrafları silinsin mi?');

        $pdf = SahaBulgusuUretici::pdf($a->fresh());
        $this->assertNotNull($pdf);
        $this->assertNotNull($b);
    }

    public function test_hizli_kapat_not_ve_fotograf_ister_model_kilidi_calisir(): void
    {
        Storage::fake('public');
        $b = SahaBulgusu::create(['firma_id' => $this->firma->id, 'uygunsuzluk' => 'Korkuluk yok', 'olasilik' => 3, 'siddet' => 3]);

        $sayfa = Livewire::test(HizliSahaBulgusu::class);

        // Not yazılmadan kapanmaz.
        $sayfa->call('hizliKapat', $b->id);
        $this->assertSame('acik', $b->fresh()->durum);

        // Not var ama kapanış fotoğrafı yoksa kapanmaz.
        $sayfa->set('kapatNotlari.'.$b->id, 'Korkuluk monte edildi')->call('hizliKapat', $b->id);
        $this->assertSame('acik', $b->fresh()->durum);

        // Not + kapanış fotoğrafıyla kapanır ve closed_at + closed_by kaydedilir.
        $sayfa->set('kapatFotolari.'.$b->id, UploadedFile::fake()->image('korkuluk-sonra.jpg'))
            ->call('hizliKapat', $b->id);
        $b->refresh();
        $this->assertSame('kapandi', $b->durum);
        $this->assertSame('Korkuluk monte edildi', $b->kapanis_notu);
        $this->assertNotNull($b->closed_at);
        $this->assertSame($this->uzman->id, $b->closed_by);
        $this->assertNotEmpty($b->kapanis_kaniti_dosya);
        $sayfa->assertSet('kapatNotlari', []);

        // Model seviyesinde de güncelleme ve silme engellenir
        try {
            $b->update(['uygunsuzluk' => 'Değiştirilmeye çalışılan metin']);
            $this->fail('Kapalı kayıt modelden güncellenebildi!');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('düzenlenemez', $e->getMessage());
        }

        try {
            $b->delete();
            $this->fail('Kapalı kayıt modelden silinebildi!');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('silinemez', $e->getMessage());
        }
    }

    public function test_liste_tek_ucnokta_menusu_sekmeler_ve_kpi_cubugu_gosterir(): void
    {
        SahaBulgusu::create(['firma_id' => $this->firma->id, 'uygunsuzluk' => 'Etiket eksik', 'olasilik' => 2, 'siddet' => 2]);

        Livewire::test(HizliSahaBulgusu::class)
            ->assertSee('Toplam bulgu')
            ->assertSee('Başarı oranı')
            ->assertSee('Açık Kayıtlar')
            ->assertSee('Kapatılanlar (Arşiv)')
            ->assertSee('Fotoğraflı Kapat')
            ->assertSee('PDF İndir (Tutanak)')
            ->assertSee('Diğer işlemler');
    }

    public function test_ai_degerlendir_foto_veya_not_olmadan_uyarir(): void
    {
        Livewire::test(HizliSahaBulgusu::class)->call('aiDegerlendir')->assertNotified('Fotoğraf ekleyin ya da gördüğünüzü yazın');
    }

    public function test_coklu_dagitim_deftere_yazar_ve_dofe_yonlendirir(): void
    {
        $sayfa = Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->set('uygunsuzluk', 'Döşeme kenarında korkuluk yok.')
            ->set('olasilik', 4)->set('siddet', 4)
            ->set('dagitDefter', true)
            ->call('kaydet')
            ->assertHasNoErrors();

        $bulgu = SahaBulgusu::sole();
        $defter = \App\Models\TespitOneriDefteri::where('firma_id', $this->firma->id)->sole();
        $this->assertCount(1, $defter->maddeler);
        $this->assertSame($bulgu->id, $defter->maddeler[0]['bulgu_id']);
        $sayfa->assertNoRedirect();

        // 02.11.2026: "DÖF Listesine Ekle" varsayılan seçili ve sayfadan atmaz — bulgular bekleyen DÖF
        // taslağında birikir (ilk kayıt da seçiliydi → 1), DÖF Oluştur açılınca maddeler gelir.
        $this->assertSame(1, count(session('dof_aktarim')['maddeler']));
        Livewire::test(HizliSahaBulgusu::class)
            ->assertSet('dagitDof', true)
            ->set('firmaId', $this->firma->id)
            ->set('uygunsuzluk', 'Yangın tüpü dolum tarihi geçmiş.')
            ->call('kaydet')
            ->assertNoRedirect()
            ->assertNotified();

        $this->assertCount(1, \App\Models\TespitOneriDefteri::where('firma_id', $this->firma->id)->sole()->maddeler);
        $this->assertSame(2, count(session('dof_aktarim')['maddeler']));

        Livewire::test(DofOlustur::class)->assertSet('firmaId', $this->firma->id)->assertCount('maddeler', 2);
        $this->assertNull(session('dof_aktarim'));
    }

    public function test_dagitim_secilmezse_yalniz_bulgu_kaydedilir(): void
    {
        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->set('uygunsuzluk', 'Etiket eksik, düzeltilecek.')
            ->set('dagitDof', false)
            ->call('kaydet')
            ->assertNoRedirect();

        $this->assertSame(1, SahaBulgusu::count());
        $this->assertSame(0, \App\Models\TespitOneriDefteri::count());
        $this->assertNull(session('dof_aktarim'));
    }

    /** 02.11.2026: ayrıntı alanları varsayılan kapalı; özet kartı AI / elle doldurulan değerleri gösterir. */
    public function test_form_ozet_karti_ve_kapali_ayrintilar(): void
    {
        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee('Ayrıntıları düzenle')
            ->assertSee('henüz girilmedi')
            ->set('bolum', 'Pres hattı')->set('kategori', 'Makine')->set('yasalGerekce', 'İş Ekipmanları Yönetmeliği')
            ->set('sorumlu', 'Bakım')
            ->assertSee('📍 Pres hattı')->assertSee('⚠ Makine')->assertSee('§ İş Ekipmanları Yönetmeliği')->assertSee('👤 Bakım');
    }

    public function test_tutanak_pdf_ve_excel(): void
    {
        $b = SahaBulgusu::create(['firma_id' => $this->firma->id, 'bolum' => 'Depo', 'uygunsuzluk' => 'Raf devrilme riski', 'olasilik' => 3, 'siddet' => 4, 'enlem' => 40.1, 'boylam' => 29.1]);

        ob_start();
        SahaBulgusuUretici::pdf($b)->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());

        $tmp = tempnam(sys_get_temp_dir(), 'sbt').'.xlsx';
        ob_start();
        SahaBulgusuUretici::excel(SahaBulgusu::with('firma')->get())->sendContent();
        file_put_contents($tmp, ob_get_clean());
        $s = IOFactory::load($tmp)->getActiveSheet();
        @unlink($tmp);
        $this->assertSame(12, $s->getCell('L2')->getValue());
        $this->assertSame('Yüksek', $s->getCell('M2')->getValue());
    }

    public function test_ai_saha_analizi_odak_kategorileri_baglama_eklenir(): void
    {
        $sayfa = Livewire::test(AiSahaAnalizi::class)
            ->set('baglamNotu', 'İnşaat sahası')
            ->set('odakKategoriler', ['İskeleler', 'Yüksekte çalışma', 'Uydurma kategori']);

        $baglam = $sayfa->instance()->aiBaglami();
        $this->assertStringContainsString('İnşaat sahası', $baglam);
        $this->assertStringContainsString('İskeleler, Yüksekte çalışma', $baglam);
        $this->assertStringNotContainsString('Uydurma', $baglam);
        $this->assertStringContainsString('diğer tehlikeleri de raporla', $baglam);

        $sayfa->set('tumunuTara', false);
        $this->assertStringContainsString('Yalnız bu kategorilerdeki', $sayfa->instance()->aiBaglami());

        $sayfa->set('odakKategoriler', []);
        $this->assertSame('İnşaat sahası', $sayfa->instance()->aiBaglami());
    }

    // ---------- 2. aşama: Saha Bulguları (tek giriş noktası) ----------

    public function test_sayfa_adi_saha_bulgulari_ve_adres_ayni(): void
    {
        // Menü sadeleştirmesi (11.10.2026): menüde tek "Saha" maddesi, sayfa başlığı aynı.
        $this->assertSame('Saha Gözlem & DÖF', HizliSahaBulgusu::getNavigationLabel());   // 08.12.2026 (7719bb20) 6331 5 gruplu menü
        $this->assertSame('Saha Bulguları', (new HizliSahaBulgusu)->getTitle());
        $this->assertStringEndsWith('/hizli-saha-bulgusu', HizliSahaBulgusu::getUrl());
    }

    public function test_elle_oncelik_ve_yasal_gerekce_kaydedilir(): void
    {
        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->set('uygunsuzluk', 'Yangın tüpünün dolum tarihi geçmiş.')
            ->set('olasilik', 2)->set('siddet', 2)          // skor 4 → otomatik "düşük"
            ->set('oncelik', 'yuksek')
            ->set('yasalGerekce', 'Binaların Yangından Korunması Hk. Yön.')
            ->call('kaydet')
            ->assertHasNoErrors();

        $b = SahaBulgusu::sole();
        $this->assertSame('yuksek', $b->oncelikAnahtari());
        $this->assertSame('Binaların Yangından Korunması Hk. Yön.', $b->yasal_gerekce);
    }

    public function test_durum_degisir_ve_acik_listede_devam_edenler_gorunur(): void
    {
        $b = SahaBulgusu::create(['firma_id' => $this->firma->id, 'uygunsuzluk' => 'Kablo açıkta']);

        $sayfa = Livewire::test(HizliSahaBulgusu::class)->call('durumDegistir', $b->id, 'devam_ediyor');
        $this->assertSame('devam_ediyor', $b->fresh()->durum);
        $this->assertCount(1, $sayfa->instance()->bulgular);           // varsayılan filtre: açık + devam eden
        $this->assertSame(1, $sayfa->instance()->ozet['acik']);

        $sayfa->call('durumDegistir', $b->id, 'ertelendi');
        $this->assertCount(0, $sayfa->instance()->bulgular);
        $sayfa->set('listeDurum', 'ertelendi');
        $this->assertCount(1, $sayfa->instance()->bulgular);

        $sayfa->call('durumDegistir', $b->id, 'kapandi')->assertStatus(422);
    }

    public function test_secilen_bulgular_tek_dof_olarak_aktarilir(): void
    {
        $a = SahaBulgusu::create(['firma_id' => $this->firma->id, 'bolum' => 'Depo', 'uygunsuzluk' => 'Raf sabit değil', 'olasilik' => 3, 'siddet' => 4]);
        $b = SahaBulgusu::create(['firma_id' => $this->firma->id, 'uygunsuzluk' => 'Etiket eksik', 'oncelik' => 'dusuk']);
        $baska = SahaBulgusu::create(['firma_id' => Firma::factory()->for($this->uzman)->create()->id, 'uygunsuzluk' => 'Başka işyeri']);

        // Farklı işyerleri tek DÖF'te birleşmez
        Livewire::test(HizliSahaBulgusu::class)->set('secili', [$a->id, $baska->id])->call('dofeAktar')->assertNoRedirect();

        Livewire::test(HizliSahaBulgusu::class)->set('secili', [$a->id, $b->id])->call('dofeAktar')->assertRedirect(DofOlustur::getUrl());
        $maddeler = session('dof_aktarim')['maddeler'];

        $this->assertCount(2, $maddeler);
        $this->assertSame('[Depo] Raf sabit değil', $maddeler[0]['tespit']);
        $this->assertSame('yuksek', $maddeler[0]['oncelik']);
        $this->assertSame('dusuk', $maddeler[1]['oncelik']);
        $this->assertSame($a->id, $maddeler[0]['bulgu_id']);
    }

    public function test_word_tablosundan_her_satir_bulgu_olur(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $word = new PhpWord;
        $s = $word->addSection();
        $bilgi = $s->addTable();
        $bilgi->addRow();
        $bilgi->addCell()->addText('Alan / Bölge');
        $bilgi->addCell()->addText('Bina cephesi');
        $t = $s->addTable();
        $t->addRow();
        foreach (['#', 'Tespit', 'Öncelik', 'Öneri / Düzeltici Faaliyet', 'Sorumlu', 'Termin', 'Durum', 'Foto'] as $h) {
            $t->addCell()->addText($h);
        }
        $foto = UploadedFile::fake()->image('f.jpg', 60, 40);   // değişkende kalsın: geçici dosyası silinmesin
        foreach ([['1', 'Korkuluk yok', 'Kritik', 'Korkuluk kurulmalı', 'İşveren', '15.10.2026', 'Açık'], ['2', 'Moloz dağınık', 'Orta', 'Toplanmalı', 'İşveren', '07.11.2026', 'Açık']] as $r) {
            $t->addRow();
            foreach ($r as $d) {
                $t->addCell()->addText($d);
            }
            $t->addCell()->addImage($foto->getPathname(), ['width' => 40]);
        }
        $yol = tempnam(sys_get_temp_dir(), 'blg').'.docx';
        \PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save($yol);

        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('dosyadanAktar', data: [
                'dosya' => UploadedFile::fake()->createWithContent('DOF_rapor.docx', file_get_contents($yol)),
            ])
            ->assertHasNoActionErrors();

        $bulgular = SahaBulgusu::orderBy('id')->get();
        $this->assertCount(2, $bulgular);
        $this->assertSame('Korkuluk yok', $bulgular[0]->uygunsuzluk);
        $this->assertSame('kritik', $bulgular[0]->oncelikAnahtari());
        $this->assertSame('2026-10-15', $bulgular[0]->termin->toDateString());
        $this->assertSame('Bina cephesi', $bulgular[0]->bolum);
        $this->assertSame('dosya', $bulgular[0]->kaynak);
        $this->assertCount(1, $bulgular[0]->fotograflar);
        Storage::disk('public')->assertExists($bulgular[0]->fotograflar[0]);
    }

    public function test_ai_kalan_tespitler_ayri_bulgu_olarak_eklenir(): void
    {
        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->set('bolum', 'Şantiye')
            ->set('kaydedilenFotolar', ['saha-bulgu-foto/x.jpg'])
            ->set('aiEkTespitler', [
                ['tespit' => 'Baret kullanılmıyor', 'oneriler' => ['Baret zorunlu'], 'risk_derecesi' => 2, 'kategori' => 'KKD'],
                ['tespit' => 'İskele ayağı boşta', 'oneriler' => ['Taban plakası'], 'risk_derecesi' => 1],
            ])
            ->call('kalanTespitleriEkle')
            ->assertSet('aiEkTespitler', []);

        $bulgular = SahaBulgusu::orderBy('id')->get();
        $this->assertCount(2, $bulgular);
        $this->assertSame('yuksek', $bulgular[0]->oncelikAnahtari());
        $this->assertSame('kritik', $bulgular[1]->oncelikAnahtari());
        $this->assertSame('Şantiye', $bulgular[0]->bolum);
        $this->assertSame('ai', $bulgular[0]->kaynak);
        $this->assertSame(['saha-bulgu-foto/x.jpg'], $bulgular[0]->fotograflar);
    }

    /** 14.11.2026: Bulgular "Word/Excel'den Aktar" — fotoğraf Fotoğraf No'ya bağlanır, İşaret varsa çemberlenir. */
    public function test_dosyadan_aktarim_fotografi_baglar_ve_isaretler(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $k = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $k->getActiveSheet()->fromArray([
            ['Fotoğraf No', 'Tespit', 'Öneriler', 'İşaret X', 'İşaret Y', 'İşaret Çap'],
            ['1', 'Merdiven kenarında korkuluk yok', 'Korkuluk yapılmalı', '75', '50', '45'],
            ['', 'Acil durum planı güncel değil', 'Plan güncellenmeli', '', '', ''],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'blg').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($k))->save($yol);

        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('dosyadanAktar', data: [
                'dosya' => UploadedFile::fake()->createWithContent('gemini.xlsx', file_get_contents($yol)),
                'fotograflar' => [UploadedFile::fake()->image('merdiven.jpg', 400, 300)],
            ])
            ->assertHasNoActionErrors();

        $bulgular = SahaBulgusu::orderBy('id')->get();
        $this->assertCount(2, $bulgular);
        $this->assertCount(1, $bulgular[0]->fotograflar);
        $this->assertStringContainsString('isaretli-', $bulgular[0]->fotograflar[0]);
        Storage::disk('public')->assertExists($bulgular[0]->fotograflar[0]);
        $this->assertSame([], $bulgular[1]->fotograflar ?? []);
        $this->assertCount(1, Storage::disk('public')->files('saha-bulgu-foto'));   // işaretsiz orijinal silindi
    }

    /** Fotoğraf No dolu ama fotoğraf seçilmediyse uyarı verilir; eşleşen her şey bağlıysa verilmez (14.11.2026). */
    public function test_fotograf_secilmediyse_uyari_verilir(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $k = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $k->getActiveSheet()->fromArray([
            ['Fotoğraf No', 'Tespit', 'Öneriler'],
            ['1', 'Merdiven kenarında korkuluk yok', 'Korkuluk yapılmalı'],
            ['2', 'Zeminde dağınık kablo', 'Kablolar toplanmalı'],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'blg').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($k))->save($yol);

        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('dosyadanAktar', data: [
                'dosya' => UploadedFile::fake()->createWithContent('gemini.xlsx', file_get_contents($yol)),
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Bazı bulgular fotoğrafsız eklendi');

        $this->assertSame(2, SahaBulgusu::count());
        $this->assertNull(\App\Support\SahaBulguExcelOkuyucu::fotoUyarisi(0, 2));
        $this->assertStringContainsString('fotoğraf seçilmedi', \App\Support\SahaBulguExcelOkuyucu::fotoUyarisi(2, 0));
        $this->assertStringContainsString('1 fotoğraf seçildi', \App\Support\SahaBulguExcelOkuyucu::fotoUyarisi(1, 1));
    }
}
