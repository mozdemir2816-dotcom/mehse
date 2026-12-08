<x-filament-panels::page>
    <div style="max-width:520px;margin:0 auto">
        @if ($this->zorunluMu())
            <div style="margin-bottom:1rem;padding:.85rem 1rem;border-radius:.75rem;background:#FEF3C7;border:1px solid #FCD34D;color:#92400E;font-size:.84rem;line-height:1.45">
                <strong>Güvenlik ve Hukuki İspat Zorunluluğu:</strong>
                İlk girişinizde yalnızca sizin bileceğiniz kişisel şifrenizi belirlemeniz gerekmektedir. Şifrenizi kaydettiğinizde geçici şifre sistemden kalıcı olarak silinir; İSG uzmanınız dahil kimse şifrenizi göremez.
            </div>
        @endif

        <x-filament::section icon="heroicon-o-lock-closed" icon-color="primary">
            <x-slot name="heading">{{ $this->zorunluMu() ? 'Kendi Şifrenizi Belirleyin' : 'Şifrenizi Güncelleyin' }}</x-slot>

            <form wire:submit="kaydet" style="display:flex;flex-direction:column;gap:.85rem">
                @unless ($this->zorunluMu())
                    <div>
                        <label style="display:block;font-size:.82rem;font-weight:600;margin-bottom:.25rem">Mevcut Şifreniz</label>
                        <input type="password" wire:model="mevcutSifre" autocomplete="current-password"
                            style="width:100%;padding:.55rem .75rem;border:1px solid #CBD5E1;border-radius:.5rem;font-size:.86rem">
                        @error('mevcutSifre') <div style="color:#B91C1C;font-size:.76rem;margin-top:.2rem">{{ $message }}</div> @enderror
                    </div>
                @endunless

                <div>
                    <label style="display:block;font-size:.82rem;font-weight:600;margin-bottom:.25rem">Yeni Şifreniz (En az 8 karakter)</label>
                    <input type="password" wire:model="yeniSifre" autocomplete="new-password"
                        style="width:100%;padding:.55rem .75rem;border:1px solid #CBD5E1;border-radius:.5rem;font-size:.86rem">
                    @error('yeniSifre') <div style="color:#B91C1C;font-size:.76rem;margin-top:.2rem">{{ $message }}</div> @enderror
                </div>

                <div>
                    <label style="display:block;font-size:.82rem;font-weight:600;margin-bottom:.25rem">Yeni Şifre (Tekrar)</label>
                    <input type="password" wire:model="yeniSifreTekrar" autocomplete="new-password"
                        style="width:100%;padding:.55rem .75rem;border:1px solid #CBD5E1;border-radius:.5rem;font-size:.86rem">
                    @error('yeniSifreTekrar') <div style="color:#B91C1C;font-size:.76rem;margin-top:.2rem">{{ $message }}</div> @enderror
                </div>

                <div style="padding-top:.25rem">
                    <x-filament::button type="submit" color="primary" icon="heroicon-o-check-circle">
                        Kişisel Şifremi Kaydet
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>
    </div>
</x-filament-panels::page>
