<div class="flex flex-col gap-6 py-2">
    @if(auth()->user()?->isSponsor())
        {{-- SPONSOR MENU --}}
        <div>
            <p x-show="sidebarOpen" x-transition.opacity class="px-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-zinc-500 mb-2 truncate">
                Portal Mitra Sponsor
            </p>
            <div class="flex flex-col gap-1">
                <a 
                    href="{{ route('sponsor.dashboard') }}" 
                    wire:navigate 
                    class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors {{ request()->routeIs('sponsor.dashboard') ? 'bg-[#EBF3FE] text-[#1a68f0] dark:bg-blue-950/50 dark:text-blue-400' : 'text-slate-800 dark:text-zinc-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-zinc-800' }}"
                    :class="sidebarOpen ? '' : 'justify-center px-0'"
                    :title="!sidebarOpen ? 'Dashboard Sponsor' : ''"
                >
                    <div class="w-6 h-6 flex items-center justify-center shrink-0">
                        <i class="fas fa-home text-base {{ request()->routeIs('sponsor.dashboard') ? 'text-[#1a68f0] dark:text-blue-400' : 'text-slate-500 dark:text-zinc-400' }}"></i>
                    </div>
                    <span x-show="sidebarOpen" x-transition.opacity class="truncate">Dashboard Sponsor</span>
                </a>

                <a 
                    href="{{ route('sponsor.products') }}" 
                    wire:navigate 
                    class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors {{ request()->routeIs('sponsor.products') ? 'bg-[#EBF3FE] text-[#1a68f0] dark:bg-blue-950/50 dark:text-blue-400 font-semibold' : 'text-slate-800 dark:text-zinc-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-zinc-800' }}"
                    :class="sidebarOpen ? '' : 'justify-center px-0'"
                    :title="!sidebarOpen ? 'Katalog Produk Saya' : ''"
                >
                    <div class="w-6 h-6 flex items-center justify-center shrink-0">
                        <i class="fas fa-cube text-base {{ request()->routeIs('sponsor.products') ? 'text-[#1a68f0] dark:text-blue-400' : 'text-slate-500 dark:text-zinc-400' }}"></i>
                    </div>
                    <span x-show="sidebarOpen" x-transition.opacity class="truncate">Katalog Produk Saya</span>
                </a>
            </div>
        </div>

        {{-- KAMPANYE --}}
        <div>
            <p x-show="sidebarOpen" x-transition.opacity class="px-3 text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-zinc-400 mb-2 truncate">
                KAMPANYE PROMOSI
            </p>
            <div x-show="!sidebarOpen" class="w-8 h-px bg-slate-200 dark:bg-zinc-700 mx-auto my-2"></div>
            <div class="flex flex-col gap-1">
                <a 
                    href="{{ route('sponsor.campaigns.hero') }}" 
                    wire:navigate 
                    class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors {{ request()->routeIs('sponsor.campaigns.hero') ? 'bg-[#EBF3FE] text-[#1a68f0] dark:bg-blue-950/50 dark:text-blue-400 font-semibold' : 'text-slate-800 dark:text-zinc-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-zinc-800' }}"
                    :class="sidebarOpen ? '' : 'justify-center px-0'"
                    :title="!sidebarOpen ? 'Hero Slider' : ''"
                >
                    <div class="w-6 h-6 flex items-center justify-center shrink-0">
                        <i class="fas fa-images text-base {{ request()->routeIs('sponsor.campaigns.hero') ? 'text-[#1a68f0] dark:text-blue-400' : 'text-slate-500 dark:text-zinc-400' }}"></i>
                    </div>
                    <span x-show="sidebarOpen" x-transition.opacity class="truncate">Hero Slider</span>
                </a>

                <a 
                    href="{{ route('sponsor.campaigns.horizontal') }}" 
                    wire:navigate 
                    class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors {{ request()->routeIs('sponsor.campaigns.horizontal') ? 'bg-[#EBF3FE] text-[#1a68f0] dark:bg-blue-950/50 dark:text-blue-400 font-semibold' : 'text-slate-800 dark:text-zinc-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-zinc-800' }}"
                    :class="sidebarOpen ? '' : 'justify-center px-0'"
                    :title="!sidebarOpen ? 'Horizontal Slider' : ''"
                >
                    <div class="w-6 h-6 flex items-center justify-center shrink-0">
                        <i class="fas fa-sliders-h text-base {{ request()->routeIs('sponsor.campaigns.horizontal') ? 'text-[#1a68f0] dark:text-blue-400' : 'text-slate-500 dark:text-zinc-400' }}"></i>
                    </div>
                    <span x-show="sidebarOpen" x-transition.opacity class="truncate">Horizontal Slider</span>
                </a>

                <a 
                    href="{{ route('sponsor.campaigns.card') }}" 
                    wire:navigate 
                    class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors {{ request()->routeIs('sponsor.campaigns.card') ? 'bg-[#EBF3FE] text-[#1a68f0] dark:bg-blue-950/50 dark:text-blue-400 font-semibold' : 'text-slate-800 dark:text-zinc-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-zinc-800' }}"
                    :class="sidebarOpen ? '' : 'justify-center px-0'"
                    :title="!sidebarOpen ? 'Card Slider' : ''"
                >
                    <div class="w-6 h-6 flex items-center justify-center shrink-0">
                        <i class="fas fa-th-large text-base {{ request()->routeIs('sponsor.campaigns.card') ? 'text-[#1a68f0] dark:text-blue-400' : 'text-slate-500 dark:text-zinc-400' }}"></i>
                    </div>
                    <span x-show="sidebarOpen" x-transition.opacity class="truncate">Card Slider</span>
                </a>

                <a 
                    href="{{ route('sponsor.campaigns.popup') }}" 
                    wire:navigate 
                    class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors {{ request()->routeIs('sponsor.campaigns.popup') ? 'bg-[#EBF3FE] text-[#1a68f0] dark:bg-blue-950/50 dark:text-blue-400 font-semibold' : 'text-slate-800 dark:text-zinc-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-zinc-800' }}"
                    :class="sidebarOpen ? '' : 'justify-center px-0'"
                    :title="!sidebarOpen ? 'Pop Up Iklan' : ''"
                >
                    <div class="w-6 h-6 flex items-center justify-center shrink-0">
                        <i class="fas fa-bullhorn text-base {{ request()->routeIs('sponsor.campaigns.popup') ? 'text-[#1a68f0] dark:text-blue-400' : 'text-slate-500 dark:text-zinc-400' }}"></i>
                    </div>
                    <span x-show="sidebarOpen" x-transition.opacity class="truncate">Pop Up Iklan</span>
                </a>

                <a 
                    href="{{ route('sponsor.notifications') }}" 
                    wire:navigate 
                    class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors {{ request()->routeIs('sponsor.notifications') ? 'bg-[#EBF3FE] text-[#1a68f0] dark:bg-blue-950/50 dark:text-blue-400 font-semibold' : 'text-slate-800 dark:text-zinc-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-zinc-800' }}"
                    :class="sidebarOpen ? '' : 'justify-center px-0'"
                    :title="!sidebarOpen ? 'Notifikasi' : ''"
                >
                    <div class="w-6 h-6 flex items-center justify-center shrink-0">
                        <i class="fas fa-bell text-base {{ request()->routeIs('sponsor.notifications') ? 'text-[#1a68f0] dark:text-blue-400' : 'text-slate-500 dark:text-zinc-400' }}"></i>
                    </div>
                    <span x-show="sidebarOpen" x-transition.opacity class="truncate">Notifikasi</span>
                </a>
            </div>
        </div>
    @else
        {{-- ADMIN MENU --}}
        @php
            $groups = [
                'DASHBOARDS' => [
                    ['admin.analytics', 'fa-chart-line', 'Analitik Aplikasi'],
                    ['dashboard', 'fa-home', 'Dashboard Utama'],
                ],
                'SPONSOR & TOKO' => [
                    ['admin.sponsors', 'fa-handshake', 'Manajemen Sponsor'],
                    ['admin.products', 'fa-cube', 'Katalog Produk'],
                    ['admin.campaigns', 'fa-bullhorn', 'Moderasi Kampanye'],
                    ['admin.events', 'fa-calendar-alt', 'Event & Diskon Shop'],
                    ['admin.best-deals', 'fa-tags', 'Best Deals'],
                    ['admin.official-store', 'fa-bag-shopping', 'Toko Resmi'],
                    ['admin.devices', 'fa-mobile-screen', 'Brand HP'],
                    ['admin.alumni-shops', 'fa-store', 'Konter Alumni'],
                ],
                'BELAJAR' => [
                    ['admin.classes', 'fa-chalkboard-teacher', 'Manajemen Kelas'],
                    ['admin.sales', 'fa-money-bill-wave', 'Penjualan Kelas'],
                    ['admin.bulk-upload', 'fa-file-arrow-up', 'Unggah Massal'],
                    ['admin.content', 'fa-book-open', 'Konten belajar LMS'],
                    ['admin.quizzes', 'fa-list-check', 'Kuis'],
                    ['admin.lms.reviews', 'fa-clipboard-check', 'Review Nilai LMS'],
                    ['admin.certificates', 'fa-certificate', 'Sertifikat'],
                ],
                'PENGGUNA & TRANSAKSI' => [
                    ['admin.users', 'fa-users', 'Akun User'],
                    ['admin.memberships', 'fa-id-card', 'KTA Anggota'],
                    ['admin.transactions', 'fa-receipt', 'Transaksi'],
                ],
                'KONTEN APLIKASI' => [
                    ['admin.feed', 'fa-newspaper', 'Feed Beranda'],
                    ['admin.notifications', 'fa-bell', 'Push Notification'],
                    ['admin.info', 'fa-circle-info', 'Pusat Informasi'],
                    ['admin.faqs', 'fa-circle-question', 'FAQ Bantuan'],
                    ['admin.legal', 'fa-scale-balanced', 'Teks Legal'],
                ],
                'SISTEM' => [
                    ['admin.rules', 'fa-sliders', 'Pengaturan Aplikasi'],
                    ['admin.audit', 'fa-clock-rotate-left', 'Log Audit'],
                ],
            ];
            // Instructors only get the pages their role can open.
            if (! auth()->user()?->isSuperAdmin()) {
                $groups = array_filter(array_map(
                    fn (array $items) => array_filter($items, fn (array $item) => in_array($item[0], ['admin.content', 'admin.quizzes', 'admin.lms.reviews'], true)),
                    $groups,
                ));
            }
        @endphp
        @foreach($groups as $heading => $items)
            <div>
                <p x-show="sidebarOpen" x-transition.opacity class="px-3 text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-zinc-400 mb-2 truncate">
                    {{ $heading }}
                </p>
                @unless($loop->first)
                    <div x-show="!sidebarOpen" class="w-8 h-px bg-slate-200 dark:bg-zinc-700 mx-auto my-2"></div>
                @endunless
                <div class="flex flex-col gap-1">
                    @foreach($items as [$route, $icon, $label])
                        @php $active = request()->routeIs($route === 'admin.classes' ? 'admin.classes*' : $route); @endphp
                        <a
                            href="{{ route($route) }}"
                            wire:navigate
                            class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors {{ $active ? 'bg-[#EBF3FE] text-[#1a68f0] dark:bg-blue-950/50 dark:text-blue-400 font-semibold' : 'text-slate-800 dark:text-zinc-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-zinc-800' }}"
                            :class="sidebarOpen ? '' : 'justify-center px-0'"
                            :title="!sidebarOpen ? @js($label) : ''"
                            @if($active) aria-current="page" @endif
                        >
                            <i class="fas {{ $icon }} w-5 h-5 shrink-0 {{ $active ? 'text-[#1a68f0] dark:text-blue-400' : 'text-slate-500 dark:text-zinc-400' }}"></i>
                            <span x-show="sidebarOpen" x-transition.opacity class="truncate">{{ $label }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach
    @endif
</div>
