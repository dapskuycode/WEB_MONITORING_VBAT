<x-layouts::auth :title="'Akun siswa dipakai di aplikasi VBAT Ponsel'">
    <div class="flex flex-col gap-6">
        <x-auth-header
            title="Akun siswa dipakai di aplikasi VBAT Ponsel"
            description="Panel web ini khusus admin, sponsor, dan instruktur. Silakan masuk melalui aplikasi VBAT Ponsel di ponsel Anda."
        />

        @php
            $playStoreUrl = config('services.vbat_app.play_store_url');
            $appStoreUrl = config('services.vbat_app.app_store_url');
        @endphp

        @if ($playStoreUrl || $appStoreUrl)
            <div class="flex flex-col gap-3">
                @if ($playStoreUrl)
                    <flux:button :href="$playStoreUrl" target="_blank" rel="noopener" class="w-full">
                        Unduh di Play Store
                    </flux:button>
                @endif
                @if ($appStoreUrl)
                    <flux:button :href="$appStoreUrl" target="_blank" rel="noopener" class="w-full">
                        Unduh di App Store
                    </flux:button>
                @endif
            </div>
        @endif

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <flux:button variant="primary" type="submit" class="w-full" data-test="logout-button">
                Keluar
            </flux:button>
        </form>
    </div>
</x-layouts::auth>
