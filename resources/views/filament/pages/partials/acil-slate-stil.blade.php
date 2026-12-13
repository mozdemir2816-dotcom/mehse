{{-- Slate/beyaz kart görünümü + SaaS KPI & koyu mod uyumlu stiller (Acil Durum & Yangın + Eğitim Yönetim Merkezi) --}}
<div class="acil-merkez" hidden></div>
<style>
    html:not(.dark) .fi-page:has(.acil-merkez) .fi-page-content {
        background: var(--mt-yuzey-2, #f8fafc);
        border-radius: 1rem;
        padding: 1rem;
    }
    html:not(.dark) .fi-page:has(.acil-merkez) .fi-section {
        background: var(--mt-yuzey, #fff);
        border: 1px solid var(--mt-kenar, #e2e8f0);
        border-radius: 1rem;
        box-shadow: none;
        --tw-ring-shadow: 0 0 #0000;
    }
    html:not(.dark) .fi-page:has(.acil-merkez) .fi-section-header-heading { color: var(--mt-metin-koyu, #0f172a); }
    .acil-merkez-secenek { border-radius: .75rem !important; transition: background .15s, border-color .15s; }
    .acil-merkez-secenek:hover { border-color: var(--mt-metin-silik, #94a3b8) !important; }
    .acil-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(195px, 1fr)); gap: .7rem; margin-bottom: .65rem; }
    .acil-kpi { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .28); border-top: 3px solid var(--mehse-vurgu, #2563EB); border-radius: .85rem; padding: .75rem .95rem; box-shadow: 0 1px 2px rgb(15 23 42 / .04); }
    .acil-kpi.acil-kpi-kritik { border-top-color: var(--mt-tehlike, #dc2626); }
    .dark .acil-kpi { background: rgb(24 24 27 / .9); border-color: rgb(255 255 255 / .1); }
    .acil-kpi-lbl { font-size: .75rem; font-weight: 700; color: var(--mt-metin, #475569); text-transform: uppercase; letter-spacing: .03em; }
    .acil-kpi-val { font-size: 1.45rem; font-weight: 800; line-height: 1.2; margin-top: .2rem; color: var(--mt-metin-koyu, #0f172a); }
    .dark .acil-kpi-val { color: var(--mt-yuzey-2, #f8fafc); }
    .acil-kpi-sub { font-size: .75rem; color: var(--mt-metin-soluk, #64748b); margin-top: .18rem; }
    .acil-pill { display: inline-flex; align-items: center; gap: .25rem; padding: .2rem .6rem; border-radius: 9999px; font-size: .75rem; font-weight: 700; }
</style>
