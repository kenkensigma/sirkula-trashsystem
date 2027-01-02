<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — Sirkula.</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        if (!localStorage.getItem('sirkula_token')) {
            window.location.replace('/login');
        }
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                    },
                    colors: {
                        sirkula: {
                            green: '#1F5C24',
                            'green-hover': '#194B1D',
                            'green-soft': '#E8F4EA',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #D4DBD5; border-radius: 9999px; }
        ::-webkit-scrollbar-thumb:hover { background: #A8B5AA; }
    </style>
</head>
<body class="min-h-screen bg-[#F7F8F7] font-sans antialiased text-[#111827]">
    <div class="min-h-screen flex">
        {{-- Mobile Sidebar Overlay --}}
        <div id="mobileOverlay" onclick="toggleSidebar(false)" class="fixed inset-0 bg-black/30 z-40 hidden lg:hidden"></div>

        {{-- Sidebar Kiri (Clean White SaaS Shell) --}}
        <aside id="appSidebar" class="fixed lg:sticky top-0 left-0 z-50 h-screen w-[230px] shrink-0 bg-white border-r border-[#ECEFED] flex flex-col justify-between transform -translate-x-full lg:translate-x-0 transition-transform duration-200">
            <div>
                {{-- Brand Header --}}
                <div class="h-[68px] px-5 flex items-center justify-between border-b border-[#F1F3F1]">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                        <span class="w-[26px] h-[26px] rounded-[7px] bg-[#1F5C24] flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5 text-white" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M17 8C8 10 5.9 16.17 3.82 21.34l1.89.66.95-2.3c.48.17.98.3 1.34.3C19 20 22 3 22 3c-1 2-8 2.25-13 3.25S2 11.5 2 13.5s1.75 3.75 1.75 3.75C7 8 17 8 17 8Z"/>
                            </svg>
                        </span>
                        <span class="text-[18px] font-bold tracking-tight text-[#111827]">Sirkula.</span>
                    </a>
                    <button type="button" onclick="toggleSidebar(false)" class="p-1 rounded-md text-[#6B7280] hover:text-[#111827] hover:bg-gray-100 cursor-pointer" title="Tutup sidebar">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/></svg>
                    </button>
                </div>

                {{-- Menu Navigasi --}}
                @php
                    $isTxGroup = request()->routeIs('offers', 'matches', 'transactions');
                @endphp
                <nav class="p-3 space-y-1">
                    <a href="{{ route('dashboard') }}" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-[13.5px] font-medium transition {{ request()->routeIs('dashboard') ? 'bg-[#E8F4EA] text-[#1F5C24]' : 'text-[#4B5563] hover:bg-[#F5F7F5] hover:text-[#111827]' }}">
                        <span class="flex items-center gap-2.5">
                            <svg class="w-[17px] h-[17px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
                            </svg>
                            Dashboard
                        </span>
                        <span id="navBadgeDashboard" class="hidden min-w-[20px] h-[19px] px-1.5 rounded-[5px] bg-[#439A4F] text-white text-[10.5px] font-semibold inline-flex items-center justify-center">0</span>
                    </a>

                    <a href="{{ route('stocks') }}" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-[13.5px] font-medium transition {{ request()->routeIs('stocks') ? 'bg-[#E8F4EA] text-[#1F5C24]' : 'text-[#4B5563] hover:bg-[#F5F7F5] hover:text-[#111827]' }}">
                        <span class="flex items-center gap-2.5">
                            <svg class="w-[17px] h-[17px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
                            </svg>
                            Inventaris
                        </span>
                    </a>

                    <a href="{{ route('buyers') }}" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-[13.5px] font-medium transition {{ request()->routeIs('buyers') ? 'bg-[#E8F4EA] text-[#1F5C24]' : 'text-[#4B5563] hover:bg-[#F5F7F5] hover:text-[#111827]' }}">
                        <span class="flex items-center gap-2.5">
                            <svg class="w-[17px] h-[17px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            Pengepul
                        </span>
                    </a>

                    <a href="{{ route('agent') }}" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-[13.5px] font-medium transition {{ request()->routeIs('agent') ? 'bg-[#E8F4EA] text-[#1F5C24]' : 'text-[#4B5563] hover:bg-[#F5F7F5] hover:text-[#111827]' }}">
                        <span class="flex items-center gap-2.5">
                            <svg class="w-[17px] h-[17px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
                            </svg>
                            AI Agent
                        </span>
                        <span id="navBadgeAgent" class="hidden min-w-[20px] h-[19px] px-1.5 rounded-[5px] bg-[#439A4F] text-white text-[10.5px] font-semibold inline-flex items-center justify-center">0</span>
                    </a>

                    {{-- Group Transaksi (Dropdown) --}}
                    <div>
                        <button type="button" onclick="toggleTxMenu()" class="w-full flex items-center justify-between px-3 py-2.5 rounded-lg text-[13.5px] font-medium transition cursor-pointer {{ $isTxGroup ? 'bg-[#E8F4EA] text-[#1F5C24]' : 'text-[#4B5563] hover:bg-[#F5F7F5] hover:text-[#111827]' }}">
                            <span class="flex items-center gap-2.5">
                                <svg class="w-[17px] h-[17px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                                </svg>
                                Transaksi
                            </span>
                            <svg id="txChevron" class="w-4 h-4 transition-transform {{ $isTxGroup ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div id="txSubmenu" class="{{ $isTxGroup ? '' : 'hidden' }} mt-1 ml-6 pl-3 border-l border-[#E5EAE6] space-y-0.5">
                            <a href="{{ route('matches') }}" class="block px-2.5 py-1.5 rounded-md text-[12.5px] font-medium {{ request()->routeIs('matches') ? 'text-[#1F5C24] bg-[#F1F8F2]' : 'text-[#6B7280] hover:text-[#111827]' }}">Matching Bersih</a>
                            <a href="{{ route('offers') }}" class="block px-2.5 py-1.5 rounded-md text-[12.5px] font-medium {{ request()->routeIs('offers') ? 'text-[#1F5C24] bg-[#F1F8F2]' : 'text-[#6B7280] hover:text-[#111827]' }}">Penawaran & Approval</a>
                            <a href="{{ route('transactions') }}" class="block px-2.5 py-1.5 rounded-md text-[12.5px] font-medium {{ request()->routeIs('transactions') ? 'text-[#1F5C24] bg-[#F1F8F2]' : 'text-[#6B7280] hover:text-[#111827]' }}">Riwayat Transaksi</a>
                        </div>
                    </div>
                </nav>
            </div>

            {{-- Footer Profil Pengguna --}}
            <div class="p-3 border-t border-[#F1F3F1] relative">
                {{-- Floating Popover Profil (Persis seperti desain) --}}
                <div id="userPopover" class="hidden absolute bottom-[62px] left-[185px] w-[148px] bg-[#E3F1E5] rounded-xl border border-[#D4E7D7] shadow-sm p-1 z-50">
                    <button type="button" onclick="openProfileModal()" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-[13px] font-medium text-[#1F5C24] hover:bg-[#D5EAD8] transition cursor-pointer">
                        <svg class="w-[17px] h-[17px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="9"/>
                            <circle cx="12" cy="9.5" r="2.7"/>
                            <path stroke-linecap="round" d="M7.5 18.2a5.5 5.5 0 019 0"/>
                        </svg>
                        <span>Profil</span>
                    </button>
                </div>

                <div onclick="toggleUserPopover(event)" class="flex items-center justify-between gap-2 px-2.5 py-2 rounded-xl border border-[#ECEFED] bg-white hover:bg-[#FAFBF9] transition cursor-pointer select-none">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div id="sidebarUserInitials" class="w-8 h-8 rounded-lg bg-[#E8F4EA] text-[#1F5C24] font-bold text-[12px] flex items-center justify-center shrink-0">
                            SK
                        </div>
                        <p id="sidebarUserName" class="text-[13px] font-medium text-[#111827] truncate">Pengelola</p>
                    </div>
                    <button type="button" onclick="toggleUserPopover(event)" class="p-1 rounded-md text-[#6B7280] hover:text-[#111827] hover:bg-gray-100 cursor-pointer" title="Menu akun">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/></svg>
                    </button>
                </div>
            </div>
        </aside>

        {{-- Area Kanan: Top Header + Konten --}}
        <div class="flex-1 min-w-0 flex flex-col">
            {{-- Topbar --}}
            <header class="h-[68px] px-5 sm:px-7 bg-white border-b border-[#ECEFED] flex items-center justify-between gap-4 sticky top-0 z-30">
                <div class="flex items-center gap-3 min-w-0">
                    <button type="button" onclick="toggleSidebar(true)" class="lg:hidden p-2 rounded-lg border border-[#E5E7EB] text-[#374151] hover:bg-gray-50 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <h1 class="text-[20px] sm:text-[22px] font-semibold tracking-tight text-[#111827] truncate">@yield('page_title', 'Dashboard')</h1>
                </div>
                <div class="flex items-center gap-2.5 shrink-0">
                    @yield('header_actions')
                </div>
            </header>

            {{-- Konten Utama --}}
            <main class="flex-1 p-5 sm:p-6 overflow-y-auto">
                {{-- Global Alert / Notification Container (Desain Sirkula Alert Banner) --}}
                <div id="globalAlertContainer" class="space-y-3 mb-5 empty:hidden"></div>

                @yield('content')
            </main>
        </div>
    </div>

    {{-- Modal Profil Pengelola --}}
    <div id="profileModal" class="fixed inset-0 z-[70] hidden items-center justify-center bg-black/35 p-4" onclick="if(event.target === this) closeProfileModal()">
        <div class="bg-white rounded-2xl w-full max-w-md border border-[#E5EAE6] shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-[#F0F2F0] flex items-center justify-between">
                <h3 class="text-[16px] font-semibold text-[#111827]">Profil Pengelola</h3>
                <button type="button" onclick="closeProfileModal()" class="text-[#9CA3AF] hover:text-[#374151] text-xl leading-none cursor-pointer">&times;</button>
            </div>
            <div class="p-6 space-y-4">
                <div class="flex items-center gap-3.5">
                    <div id="modalUserInitials" class="w-12 h-12 rounded-xl bg-[#E8F4EA] text-[#1F5C24] font-bold text-[16px] flex items-center justify-center shrink-0">SK</div>
                    <div class="min-w-0">
                        <p id="modalUserName" class="text-[15px] font-semibold text-[#111827] truncate">Pengelola</p>
                        <p id="modalUserEmail" class="text-[12.5px] text-[#6B7280] truncate">-</p>
                    </div>
                </div>

                <div class="rounded-xl bg-[#F7F8F7] border border-[#ECEFED] p-4 space-y-2 text-[13px]">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[#6B7280]">Bank Sampah</span>
                        <span id="sidebarBankName" class="font-semibold text-[#111827] text-right">-</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[#6B7280]">Wilayah</span>
                        <span id="sidebarBankArea" class="font-medium text-[#374151] text-right">-</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[#6B7280]">Peran</span>
                        <span id="modalUserRole" class="px-2 py-0.5 rounded-full bg-[#E8F4EA] text-[#1F5C24] text-[11.5px] font-medium capitalize">manager</span>
                    </div>
                </div>

                <div class="pt-1 flex items-center justify-end gap-2">
                    <button type="button" onclick="closeProfileModal()" class="px-4 py-2 rounded-lg border border-[#E5E7EB] text-[13px] font-medium text-[#374151] hover:bg-gray-50 cursor-pointer">Tutup</button>
                    <button type="button" onclick="handleLogout()" class="px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white text-[13px] font-medium cursor-pointer">Keluar</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        window.SIRKULA_TOKEN = localStorage.getItem('sirkula_token') || '';

        function toggleSidebar(open) {
            const sidebar = document.getElementById('appSidebar');
            const overlay = document.getElementById('mobileOverlay');
            if (open) {
                sidebar.classList.remove('-translate-x-full');
                overlay.classList.remove('hidden');
            } else {
                sidebar.classList.add('-translate-x-full');
                overlay.classList.add('hidden');
            }
        }

        function toggleTxMenu() {
            document.getElementById('txSubmenu').classList.toggle('hidden');
            document.getElementById('txChevron').classList.toggle('rotate-180');
        }

        function toggleUserPopover(e) {
            if (e) e.stopPropagation();
            document.getElementById('userPopover').classList.toggle('hidden');
        }

        function openProfileModal() {
            document.getElementById('userPopover').classList.add('hidden');
            const modal = document.getElementById('profileModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeProfileModal() {
            const modal = document.getElementById('profileModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        document.addEventListener('click', (e) => {
            const pop = document.getElementById('userPopover');
            if (pop && !pop.classList.contains('hidden') && !e.target.closest('#userPopover')) {
                pop.classList.add('hidden');
            }
        });

        function hydrateSidebarUser(user) {
            if (!user) return;
            const name = user.name || 'Pengelola';
            const initials = name.trim().substring(0, 2).toUpperCase();
            document.getElementById('sidebarUserInitials').textContent = initials;
            document.getElementById('sidebarUserName').textContent = name;
            document.getElementById('modalUserInitials').textContent = initials;
            document.getElementById('modalUserName').textContent = name;
            document.getElementById('modalUserEmail').textContent = user.email || '-';
            document.getElementById('modalUserRole').textContent = user.role || 'manager';
            document.getElementById('sidebarBankName').textContent = user.bank?.name || 'Bank Sampah';
            document.getElementById('sidebarBankArea').textContent = user.bank?.area || '-';
        }

        async function handleLogout() {
            try {
                await SirkulaAPI.post('/auth/logout', {});
            } catch (_) {
                // Ignore if already expired
            } finally {
                localStorage.removeItem('sirkula_token');
                localStorage.removeItem('sirkula_user');
                window.location.href = '{{ route('login') }}';
            }
        }

        window.SirkulaUI = {
            renderAlertCard({ message, type = 'warning', actionLabel = null, actionHref = null, dismissible = true }) {
                const isDanger = type === 'error' || type === 'warning';
                const iconColor = isDanger ? 'text-[#D93838]' : 'text-[#1F5C24]';
                const iconSvg = isDanger
                    ? `<svg class="w-[18px] h-[18px] ${iconColor} shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 8v4.5"/><circle cx="12" cy="16.2" r="0.8" fill="currentColor" stroke="none"/></svg>`
                    : `<svg class="w-[18px] h-[18px] ${iconColor} shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M8.5 12.5l2.2 2.2 4.8-5.2"/></svg>`;

                const el = document.createElement('div');
                el.className = 'bg-white rounded-2xl border border-[#E9ECE9] px-5 py-4 flex items-start justify-between gap-4 transition-all duration-200';
                el.innerHTML = `
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-3">
                            ${iconSvg}
                            <p class="text-[13px] font-medium text-[#111827] leading-snug">${this.escapeHtml(message)}</p>
                        </div>
                        ${actionLabel && actionHref ? `
                            <div class="mt-2">
                                <a href="${this.escapeHtml(actionHref)}" class="text-[13px] font-medium text-[#1F5C24] hover:underline">${this.escapeHtml(actionLabel)}</a>
                            </div>
                        ` : ''}
                    </div>
                    ${dismissible ? `
                        <button type="button" onclick="this.closest('div').remove()" class="text-[#9CA3AF] hover:text-[#374151] text-[18px] leading-none px-1 cursor-pointer" aria-label="Tutup">&times;</button>
                    ` : ''}
                `;
                return el;
            },
            alert(message, type = 'warning', { actionLabel = null, actionHref = null, persist = false } = {}) {
                const container = document.getElementById('globalAlertContainer');
                if (!container) return;
                const el = this.renderAlertCard({ message, type, actionLabel, actionHref, dismissible: !persist });
                container.prepend(el);
                if (!persist) {
                    setTimeout(() => {
                        el.style.opacity = '0';
                        setTimeout(() => el.remove(), 220);
                    }, 5000);
                }
            },
            toast(message, type = 'success', options = {}) {
                this.alert(message, type, options);
            },
            escapeHtml(str) {
                if (str === null || str === undefined) return '';
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            },
            formatRupiah(num) {
                if (num === null || num === undefined || Number.isNaN(Number(num))) return '-';
                return 'Rp ' + Number(num).toLocaleString('id-ID', { maximumFractionDigits: 0 });
            },
            formatKg(num) {
                if (num === null || num === undefined || Number.isNaN(Number(num))) return '0 kg';
                const val = Number(num);
                return `${val.toLocaleString('id-ID', { maximumFractionDigits: 2 })} kg`;
            },
            formatDate(iso) {
                if (!iso) return '-';
                const d = new Date(iso);
                if (Number.isNaN(d.getTime())) return iso;
                return d.toLocaleString('id-ID', {
                    day: '2-digit',
                    month: 'short',
                    year: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit',
                });
            },
            formatDateLong(iso) {
                if (!iso) return '-';
                const d = new Date(iso);
                if (Number.isNaN(d.getTime())) return iso;
                return d.toLocaleDateString('id-ID', {
                    day: '2-digit',
                    month: 'long',
                    year: 'numeric',
                });
            },
            formatDateShortTime(iso) {
                if (!iso) return '-';
                const d = new Date(iso);
                if (Number.isNaN(d.getTime())) return iso;
                const day = String(d.getDate()).padStart(2, '0');
                const mon = d.toLocaleDateString('id-ID', { month: 'short' });
                const hh = String(d.getHours()).padStart(2, '0');
                const mm = String(d.getMinutes()).padStart(2, '0');
                return `${day} ${mon}, ${hh} : ${mm}`;
            },
            statusBadge(status) {
                const map = {
                    draft: ['Draft', 'bg-gray-100 text-gray-700 border-gray-200'],
                    pending_approval: ['Menunggu persetujuan', 'bg-[#FEF7E0] text-[#9A6B11] border-[#F5E4B3]'],
                    approved: ['Disetujui', 'bg-[#E8F6EC] text-[#1F7A38] border-[#C5E8CF]'],
                    rejected: ['Ditolak', 'bg-red-50 text-red-700 border-red-200'],
                    sent_manual: ['Terkirim Manual', 'bg-blue-50 text-blue-700 border-blue-200'],
                    accepted: ['Diterima Pengepul', 'bg-teal-50 text-teal-800 border-teal-200'],
                    completed: ['Selesai', 'bg-[#E8F6EC] text-[#1F7A38] border-[#C5E8CF]'],
                    cancelled: ['Dibatalkan', 'bg-gray-100 text-gray-500 border-gray-200'],
                    needs_input: ['Perlu Klarifikasi', 'bg-amber-50 text-amber-800 border-amber-200'],
                    awaiting_approval: ['Menunggu persetujuan', 'bg-[#FEF7E0] text-[#9A6B11] border-[#F5E4B3]'],
                    running: ['Berjalan', 'bg-blue-50 text-blue-700 border-blue-200'],
                    queued: ['Antre', 'bg-gray-100 text-gray-600 border-gray-200'],
                    failed: ['Gagal', 'bg-red-50 text-red-700 border-red-200'],
                };
                const [label, cls] = map[status] || [status || '-', 'bg-gray-100 text-gray-700 border-gray-200'];
                return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11.5px] font-medium border ${cls}">${this.escapeHtml(label)}</span>`;
            }
        };

        window.SirkulaAPI = {
            async request(method, path, body = null, extraHeaders = {}) {
                const token = localStorage.getItem('sirkula_token') || '';
                const headers = {
                    'Accept': 'application/json',
                    'Authorization': `Bearer ${token}`,
                    ...extraHeaders,
                };
                const opts = { method, headers };

                if (body instanceof FormData) {
                    opts.body = body;
                } else if (body !== null && method !== 'GET') {
                    headers['Content-Type'] = 'application/json';
                    opts.body = JSON.stringify(body);
                }

                const res = await fetch(`/api/v1${path}`, opts);

                if (res.status === 401) {
                    localStorage.removeItem('sirkula_token');
                    localStorage.removeItem('sirkula_user');
                    window.location.href = '{{ route('login') }}';
                    throw new Error('Sesi berakhir, silakan masuk kembali.');
                }

                const payload = await res.json().catch(() => ({}));
                if (!res.ok) {
                    let msg = payload.message || `Permintaan gagal (${res.status})`;
                    if (payload.errors && typeof payload.errors === 'object') {
                        const first = Object.values(payload.errors).flat()[0];
                        if (first) msg = first;
                    }
                    const err = new Error(msg);
                    err.status = res.status;
                    err.payload = payload;
                    throw err;
                }
                return payload;
            },
            get(path) { return this.request('GET', path); },
            post(path, body = {}, headers = {}) { return this.request('POST', path, body, headers); },
            patch(path, body = {}, headers = {}) { return this.request('PATCH', path, body, headers); },
        };

        // Hydrate sidebar profile & nav badges from /api/v1/me + /api/v1/agent/runs
        (async () => {
            try {
                const cached = localStorage.getItem('sirkula_user');
                if (cached) hydrateSidebarUser(JSON.parse(cached));

                const [meRes, runsRes] = await Promise.all([
                    SirkulaAPI.get('/me').catch(() => null),
                    SirkulaAPI.get('/agent/runs?per_page=5').catch(() => null),
                ]);

                if (meRes?.data) {
                    localStorage.setItem('sirkula_user', JSON.stringify(meRes.data));
                    hydrateSidebarUser(meRes.data);
                }
                if (runsRes?.meta?.total > 0) {
                    const badge = document.getElementById('navBadgeAgent');
                    badge.textContent = runsRes.meta.total;
                    badge.classList.remove('hidden');
                }
            } catch (_) {}
        })();
    </script>

    @stack('scripts')
</body>
</html>
