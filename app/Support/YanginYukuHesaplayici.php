<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\KimyasalUrun;

/**
 * Kalorifik Yangın Yükü Analiz Motoru (TS EN 1991-1-2 · JRC 2014 · BYKHY).
 *
 * Çoklu mahal / kompartıman bazlı yangın yükü yoğunluğu (MJ/m²), kuru odun eşdeğeri (17,5 MJ/kg),
 * azami stok (pik yük), TS EN 1991-1-2 yanma faktörlü tasarım yükü (q_f,d = q × 0,8),
 * JRC 2014 Tablo 1.4.2 referans karşılaştırma, "Azaltırsam Ne Olur?" (What-If) simülatörü,
 * BYKHY + malzeme bazlı otomatik önlem önerileri ve MEHSE Kimyasal Envanteri köprüsü.
 */
class YanginYukuHesaplayici
{
    /** Kuru odun alt ısıl değeri (JRC 2014 Tablo 1.4.1 / TS EN 1991-1-2). */
    public const ODUN_KALORIFIK = 17.5;

    /** TS EN 1991-1-2 Ek-E standart yanma faktörü (selülozik / karma yük). */
    public const YANMA_FAKTORU = 0.8;

    /**
     * 32 ham madde — JRC 2014 Tablo 1.4.1 / TS EN 1991-1-2 yaklaşık kalorifik değerleri.
     *
     * @return array<string, array{ad: string, grup: string, mj_kg: float, birim: string, birim_kutle: float, kaynak: string}>
     */
    public static function malzemeler(): array
    {
        return [
            // Ahşap & Kâğıt
            'ahsap' => ['ad' => 'Ahşap / Kereste', 'grup' => 'Ahşap ürünler', 'mj_kg' => 17.5, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'mdf_sunta' => ['ad' => 'MDF / Sunta / Kontrplak', 'grup' => 'Ahşap ürünler', 'mj_kg' => 18.5, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'mantar' => ['ad' => 'Mantar (Cork)', 'grup' => 'Ahşap ürünler', 'mj_kg' => 20.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'kagit' => ['ad' => 'Kâğıt / Evrak', 'grup' => 'Kâğıt ve karton', 'mj_kg' => 20.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'karton' => ['ad' => 'Karton / Oluklu Mukavva', 'grup' => 'Kâğıt ve karton', 'mj_kg' => 20.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],

            // Plastikler & Yalıtım
            'pe' => ['ad' => 'Polietilen (PE / Film)', 'grup' => 'Plastikler', 'mj_kg' => 40.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'pp' => ['ad' => 'Polipropilen (PP)', 'grup' => 'Plastikler', 'mj_kg' => 40.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'ps' => ['ad' => 'Polistiren (PS / EPS Köpük)', 'grup' => 'Plastikler', 'mj_kg' => 40.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'abs' => ['ad' => 'ABS Plastik', 'grup' => 'Plastikler', 'mj_kg' => 35.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'polyester' => ['ad' => 'Polyester / Fiberglas', 'grup' => 'Plastikler', 'mj_kg' => 30.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'poliuretan' => ['ad' => 'Poliüretan Sünger (PU)', 'grup' => 'Plastikler', 'mj_kg' => 25.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'pir_yalitim' => ['ad' => 'PIR / PUR Sandviç Panel Yalıtımı', 'grup' => 'Yalıtım', 'mj_kg' => 25.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'pvc' => ['ad' => 'PVC Plastik', 'grup' => 'Plastikler', 'mj_kg' => 20.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'kablo_izole' => ['ad' => 'Kablo İzolasyonu (PVC/XLPE)', 'grup' => 'Kablo izolasyonu', 'mj_kg' => 24.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'EN 1991-1-2'],

            // Tekstil
            'pamuk' => ['ad' => 'Pamuk / Ham Tekstil', 'grup' => 'Tekstil', 'mj_kg' => 20.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'kumas' => ['ad' => 'Kumaş / Hazır Giyim', 'grup' => 'Tekstil', 'mj_kg' => 20.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'yun' => ['ad' => 'Yün', 'grup' => 'Tekstil', 'mj_kg' => 20.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'deri' => ['ad' => 'Deri', 'grup' => 'Tekstil', 'mj_kg' => 20.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'hali' => ['ad' => 'Sentetik Halı / Kaplama', 'grup' => 'Tekstil', 'mj_kg' => 25.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],

            // Yanıcı Sıvılar & Yakıtlar
            'benzin' => ['ad' => 'Benzin', 'grup' => 'Yanıcı sıvılar', 'mj_kg' => 45.0, 'birim' => 'litre', 'birim_kutle' => 0.745, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'motorin' => ['ad' => 'Motorin / Dizel', 'grup' => 'Yanıcı sıvılar', 'mj_kg' => 45.0, 'birim' => 'litre', 'birim_kutle' => 0.84, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'tiner_toluen' => ['ad' => 'Tiner / Toluen / Ksilen', 'grup' => 'Yanıcı sıvılar', 'mj_kg' => 40.0, 'birim' => 'litre', 'birim_kutle' => 0.87, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'aseton' => ['ad' => 'Aseton / Keton Solvent', 'grup' => 'Yanıcı sıvılar', 'mj_kg' => 30.0, 'birim' => 'litre', 'birim_kutle' => 0.79, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'etanol' => ['ad' => 'Etanol / İPA Alkol', 'grup' => 'Yanıcı sıvılar', 'mj_kg' => 30.0, 'birim' => 'litre', 'birim_kutle' => 0.79, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'metanol' => ['ad' => 'Metanol', 'grup' => 'Yanıcı sıvılar', 'mj_kg' => 30.0, 'birim' => 'litre', 'birim_kutle' => 0.79, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'boya_solvent' => ['ad' => 'Solvent Bazlı Boya / Vernik', 'grup' => 'Yanıcı sıvılar', 'mj_kg' => 32.0, 'birim' => 'litre', 'birim_kutle' => 0.95, 'kaynak' => 'EN 1991-1-2'],
            'madeni_yag' => ['ad' => 'Madeni / Hidrolik / Kesme Yağı', 'grup' => 'Yanıcı sıvılar', 'mj_kg' => 42.0, 'birim' => 'litre', 'birim_kutle' => 0.88, 'kaynak' => 'EN 1991-1-2'],

            // Kauçuk & Özel
            'kaucuk' => ['ad' => 'Lastik / Kauçuk', 'grup' => 'Kauçuk', 'mj_kg' => 30.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'asfalt' => ['ad' => 'Asfalt / Bitüm Membran', 'grup' => 'Özel', 'mj_kg' => 40.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'komur' => ['ad' => 'Kömür / Kok', 'grup' => 'Özel', 'mj_kg' => 30.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'lpg' => ['ad' => 'LPG / Propan Gazı', 'grup' => 'Yanıcı sıvılar', 'mj_kg' => 46.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
            'saman' => ['ad' => 'Saman / Kuru Organik Atık', 'grup' => 'Özel', 'mj_kg' => 20.0, 'birim' => 'kg', 'birim_kutle' => 1.0, 'kaynak' => 'JRC 2014 Tablo 1.4.1'],
        ];
    }

    /**
     * 25 hazır nesne — adetle hızlı giriş için yaklaşık birim kütle ve kalorifik değerler.
     *
     * @return array<string, array{ad: string, grup: string, birim: string, birim_kutle: float, mj_kg: float, mekanlar: array<int, string>}>
     */
    public static function hazirNesneler(): array
    {
        return [
            'ahsap_palet' => ['ad' => 'Ahşap Palet (Euro)', 'grup' => 'Ahşap ürünler', 'birim' => 'adet', 'birim_kutle' => 25.0, 'mj_kg' => 17.5, 'mekanlar' => ['depo', 'lojistik', 'uretim', 'kimyasal']],
            'plastik_palet' => ['ad' => 'Plastik Palet (PE/PP)', 'grup' => 'Plastikler', 'birim' => 'adet', 'birim_kutle' => 15.0, 'mj_kg' => 40.0, 'mekanlar' => ['depo', 'lojistik', 'uretim']],
            'a4_paket' => ['ad' => 'A4 Kâğıt Paketi (500 syf)', 'grup' => 'Kâğıt ve karton', 'birim' => 'adet', 'birim_kutle' => 2.5, 'mj_kg' => 20.0, 'mekanlar' => ['ofis', 'arsiv', 'okul']],
            'a4_koli' => ['ad' => 'A4 Kâğıt Kolisi (5 paket)', 'grup' => 'Kâğıt ve karton', 'birim' => 'adet', 'birim_kutle' => 12.5, 'mj_kg' => 20.0, 'mekanlar' => ['ofis', 'depo', 'arsiv']],
            'arsiv_klasor' => ['ad' => 'Dolu Arşiv Klasörü', 'grup' => 'Kâğıt ve karton', 'birim' => 'adet', 'birim_kutle' => 3.0, 'mj_kg' => 20.0, 'mekanlar' => ['ofis', 'arsiv', 'hastane', 'okul']],
            'arsiv_kutusu' => ['ad' => 'Dolu Arşiv Kutusu', 'grup' => 'Kâğıt ve karton', 'birim' => 'adet', 'birim_kutle' => 10.0, 'mj_kg' => 20.0, 'mekanlar' => ['arsiv', 'depo', 'ofis']],
            'bos_koli' => ['ad' => 'Boş Karton Koli', 'grup' => 'Kâğıt ve karton', 'birim' => 'adet', 'birim_kutle' => 0.6, 'mj_kg' => 20.0, 'mekanlar' => ['depo', 'lojistik', 'magaza']],
            'ahsap_masa' => ['ad' => 'Ahşap Çalışma Masası', 'grup' => 'Mobilya', 'birim' => 'adet', 'birim_kutle' => 30.0, 'mj_kg' => 17.5, 'mekanlar' => ['ofis', 'okul', 'otel', 'hastane']],
            'ahsap_dolap' => ['ad' => 'Ahşap Dolap', 'grup' => 'Mobilya', 'birim' => 'adet', 'birim_kutle' => 50.0, 'mj_kg' => 17.5, 'mekanlar' => ['ofis', 'arsiv', 'otel', 'hastane']],
            'ahsap_sandalye' => ['ad' => 'Ahşap Sandalye', 'grup' => 'Mobilya', 'birim' => 'adet', 'birim_kutle' => 6.0, 'mj_kg' => 17.5, 'mekanlar' => ['ofis', 'okul', 'otel']],
            'ahsap_kapi' => ['ad' => 'Ahşap Kapı', 'grup' => 'Ahşap ürünler', 'birim' => 'adet', 'birim_kutle' => 25.0, 'mj_kg' => 17.5, 'mekanlar' => ['ofis', 'otel', 'hastane', 'okul']],
            'ofis_koltugu' => ['ad' => 'Ofis Koltuğu (Sünger/Plastik)', 'grup' => 'Mobilya', 'birim' => 'adet', 'birim_kutle' => 10.0, 'mj_kg' => 25.0, 'mekanlar' => ['ofis', 'hastane']],
            'kanepe' => ['ad' => 'Kanepe / Bekleme Koltuğu', 'grup' => 'Mobilya', 'birim' => 'adet', 'birim_kutle' => 30.0, 'mj_kg' => 25.0, 'mekanlar' => ['ofis', 'otel', 'hastane']],
            'yatak' => ['ad' => 'Yatak (Sünger / Yaylı)', 'grup' => 'Mobilya', 'birim' => 'adet', 'birim_kutle' => 15.0, 'mj_kg' => 25.0, 'mekanlar' => ['otel', 'hastane']],
            'bilgisayar' => ['ad' => 'Bilgisayar + Monitör Seti', 'grup' => 'Plastikler', 'birim' => 'adet', 'birim_kutle' => 4.0, 'mj_kg' => 35.0, 'mekanlar' => ['ofis', 'okul', 'hastane', 'magaza']],
            'plastik_kasa' => ['ad' => 'Plastik Kasa / Kutu', 'grup' => 'Plastikler', 'birim' => 'adet', 'birim_kutle' => 1.8, 'mj_kg' => 40.0, 'mekanlar' => ['depo', 'lojistik', 'uretim', 'magaza']],
            'strec_rulo' => ['ad' => 'Streç Film Rulosu', 'grup' => 'Plastikler', 'birim' => 'adet', 'birim_kutle' => 2.5, 'mj_kg' => 40.0, 'mekanlar' => ['depo', 'lojistik', 'uretim']],
            'cop_konteyner' => ['ad' => 'Plastik Çöp Konteyneri (240 L)', 'grup' => 'Plastikler', 'birim' => 'adet', 'birim_kutle' => 10.0, 'mj_kg' => 40.0, 'mekanlar' => ['depo', 'uretim', 'tesisat']],
            'oto_lastik' => ['ad' => 'Otomobil Lastiği', 'grup' => 'Kauçuk', 'birim' => 'adet', 'birim_kutle' => 9.0, 'mj_kg' => 30.0, 'mekanlar' => ['depo', 'uretim', 'lojistik']],
            'kamyon_lastik' => ['ad' => 'Kamyon / Forklift Lastiği', 'grup' => 'Kauçuk', 'birim' => 'adet', 'birim_kutle' => 55.0, 'mj_kg' => 30.0, 'mekanlar' => ['depo', 'lojistik', 'uretim']],
            'perde' => ['ad' => 'Kumaş Perde', 'grup' => 'Tekstil', 'birim' => 'adet', 'birim_kutle' => 2.0, 'mj_kg' => 20.0, 'mekanlar' => ['ofis', 'otel', 'okul', 'hastane']],
            'is_kiyafeti' => ['ad' => 'Askıda Giysi / İş Elbisesi', 'grup' => 'Tekstil', 'birim' => 'adet', 'birim_kutle' => 0.9, 'mj_kg' => 20.0, 'mekanlar' => ['magaza', 'uretim', 'otel']],
            'varil_200l' => ['ad' => '200 L Yanıcı Sıvı / Yağ Varili', 'grup' => 'Yanıcı sıvılar', 'birim' => 'adet', 'birim_kutle' => 170.0, 'mj_kg' => 42.0, 'mekanlar' => ['kimyasal', 'uretim', 'depo', 'tesisat']],
            'boya_teneke' => ['ad' => '20 L Boya / Tiner Tenekesi', 'grup' => 'Yanıcı sıvılar', 'birim' => 'adet', 'birim_kutle' => 18.0, 'mj_kg' => 36.0, 'mekanlar' => ['kimyasal', 'uretim']],
            'lpg_tupu' => ['ad' => '12 kg LPG Tüpü', 'grup' => 'Yanıcı sıvılar', 'birim' => 'adet', 'birim_kutle' => 12.0, 'mj_kg' => 46.0, 'mekanlar' => ['tesisat', 'uretim', 'kimyasal']],
        ];
    }

    /**
     * 11 mekan türü ve JRC 2014 Tablo 1.4.2 referans ortalamaları.
     *
     * @return array<string, array{ad: string, ort_mj_m2: int, min: int, max: int}>
     */
    public static function mekanTurleri(): array
    {
        return [
            'ofis' => ['ad' => 'Ofis / Büro', 'ort_mj_m2' => 420, 'min' => 347, 'max' => 511],
            'depo' => ['ad' => 'Ambalaj / Malzeme Deposu', 'ort_mj_m2' => 1180, 'min' => 800, 'max' => 1800],
            'arsiv' => ['ad' => 'Arşiv / Kütüphane', 'ort_mj_m2' => 1500, 'min' => 1200, 'max' => 1824],
            'uretim' => ['ad' => 'Üretim / Atölye', 'ort_mj_m2' => 600, 'min' => 300, 'max' => 1200],
            'kimyasal' => ['ad' => 'Kimyasal / Boyahane', 'ort_mj_m2' => 1200, 'min' => 600, 'max' => 2400],
            'lojistik' => ['ad' => 'Lojistik / Yüksek Raflı Depo', 'ort_mj_m2' => 1400, 'min' => 900, 'max' => 2200],
            'magaza' => ['ad' => 'Mağaza / Alışveriş Alanı', 'ort_mj_m2' => 600, 'min' => 480, 'max' => 730],
            'okul' => ['ad' => 'Okul / Eğitim Sınıfı', 'ort_mj_m2' => 285, 'min' => 235, 'max' => 347],
            'hastane' => ['ad' => 'Hastane / Sağlık Odası', 'ort_mj_m2' => 230, 'min' => 190, 'max' => 280],
            'otel' => ['ad' => 'Otel / Konaklama Odası', 'ort_mj_m2' => 310, 'min' => 255, 'max' => 377],
            'tesisat' => ['ad' => 'Kazan / Jeneratör / Tesisat', 'ort_mj_m2' => 500, 'min' => 250, 'max' => 1100],
        ];
    }

    /**
     * JRC 2014 Tablo 1.4.2 karşılaştırma bantları (9 standart yapı türü).
     *
     * @return array<int, array{ad: string, ort: int, ust: int}>
     */
    public static function jrcReferanslari(): array
    {
        return [
            ['ad' => 'Kütüphane / Arşiv', 'ort' => 1500, 'ust' => 1824],
            ['ad' => 'Konut', 'ort' => 780, 'ust' => 948],
            ['ad' => 'Alışveriş Merkezi', 'ort' => 600, 'ust' => 730],
            ['ad' => 'Ofis', 'ort' => 420, 'ust' => 511],
            ['ad' => 'Otel Odası', 'ort' => 310, 'ust' => 377],
            ['ad' => 'Sinema / Salon', 'ort' => 300, 'ust' => 365],
            ['ad' => 'Okul Sınıfı', 'ort' => 285, 'ust' => 347],
            ['ad' => 'Hastane Odası', 'ort' => 230, 'ust' => 280],
            ['ad' => 'Ulaşım / Hol', 'ort' => 100, 'ust' => 122],
        ];
    }

    /**
     * Tek tıkla yüklenebilen 3 mahalli gerçekçi örnek senaryo.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function ornekSenaryo(): array
    {
        return [
            [
                'ad' => 'Ambalaj Deposu',
                'mekan_turu' => 'depo',
                'kat' => 'Zemin Kat',
                'alan_m2' => 180.0,
                'kalemler' => [
                    ['ad' => 'Ahşap Palet (Euro)', 'grup' => 'Ahşap ürünler', 'miktar' => 120, 'azami_miktar' => 200, 'birim' => 'adet', 'birim_kutle' => 25.0, 'mj_kg' => 17.5],
                    ['ad' => 'Karton / Oluklu Mukavva', 'grup' => 'Kâğıt ve karton', 'miktar' => 4500, 'azami_miktar' => 7500, 'birim' => 'kg', 'birim_kutle' => 1.0, 'mj_kg' => 20.0],
                    ['ad' => 'Streç Film Rulosu', 'grup' => 'Plastikler', 'miktar' => 180, 'azami_miktar' => 300, 'birim' => 'adet', 'birim_kutle' => 2.5, 'mj_kg' => 40.0],
                    ['ad' => 'Plastik Palet (PE/PP)', 'grup' => 'Plastikler', 'miktar' => 140, 'azami_miktar' => 220, 'birim' => 'adet', 'birim_kutle' => 15.0, 'mj_kg' => 40.0],
                ],
            ],
            [
                'ad' => 'Açık Ofis',
                'mekan_turu' => 'ofis',
                'kat' => '1. Kat',
                'alan_m2' => 240.0,
                'kalemler' => [
                    ['ad' => 'Ahşap Çalışma Masası', 'grup' => 'Mobilya', 'miktar' => 24, 'azami_miktar' => null, 'birim' => 'adet', 'birim_kutle' => 30.0, 'mj_kg' => 17.5],
                    ['ad' => 'Ofis Koltuğu (Sünger/Plastik)', 'grup' => 'Mobilya', 'miktar' => 24, 'azami_miktar' => null, 'birim' => 'adet', 'birim_kutle' => 10.0, 'mj_kg' => 25.0],
                    ['ad' => 'Ahşap Dolap', 'grup' => 'Mobilya', 'miktar' => 16, 'azami_miktar' => null, 'birim' => 'adet', 'birim_kutle' => 50.0, 'mj_kg' => 17.5],
                    ['ad' => 'Dolu Arşiv Klasörü', 'grup' => 'Kâğıt ve karton', 'miktar' => 320, 'azami_miktar' => null, 'birim' => 'adet', 'birim_kutle' => 3.0, 'mj_kg' => 20.0],
                    ['ad' => 'Bilgisayar + Monitör Seti', 'grup' => 'Plastikler', 'miktar' => 24, 'azami_miktar' => null, 'birim' => 'adet', 'birim_kutle' => 4.0, 'mj_kg' => 35.0],
                ],
            ],
            [
                'ad' => 'Arşiv Odası',
                'mekan_turu' => 'arsiv',
                'kat' => 'Bodrum Kat',
                'alan_m2' => 60.0,
                'kalemler' => [
                    ['ad' => 'Dolu Arşiv Kutusu', 'grup' => 'Kâğıt ve karton', 'miktar' => 420, 'azami_miktar' => 500, 'birim' => 'adet', 'birim_kutle' => 10.0, 'mj_kg' => 20.0],
                    ['ad' => 'Ahşap Dolap', 'grup' => 'Mobilya', 'miktar' => 12, 'azami_miktar' => null, 'birim' => 'adet', 'birim_kutle' => 50.0, 'mj_kg' => 17.5],
                ],
            ],
        ];
    }

    /**
     * Bir mahal/kompartıman için tam kalorifik yangın yükü hesabını yapar.
     *
     * @param  array<string, mixed>  $mahal
     * @return array<string, mixed>
     */
    public static function mahalHesapla(array $mahal): array
    {
        $alan = max(0.0, (float) ($mahal['alan_m2'] ?? 0));
        $mekanTuru = (string) ($mahal['mekan_turu'] ?? 'uretim');
        $mekanBilgi = self::mekanTurleri()[$mekanTuru] ?? self::mekanTurleri()['uretim'];

        $toplamKutle = 0.0;
        $toplamMj = 0.0;
        $pikMj = 0.0;
        $pikVar = false;
        $kalemSonuc = [];
        $grupMj = [];

        foreach ((array) ($mahal['kalemler'] ?? []) as $idx => $k) {
            $miktar = max(0.0, (float) ($k['miktar'] ?? 0));
            $birim = (string) ($k['birim'] ?? 'kg');
            $birimKutle = max(0.001, (float) ($k['birim_kutle'] ?? 1.0));
            $mjKg = max(0.0, (float) ($k['mj_kg'] ?? 20.0));
            $grup = (string) ($k['grup'] ?? 'Özel');

            $kutleKg = self::kutleKg($miktar, $birim, $birimKutle);
            $enerjiMj = $kutleKg * $mjKg;

            $azamiMiktar = isset($k['azami_miktar']) && $k['azami_miktar'] !== '' && $k['azami_miktar'] !== null
                ? max($miktar, (float) $k['azami_miktar'])
                : null;
            if ($azamiMiktar !== null && $azamiMiktar > $miktar) {
                $pikVar = true;
                $pikEnerji = self::kutleKg($azamiMiktar, $birim, $birimKutle) * $mjKg;
            } else {
                $pikEnerji = $enerjiMj;
            }

            $toplamKutle += $kutleKg;
            $toplamMj += $enerjiMj;
            $pikMj += $pikEnerji;
            $grupMj[$grup] = ($grupMj[$grup] ?? 0.0) + $enerjiMj;

            $kalemSonuc[] = [
                'index' => $idx,
                'ad' => (string) ($k['ad'] ?? 'Madde'),
                'grup' => $grup,
                'miktar' => $miktar,
                'azami_miktar' => $azamiMiktar,
                'birim' => $birim,
                'birim_kutle' => $birimKutle,
                'mj_kg' => $mjKg,
                'kutle_kg' => round($kutleKg, 2),
                'enerji_mj' => round($enerjiMj, 1),
                'pay_yuzde' => 0.0,
            ];
        }

        foreach ($kalemSonuc as &$ks) {
            $ks['pay_yuzde'] = $toplamMj > 0 ? round(($ks['enerji_mj'] / $toplamMj) * 100, 1) : 0.0;
        }
        unset($ks);

        $katkiSirali = $kalemSonuc;
        usort($katkiSirali, fn ($a, $b) => $b['enerji_mj'] <=> $a['enerji_mj']);

        $yogunluk = $alan > 0 ? $toplamMj / $alan : 0.0;
        $pikYogunluk = $alan > 0 && $pikVar ? $pikMj / $alan : null;
        $tasarimQfd = $yogunluk * self::YANMA_FAKTORU;
        $odunEsdegeri = $yogunluk / self::ODUN_KALORIFIK;

        $grupDagilimi = [];
        arsort($grupMj);
        foreach ($grupMj as $g => $mj) {
            $grupDagilimi[$g] = [
                'mj' => round($mj, 1),
                'pay' => $toplamMj > 0 ? round(($mj / $toplamMj) * 100, 1) : 0.0,
            ];
        }

        $seviye = match (true) {
            $yogunluk >= 1200 => 'cok_yuksek',
            $yogunluk >= 600 => 'yuksek',
            $yogunluk >= 300 => 'orta',
            default => 'dusuk',
        };

        $referansOran = $mekanBilgi['ort_mj_m2'] > 0 ? round(($yogunluk / $mekanBilgi['ort_mj_m2']) * 100) : 0;

        $sonuc = [
            'ad' => (string) ($mahal['ad'] ?? 'Mahal'),
            'kat' => (string) ($mahal['kat'] ?? ''),
            'mekan_turu' => $mekanTuru,
            'mekan_etiket' => $mekanBilgi['ad'],
            'referans_ort_mj_m2' => $mekanBilgi['ort_mj_m2'],
            'referans_oran_yuzde' => $referansOran,
            'alan_m2' => round($alan, 2),
            'toplam_kutle_kg' => round($toplamKutle, 1),
            'toplam_mj' => round($toplamMj, 1),
            'yogunluk_mj_m2' => round($yogunluk, 1),
            'tasarim_qfd_mj_m2' => round($tasarimQfd, 1),
            'odun_esdegeri_kg_m2' => round($odunEsdegeri, 1),
            'pik_yogunluk_mj_m2' => $pikYogunluk !== null ? round($pikYogunluk, 1) : null,
            'seviye' => $seviye,
            'kalemler' => $kalemSonuc,
            'katki_sirali' => $katkiSirali,
            'grup_dagilimi' => $grupDagilimi,
        ];

        $sonuc['oneriler'] = self::onerilerUret($sonuc);

        return $sonuc;
    }

    /**
     * Tüm mahalleri birlikte hesaplayıp tesis genel özetini çıkarır.
     *
     * @param  array<int, array<string, mixed>>  $mahaller
     * @return array<string, mixed>
     */
    public static function tumAnaliz(array $mahaller): array
    {
        $hesaplananlar = [];
        $toplamAlan = 0.0;
        $toplamMj = 0.0;
        $enYuksekMahal = null;
        $tumOneriler = [];

        foreach ($mahaller as $m) {
            $h = self::mahalHesapla($m);
            $hesaplananlar[] = $h;
            $toplamAlan += $h['alan_m2'];
            $toplamMj += $h['toplam_mj'];
            if ($enYuksekMahal === null || $h['yogunluk_mj_m2'] > $enYuksekMahal['yogunluk_mj_m2']) {
                $enYuksekMahal = $h;
            }
            foreach ($h['oneriler'] as $o) {
                $tumOneriler[] = $o + ['mahal' => $h['ad']];
            }
        }

        $ortYogunluk = $toplamAlan > 0 ? round($toplamMj / $toplamAlan, 1) : 0.0;

        return [
            'mahal_sayisi' => count($hesaplananlar),
            'toplam_alan_m2' => round($toplamAlan, 2),
            'toplam_mj' => round($toplamMj, 1),
            'ortalama_yogunluk_mj_m2' => $ortYogunluk,
            'ortalama_odun_esdegeri' => round($ortYogunluk / self::ODUN_KALORIFIK, 1),
            'en_yuksek_mahal' => $enYuksekMahal ? [
                'ad' => $enYuksekMahal['ad'],
                'yogunluk_mj_m2' => $enYuksekMahal['yogunluk_mj_m2'],
                'odun_esdegeri_kg_m2' => $enYuksekMahal['odun_esdegeri_kg_m2'],
            ] : null,
            'mahaller' => $hesaplananlar,
            'oneriler' => $tumOneriler,
        ];
    }

    /**
     * "Azaltırsam Ne Olur?" (What-If) simülasyonu — en çok yük oluşturan kalemi %X azaltınca yeni yoğunluk.
     *
     * @param  array<string, mixed>  $mahalSonuc  mahalHesapla() çıktısı
     * @return array{kalem_ad: string, azaltim_yuzde: int, yeni_yogunluk: float, yeni_odun: float, dusus_yuzde: float, tasarruf_mj: float}|null
     */
    public static function whatIfHesapla(array $mahalSonuc, int $azaltimYuzde = 30): ?array
    {
        $enBuyuk = $mahalSonuc['katki_sirali'][0] ?? null;
        if (! $enBuyuk || ($mahalSonuc['alan_m2'] ?? 0) <= 0 || ($mahalSonuc['toplam_mj'] ?? 0) <= 0) {
            return null;
        }

        $yuzde = max(0, min(100, $azaltimYuzde));
        $tasarruf = $enBuyuk['enerji_mj'] * ($yuzde / 100.0);
        $yeniToplam = max(0.0, $mahalSonuc['toplam_mj'] - $tasarruf);
        $yeniYog = $yeniToplam / $mahalSonuc['alan_m2'];
        $dusus = ($tasarruf / $mahalSonuc['toplam_mj']) * 100.0;

        return [
            'kalem_ad' => $enBuyuk['ad'],
            'azaltim_yuzde' => $yuzde,
            'yeni_yogunluk' => round($yeniYog, 1),
            'yeni_odun' => round($yeniYog / self::ODUN_KALORIFIK, 1),
            'dusus_yuzde' => round($dusus, 1),
            'tasarruf_mj' => round($tasarruf, 1),
        ];
    }

    /**
     * Malzeme bileşimi ve yoğunluğa göre akıllı BYKHY + mühendislik önerileri üretir.
     *
     * @param  array<string, mixed>  $h
     * @return array<int, array{oncelik: 'yuksek'|'orta', baslik: string, madde: string}>
     */
    public static function onerilerUret(array $h): array
    {
        $oneriler = [];
        $ad = $h['ad'];
        $yog = (float) $h['yogunluk_mj_m2'];
        $pik = $h['pik_yogunluk_mj_m2'];
        $gruplar = $h['grup_dagilimi'] ?? [];

        if ($yog <= 0) {
            return [];
        }

        if ($yog >= 1000) {
            $oneriler[] = [
                'oncelik' => 'yuksek',
                'baslik' => 'Yüksek Yangın Yükü — Kompartımantasyon & Sprinkler',
                'madde' => "[Yangın Yükü — {$ad}] Hesaplanan yoğunluk {$yog} MJ/m² ({$h['odun_esdegeri_kg_m2']} kg/m² kuru odun eşdeğeri). Yangın kompartımantasyonu (EI 60–120), otomatik yağmurlama (sprinkler — BYKHY Md.96), duman tahliye ve 50 kg tekerlekli YSC (Md.99/3) değerlendirilmelidir.",
            ];
        } elseif ($yog >= 600) {
            $oneriler[] = [
                'oncelik' => 'orta',
                'baslik' => 'Orta-Yüksek Yangın Yükü — Stok ve Kaçış Kontrolü',
                'madde' => "[Yangın Yükü — {$ad}] Yoğunluk {$yog} MJ/m² düzeyindedir. İstif yüksekliği tavan/sprinkler mesafesine göre sınırlandırılmalı, kaçış koridorları ve yangın dolabı önleri kesinlikle boş tutulmalıdır.",
            ];
        }

        $siviPay = (float) ($gruplar['Yanıcı sıvılar']['pay'] ?? 0);
        if ($siviPay > 0) {
            $oneriler[] = [
                'oncelik' => 'yuksek',
                'baslik' => 'Yanıcı Sıvı / Parlayıcı Depolama Önlemi',
                'madde' => "[Yangın Yükü — {$ad}] Yanıcı sıvılar toplam yükün %{$siviPay}'ini oluşturmaktadır. EN 14470-1 yangına dayanıklı dolap, döküntü tavası, statik topraklama, exproof aydınlatma ve köpüklü/CO₂ söndürücü sağlanmalıdır.",
            ];
        }

        $plastikPay = (float) ($gruplar['Plastikler']['pay'] ?? 0) + (float) ($gruplar['Kauçuk']['pay'] ?? 0);
        if ($plastikPay >= 30) {
            $oneriler[] = [
                'oncelik' => 'yuksek',
                'baslik' => 'Yüksek Plastik / Kauçuk Payı — Toksik Duman Riski',
                'madde' => "[Yangın Yükü — {$ad}] Plastik/kauçuk payı %{$plastikPay} seviyesindedir. Yangın anında hızlı ısı yayılımı ve yoğun toksik duman oluşacağından erken algılama (duman/ışın dedektörü) ve mekanik duman tahliyesi zorunludur.",
            ];
        }

        $kagitPay = (float) ($gruplar['Kâğıt ve karton']['pay'] ?? 0);
        if ($kagitPay >= 40) {
            $oneriler[] = [
                'oncelik' => 'orta',
                'baslik' => 'Yüksek Kâğıt / Karton Yükü — Tutuşma Kontrolü',
                'madde' => "[Yangın Yükü — {$ad}] Kâğıt/karton payı %{$kagitPay} düzeyindedir. Elektrik panoları ve ısı kaynakları çevresinde en az 1 m yanmaz tampon mesafe bırakılmalı, boş kartonlar vardiya sonunda tahliye edilmelidir.",
            ];
        }

        if ($pik !== null && $pik > $yog * 1.25) {
            $oneriler[] = [
                'oncelik' => 'yuksek',
                'baslik' => 'Azami Stok (Pik) Uyarısı',
                'madde' => "[Yangın Yükü — {$ad}] Azami stokta yangın yükü yoğunluğu {$yog} MJ/m²'den {$pik} MJ/m²'ye çıkmaktadır. Söndürme kapasitesi ve depo yerleşimi azami stok senaryosuna göre planlanmalıdır.",
            ];
        }

        return $oneriler;
    }

    /**
     * MEHSE Kimyasal Envanterindeki (KimyasalUrun) yanıcı/parlayıcı ürünleri yangın yükü kalemine dönüştürür.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function firmaKimyasallarindanCek(Firma $firma): array
    {
        $urunler = $firma->kimyasalUrunler()->where('aktif', true)->get();
        $kalemler = [];

        foreach ($urunler as $u) {
            /** @var KimyasalUrun $u */
            $ghs = $u->ghsKodlari();
            $adKucuk = mb_strtolower((string) $u->urun_adi, 'UTF-8');
            $yaniciMi = in_array('ghs02', $ghs, true)
                || in_array('ghs01', $ghs, true)
                || preg_match('/tiner|solvent|boya|benzin|motorin|dizel|alkol|etanol|aseton|lpg|yağ|yag|vernik|tutkal|gaz/u', $adKucuk);

            if (! $yaniciMi) {
                continue;
            }

            [$miktar, $birim] = self::miktarCoz((string) $u->miktar, (string) $u->fiziksel_hal);
            $mjKg = match (true) {
                str_contains($adKucuk, 'benzin') || str_contains($adKucuk, 'motorin') || str_contains($adKucuk, 'dizel') => 45.0,
                str_contains($adKucuk, 'lpg') || str_contains($adKucuk, 'propan') => 46.0,
                str_contains($adKucuk, 'tiner') || str_contains($adKucuk, 'solvent') || str_contains($adKucuk, 'toluen') => 40.0,
                str_contains($adKucuk, 'yağ') || str_contains($adKucuk, 'yag') => 42.0,
                str_contains($adKucuk, 'alkol') || str_contains($adKucuk, 'etanol') || str_contains($adKucuk, 'aseton') => 30.0,
                default => 35.0,
            };

            $kalemler[] = [
                'ad' => $u->urun_adi.' (Kimyasal Envanter)',
                'grup' => 'Yanıcı sıvılar',
                'miktar' => $miktar,
                'azami_miktar' => null,
                'birim' => $birim,
                'birim_kutle' => $birim === 'litre' ? 0.85 : 1.0,
                'mj_kg' => $mjKg,
            ];
        }

        return $kalemler;
    }

    /** Birim + miktar → kg kütlesi. */
    public static function kutleKg(float $miktar, string $birim, float $birimKutle = 1.0): float
    {
        return match ($birim) {
            'g' => $miktar / 1000.0,
            'ton' => $miktar * 1000.0,
            'adet', 'litre' => $miktar * $birimKutle,
            default => $miktar,
        };
    }

    /** Serbest miktar metnini ("200 L / ay", "50 kg") sayı + birime ayırır. */
    private static function miktarCoz(string $ham, string $fizikselHal): array
    {
        $varsBirim = $fizikselHal === 'sivi' ? 'litre' : 'kg';
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(kg|g|ton|lt|l|litre|adet)?/iu', $ham, $m)) {
            $sayi = (float) str_replace(',', '.', $m[1]);
            $b = mb_strtolower($m[2] ?? '', 'UTF-8');
            $birim = match ($b) {
                'l', 'lt', 'litre' => 'litre',
                'ton' => 'ton',
                'g' => 'g',
                'adet' => 'adet',
                'kg' => 'kg',
                default => $varsBirim,
            };

            return [max(1.0, $sayi), $birim];
        }

        return [20.0, $varsBirim];
    }
}
