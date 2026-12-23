/**
 * MEHSE İSG Saha — Çevrimdışı (Offline) Hızlı Saha Bulgusu Taslak Kuyruğu
 *
 * Sıfır harici bağımlılık, native IndexedDB (`mehse_offline_dof`).
 * - İnternet kesildiğinde (`navigator.onLine === false`) veya gönderimde ağ hatası oluştuğunda
 *   Hızlı Saha Bulgusu form verisini ve seçilen fotoğraf Blob'larını cihazda güvenle saklar.
 * - Bağlantı geri geldiğinde (`online` olayı) veya kullanıcı `#EA580C` vurgulu
 *   "Bekleyen X Taslağı Gönder" butonuna bastığında mevcut CSRF token ile
 *   `/mehse/saha-bulgulari/cevrimdisi-kaydet` ucuna tek tek gönderir.
 * - Yalnızca sunucudan `2xx` başarı dönen taslaklar IndexedDB'den silinir; hata verenler
 *   hata mesajıyla korunur ve tekrar denenebilir.
 */

const DB_ADI = 'mehse_offline_dof';
const DB_SURUM = 1;
const DEPO_ADI = 'taslaklar';

function dbAc() {
    return new Promise((resolve, reject) => {
        if (!('indexedDB' in window)) {
            reject(new Error('Tarayıcı IndexedDB desteklemiyor.'));
            return;
        }
        const istek = indexedDB.open(DB_ADI, DB_SURUM);
        istek.onupgradeneeded = (e) => {
            const db = e.target.result;
            if (!db.objectStoreNames.contains(DEPO_ADI)) {
                db.createObjectStore(DEPO_ADI, { keyPath: 'id', autoIncrement: true });
            }
        };
        istek.onsuccess = () => resolve(istek.result);
        istek.onerror = () => reject(istek.error || new Error('IndexedDB açılamadı.'));
    });
}

async function taslakEkle(kayit) {
    const db = await dbAc();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(DEPO_ADI, 'readwrite');
        const req = tx.objectStore(DEPO_ADI).add(kayit);
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
        tx.oncomplete = () => db.close();
    });
}

async function taslakGuncelle(kayit) {
    const db = await dbAc();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(DEPO_ADI, 'readwrite');
        const req = tx.objectStore(DEPO_ADI).put(kayit);
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
        tx.oncomplete = () => db.close();
    });
}

async function taslakSil(id) {
    const db = await dbAc();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(DEPO_ADI, 'readwrite');
        const req = tx.objectStore(DEPO_ADI).delete(id);
        req.onsuccess = () => resolve();
        req.onerror = () => reject(req.error);
        tx.oncomplete = () => db.close();
    });
}

async function taslaklariGetir() {
    const db = await dbAc();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(DEPO_ADI, 'readonly');
        const req = tx.objectStore(DEPO_ADI).getAll();
        req.onsuccess = () => resolve(req.result || []);
        req.onerror = () => reject(req.error);
        tx.oncomplete = () => db.close();
    });
}

function htmlKacis(metin) {
    return String(metin ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function csrfOku(kok) {
    return (
        kok?.dataset.csrf ||
        document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
        ''
    );
}

function formVerisiniOku(seciliDosyalar) {
    const firmaEl = document.querySelector('[data-offline-alan="firma_id"]');
    const uygunsuzlukEl = document.querySelector('[data-offline-alan="uygunsuzluk"]');
    const hizliNotEl = document.querySelector('[data-offline-alan="not"]');
    const bolumEl = document.querySelector('[data-offline-alan="bolum"]');
    const konumEl = document.querySelector('[data-offline-alan="gozlem_konumu"]');
    const olasilikEl = document.querySelector('[data-offline-alan="olasilik"]');
    const siddetEl = document.querySelector('[data-offline-alan="siddet"]');
    const oncelikEl = document.querySelector('[data-offline-alan="oncelik"]');
    const aksiyonEl = document.querySelector('[data-offline-alan="aksiyon"]');
    const sorumluEl = document.querySelector('[data-offline-alan="sorumlu"]');
    const terminEl = document.querySelector('[data-offline-alan="termin"]');

    const firmaId = firmaEl ? Number(firmaEl.value || 0) : 0;
    const firmaAd =
        firmaEl && firmaEl.selectedOptions && firmaEl.selectedOptions[0]
            ? firmaEl.selectedOptions[0].textContent.trim()
            : '';

    const uygunsuzluk = (uygunsuzlukEl?.value || '').trim();
    const hizliNot = (hizliNotEl?.value || '').trim();
    const metin = uygunsuzluk || hizliNot;

    const fotograflar = seciliDosyalar.slice(0, 5).map((dosya) => ({
        ad: dosya.name || 'saha-foto.jpg',
        tur: dosya.type || 'image/jpeg',
        blob: dosya,
    }));

    return {
        firma_id: firmaId,
        firma_ad: firmaAd,
        uygunsuzluk: metin,
        not: hizliNot,
        bolum: (bolumEl?.value || '').trim(),
        gozlem_konumu: (konumEl?.value || '').trim(),
        olasilik: Number(olasilikEl?.value || 3),
        siddet: Number(siddetEl?.value || 3),
        oncelik: (oncelikEl?.value || '').trim(),
        aksiyon: (aksiyonEl?.value || '').trim(),
        sorumlu: (sorumluEl?.value || '').trim(),
        termin: (terminEl?.value || '').trim(),
        fotograflar,
        olusturma_zamani: new Date().toISOString(),
        son_hata: null,
    };
}

function formuTemizle() {
    ['uygunsuzluk', 'not', 'gozlem_konumu', 'aksiyon', 'sorumlu', 'termin'].forEach((alan) => {
        const el = document.querySelector(`[data-offline-alan="${alan}"]`);
        if (el) {
            el.value = '';
            el.dispatchEvent(new Event('input', { bubbles: true }));
        }
    });
    const fotoInput = document.querySelector('[data-offline-foto]');
    if (fotoInput) fotoInput.value = '';
}

function tarihBicimle(iso) {
    try {
        return new Date(iso).toLocaleString('tr-TR', {
            day: '2-digit',
            month: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return iso || '';
    }
}

function baslat() {
    const kok = document.getElementById('mehse-offline-saha');
    if (!kok || kok.dataset.baslatildi === '1') return;
    kok.dataset.baslatildi = '1';

    const gonderUrl = kok.dataset.syncUrl;
    const durumNokta = kok.querySelector('[data-offline-nokta]');
    const durumMetin = kok.querySelector('[data-offline-metin]');
    const gonderBtn = kok.querySelector('[data-offline-gonder-btn]');
    const taslakKaydetBtn = kok.querySelector('[data-offline-taslak-btn]');
    const listeToggleBtn = kok.querySelector('[data-offline-liste-btn]');
    const listeKutu = kok.querySelector('[data-offline-liste]');
    const mesajKutu = kok.querySelector('[data-offline-mesaj]');

    let seciliDosyalar = [];
    let gonderiliyor = false;

    const mesajGoster = (metin, tur = 'bilgi') => {
        if (!mesajKutu) return;
        const stiller = {
            basari: { bg: '#ECFDF5', kenar: '#A7F3D0', renk: '#065F46' },
            uyari: { bg: '#FFF7ED', kenar: '#FDBA74', renk: '#9A3412' },
            hata: { bg: '#FEF2F2', kenar: '#FECACA', renk: '#991B1B' },
            bilgi: { bg: '#F8FAFC', kenar: '#CBD5E1', renk: '#334155' },
        };
        const s = stiller[tur] || stiller.bilgi;
        mesajKutu.style.display = 'block';
        mesajKutu.style.background = s.bg;
        mesajKutu.style.borderColor = s.kenar;
        mesajKutu.style.color = s.renk;
        mesajKutu.textContent = metin;
    };

    const fotoInput = document.querySelector('[data-offline-foto]');
    if (fotoInput) {
        fotoInput.addEventListener('change', (e) => {
            const yeni = Array.from(e.target.files || []);
            if (yeni.length > 0) {
                seciliDosyalar = [...seciliDosyalar, ...yeni].slice(0, 5);
            }
        });
    }

    const gorunumuGuncelle = async () => {
        let taslaklar = [];
        try {
            taslaklar = await taslaklariGetir();
        } catch {
            taslaklar = [];
        }

        const cevrimici = navigator.onLine !== false;
        const adet = taslaklar.length;

        if (durumNokta) {
            durumNokta.style.background = cevrimici ? '#059669' : '#EA580C';
        }
        if (durumMetin) {
            if (!cevrimici) {
                durumMetin.textContent =
                    adet > 0
                        ? `Çevrimdışı — ${adet} taslak bekliyor`
                        : 'Çevrimdışı — taslaklar cihazda saklanır';
            } else {
                durumMetin.textContent =
                    adet > 0 ? `Çevrimiçi — ${adet} taslak gönderime hazır` : 'Çevrimiçi';
            }
        }

        if (gonderBtn) {
            gonderBtn.hidden = !(cevrimici && adet > 0);
            gonderBtn.disabled = gonderiliyor;
            gonderBtn.textContent = gonderiliyor
                ? 'Taslaklar gönderiliyor…'
                : `Bekleyen ${adet} Taslağı Gönder`;
        }

        if (taslakKaydetBtn) {
            taslakKaydetBtn.hidden = cevrimici;
        }

        if (listeToggleBtn) {
            listeToggleBtn.hidden = adet === 0;
            listeToggleBtn.textContent = `Taslaklar (${adet})`;
        }

        if (listeKutu) {
            if (adet === 0) {
                listeKutu.hidden = true;
                listeKutu.innerHTML = '';
            } else {
                listeKutu.innerHTML = taslaklar
                    .map((t) => {
                        const fotoSayi = Array.isArray(t.fotograflar) ? t.fotograflar.length : 0;
                        const hataHtml = t.son_hata
                            ? `<div style="color:#DC2626;font-size:.73rem;margin-top:.2rem">⚠ ${htmlKacis(t.son_hata)}</div>`
                            : '';
                        return `
                            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.65rem;padding:.55rem .7rem;border:1px solid #E2E8F0;border-radius:.6rem;background:#FFFFFF">
                                <div style="min-width:0;flex:1">
                                    <div style="font-size:.75rem;color:#64748B;font-weight:600">
                                        ${htmlKacis(t.firma_ad || 'İşyeri #' + t.firma_id)} · ${htmlKacis(tarihBicimle(t.olusturma_zamani))} · 📷 ${fotoSayi}
                                    </div>
                                    <div style="font-size:.82rem;color:#0F172A;font-weight:600;margin-top:.15rem;word-break:break-word">
                                        ${htmlKacis(t.uygunsuzluk)}
                                    </div>
                                    ${hataHtml}
                                </div>
                                <button type="button" data-offline-sil="${t.id}"
                                    style="border:1px solid #CBD5E1;background:#FFFFFF;color:#64748B;border-radius:.45rem;padding:.25rem .5rem;font-size:.73rem;cursor:pointer;flex-shrink:0">
                                    Sil
                                </button>
                            </div>
                        `;
                    })
                    .join('');
            }
        }
    };

    const taslagiCihazaKaydet = async () => {
        const veri = formVerisiniOku(seciliDosyalar);
        if (!veri.firma_id) {
            mesajGoster('Çevrimdışı taslak için önce bir işyeri seçin.', 'uyari');
            return false;
        }
        if (!veri.uygunsuzluk || veri.uygunsuzluk.length < 5) {
            mesajGoster('Uygunsuzluk tanımı veya hızlı not en az 5 karakter olmalıdır.', 'uyari');
            return false;
        }
        try {
            await taslakEkle(veri);
            seciliDosyalar = [];
            formuTemizle();
            mesajGoster(
                'Bağlantı yok: bulgu ve fotoğraflar cihazdaki çevrimdışı kuyruğa kaydedildi. İnternet gelince tek tıkla veya otomatik gönderilecek.',
                'uyari',
            );
            await gorunumuGuncelle();
            return true;
        } catch (err) {
            mesajGoster('Çevrimdışı taslak kaydedilemedi: ' + (err?.message || 'Bilinmeyen hata'), 'hata');
            return false;
        }
    };

    const taslaklariGonder = async ({ otomatik = false } = {}) => {
        if (gonderiliyor || navigator.onLine === false || !gonderUrl) return;
        const taslaklar = await taslaklariGetir().catch(() => []);
        if (taslaklar.length === 0) {
            await gorunumuGuncelle();
            return;
        }

        gonderiliyor = true;
        await gorunumuGuncelle();

        let basarili = 0;
        let hatali = 0;

        for (const t of taslaklar) {
            const fd = new FormData();
            fd.append('firma_id', String(t.firma_id));
            fd.append('uygunsuzluk', t.uygunsuzluk || '');
            if (t.bolum) fd.append('bolum', t.bolum);
            if (t.gozlem_konumu) fd.append('gozlem_konumu', t.gozlem_konumu);
            if (t.olasilik) fd.append('olasilik', String(t.olasilik));
            if (t.siddet) fd.append('siddet', String(t.siddet));
            if (t.oncelik) fd.append('oncelik', t.oncelik);
            if (t.aksiyon) fd.append('aksiyon', t.aksiyon);
            if (t.sorumlu) fd.append('sorumlu', t.sorumlu);
            if (t.termin) fd.append('termin', t.termin);
            if (t.olusturma_zamani) fd.append('olusturma_zamani', t.olusturma_zamani);

            if (Array.isArray(t.fotograflar)) {
                t.fotograflar.forEach((f, idx) => {
                    if (f && f.blob instanceof Blob) {
                        fd.append('fotograflar[]', f.blob, f.ad || `cevrimdisi-${idx + 1}.jpg`);
                    }
                });
            }

            try {
                const yanit = await fetch(gonderUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfOku(kok),
                        Accept: 'application/json',
                    },
                    body: fd,
                    credentials: 'same-origin',
                });

                if (yanit.ok) {
                    await taslakSil(t.id);
                    basarili++;
                } else {
                    let hataMesaj = `Sunucu hatası (HTTP ${yanit.status})`;
                    try {
                        const j = await yanit.json();
                        if (j?.message) hataMesaj = j.message;
                    } catch {}
                    t.son_hata = hataMesaj;
                    await taslakGuncelle(t);
                    hatali++;
                }
            } catch {
                t.son_hata = 'Ağ bağlantısı kesildi — internet gelince tekrar denenecek.';
                await taslakGuncelle(t);
                hatali++;
                break;
            }
        }

        gonderiliyor = false;
        await gorunumuGuncelle();

        if (basarili > 0 && hatali === 0) {
            mesajGoster(`${basarili} adet çevrimdışı saha bulgusu başarıyla gönderildi.`, 'basari');
            if (window.Livewire) {
                window.Livewire.dispatch('$refresh');
            }
        } else if (basarili > 0 && hatali > 0) {
            mesajGoster(
                `${basarili} taslak gönderildi, ${hatali} taslak hata nedeniyle cihazda korundu.`,
                'uyari',
            );
            if (window.Livewire) {
                window.Livewire.dispatch('$refresh');
            }
        } else if (!otomatik && hatali > 0) {
            mesajGoster('Taslaklar gönderilemedi; verileriniz cihazda güvenle saklanıyor.', 'hata');
        }
    };

    // Çevrimdışıyken "Bulguyu Kaydet" tıklandığında Livewire ağ hatası yerine doğrudan IndexedDB'ye kaydet.
    document.addEventListener(
        'click',
        (e) => {
            const kaydetBtn = e.target?.closest?.('[data-offline-kaydet-tetik]');
            if (!kaydetBtn) return;
            if (navigator.onLine === false) {
                e.preventDefault();
                e.stopImmediatePropagation();
                taslagiCihazaKaydet();
            }
        },
        true,
    );

    if (taslakKaydetBtn) {
        taslakKaydetBtn.addEventListener('click', () => {
            taslagiCihazaKaydet();
        });
    }

    if (gonderBtn) {
        gonderBtn.addEventListener('click', () => {
            taslaklariGonder({ otomatik: false });
        });
    }

    if (listeToggleBtn && listeKutu) {
        listeToggleBtn.addEventListener('click', () => {
            listeKutu.hidden = !listeKutu.hidden;
        });
    }

    if (listeKutu) {
        listeKutu.addEventListener('click', async (e) => {
            const silBtn = e.target?.closest?.('[data-offline-sil]');
            if (!silBtn) return;
            const id = Number(silBtn.getAttribute('data-offline-sil'));
            if (id > 0) {
                await taslakSil(id);
                await gorunumuGuncelle();
            }
        });
    }

    window.addEventListener('online', () => {
        gorunumuGuncelle().then(() => taslaklariGonder({ otomatik: true }));
    });
    window.addEventListener('offline', () => {
        gorunumuGuncelle();
    });

    // Livewire ağ kesintisinde aktif taslağı kaybetme: çevrimdışıya geçerse kullanıcıyı bilgilendir.
    window.addEventListener('unhandledrejection', (e) => {
        if (navigator.onLine === false) {
            gorunumuGuncelle();
        }
    });

    gorunumuGuncelle();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', baslat);
} else {
    baslat();
}

document.addEventListener('livewire:navigated', baslat);

export { DB_ADI, DEPO_ADI, taslakEkle, taslaklariGetir, taslakSil };
