@extends('layouts.app')

@section('title', 'Dashboard')
@section('page_title', 'Dashboard')

@section('header_actions')
    <button type="button" onclick="exportCsrdReport()" class="px-3.5 py-2 rounded-lg border border-[#E5E7EB] bg-white hover:bg-gray-50 text-[#374151] text-[13px] font-medium transition cursor-pointer">
        Export CSRD report
    </button>
    <a href="{{ route('stocks') }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-medium transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        Log Material Batch
    </a>
@endsection

@section('content')
    <div class="space-y-5">
        {{-- Banner Alert Proaktif (diisi dari /api/v1/dashboard/insights) --}}
        <section id="dashboardAlertBanner" class="hidden bg-white rounded-2xl border border-[#E9ECE9] px-5 py-4">
            <div class="flex items-center gap-3">
                <svg class="w-[18px] h-[18px] text-[#D93838] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path stroke-linecap="round" d="M12 8v4.5"/>
                    <circle cx="12" cy="16.2" r="0.8" fill="currentColor" stroke="none"/>
                </svg>
                <p id="dashboardAlertText" class="text-[13px] font-medium text-[#111827] leading-snug"></p>
            </div>
            <div class="mt-2">
                <a id="dashboardAlertAction" href="{{ route('stocks') }}" class="text-[13px] font-medium text-[#1F5C24] hover:underline">Perbarui stok</a>
            </div>
        </section>

        {{-- Baris 1: 4 Kartu KPI --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            {{-- KPI 1: Total stok tersedia --}}
            <div class="bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between min-h-[138px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] font-medium text-[#6B7280]">Total stok tersedia</span>
                    <svg class="w-[17px] h-[17px] text-[#374151]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 19h12l-1.5-9h-9L6 19zm3-9V7a3 3 0 016 0v3m-6-6h6"/>
                    </svg>
                </div>
                <div class="my-2 flex items-baseline gap-2 flex-wrap">
                    <span id="kpiTotalKg" class="text-[28px] font-bold tracking-tight text-[#111827] leading-none">—</span>
                    <span class="text-[12px] font-medium text-[#2E7D32]">Siap jual</span>
                </div>
                <p id="kpiStockUpdated" class="text-[12px] text-[#6B7280]">Memuat pembaruan...</p>
            </div>

            {{-- KPI 2: Jenis material aktif --}}
            <div class="bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between min-h-[138px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] font-medium text-[#6B7280]">Jenis material aktif</span>
                    <svg class="w-[17px] h-[17px] text-[#374151]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <circle cx="6" cy="12" r="2.2"/><circle cx="18" cy="6" r="2.2"/><circle cx="18" cy="18" r="2.2"/>
                        <path stroke-linecap="round" d="M8 11l8-4M8 13l8 4"/>
                    </svg>
                </div>
                <div class="my-2 flex items-baseline gap-2 flex-wrap">
                    <span id="kpiMaterialCount" class="text-[28px] font-bold tracking-tight text-[#111827] leading-none">—</span>
                    <span id="kpiMaterialNames" class="text-[12px] text-[#6B7280] truncate max-w-[130px]">—</span>
                </div>
                <p id="kpiWarehousesCount" class="text-[12px] text-[#6B7280]">Memuat gudang...</p>
            </div>

            {{-- KPI 3: Penawaran aktif --}}
            <div class="bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between min-h-[138px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] font-medium text-[#6B7280]">Penawaran aktif</span>
                    <svg class="w-[17px] h-[17px] text-[#374151]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                    </svg>
                </div>
                <div class="my-2 flex items-baseline gap-2 flex-wrap">
                    <span id="kpiActiveOffers" class="text-[28px] font-bold tracking-tight text-[#111827] leading-none">—</span>
                    <span id="kpiMatchedOffers" class="text-[12px] font-medium text-[#2E7D32]">—</span>
                </div>
                <p id="kpiBuyersCount" class="text-[12px] text-[#6B7280]">Memuat pengepul...</p>
            </div>

            {{-- KPI 4: Menunggu persetujuan --}}
            <div class="bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between min-h-[138px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] font-medium text-[#6B7280]">Menunggu persetujuan</span>
                    <svg class="w-[17px] h-[17px] text-[#374151]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </div>
                <div class="my-2 flex items-baseline gap-2 flex-wrap">
                    <span id="kpiPendingDrafts" class="text-[28px] font-bold tracking-tight text-[#111827] leading-none">—</span>
                    <span id="kpiPendingLabel" class="text-[12px] font-medium text-[#D94F4F]">Perlu ditinjau</span>
                </div>
                <p id="kpiPendingUpdated" class="text-[12px] text-[#6B7280]">Memuat pembaruan...</p>
            </div>
        </section>

        {{-- Baris 2: Ringkasan Stok Material (Kiri) + Menunggu Persetujuan (Kanan) --}}
        <section class="grid grid-cols-1 xl:grid-cols-12 gap-4">
            {{-- Ringkasan stok material --}}
            <div class="xl:col-span-8 bg-white rounded-2xl border border-[#E9ECE9] p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-[16px] font-semibold text-[#111827]">Ringkasan stok material</h2>
                        <p class="text-[12px] text-[#6B7280] mt-0.5">Stok tersedia berdasarkan jenis material, kualitas, dan tanggal pembaruan</p>
                    </div>
                    <a href="{{ route('agent') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-[#EBF5EC] hover:bg-[#DCEBDD] text-[#1F5C24] text-[12.5px] font-medium transition shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <rect x="4" y="8" width="16" height="10" rx="2"/><path stroke-linecap="round" d="M12 4v4M9 13h.01M15 13h.01"/>
                        </svg>
                        Minta Bantuan AI
                    </a>
                </div>

                <div class="mt-4 rounded-xl border border-[#EEF0EE] overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-[#F4F6F4] text-[12px] font-medium text-[#6B7280] border-b border-[#EEF0EE]">
                                    <th class="px-4 py-3 font-medium">Material</th>
                                    <th class="px-4 py-3 font-medium">Kualitas</th>
                                    <th class="px-4 py-3 font-medium">Berat</th>
                                    <th class="px-4 py-3 font-medium">Lokasi</th>
                                    <th class="px-4 py-3 font-medium">Pembaruan</th>
                                    <th class="px-4 py-3 font-medium text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="dashboardStocksBody" class="divide-y divide-[#F0F2F0] text-[13px]">
                                <tr><td colspan="6" class="px-4 py-8 text-center text-[#6B7280]">Memuat data stok...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Menunggu persetujuan --}}
            <div class="xl:col-span-4 bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between">
                <div>
                    <h2 class="text-[16px] font-semibold text-[#111827]">Menunggu persetujuan</h2>
                    <p class="text-[12px] text-[#6B7280] mt-0.5">Penawaran disiapkan Agent, perlu konfirmasi pengelola</p>

                    <div id="pendingApprovalList" class="mt-4 divide-y divide-[#F0F2F0]">
                        <p class="py-6 text-[13px] text-[#6B7280] text-center">Memuat penawaran...</p>
                    </div>
                </div>

                <div class="pt-3.5 mt-4 border-t border-[#F0F2F0] flex items-center justify-between text-[12px]">
                    <span class="text-[#6B7280]">Kontrol penuh di pengelola</span>
                    <a href="{{ route('offers') }}" class="text-[#2E7D32] font-medium hover:underline">Lihat Transaksi</a>
                </div>
            </div>
        </section>

        {{-- Baris 3: Kumpulan material terkini --}}
        <section>
            <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                <div>
                    <h2 class="text-[16px] font-semibold text-[#111827]">Kumpulan material terkini</h2>
                    <p class="text-[12px] text-[#6B7280] mt-0.5">Status verifikasi bahan baku sirkular yang masuk serta pemulihannya</p>
                </div>
                <div class="relative w-full sm:w-[270px]">
                    <svg class="w-4 h-4 text-[#9CA3AF] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 103.5 10.5a7.5 7.5 0 0013.15 6.15z"/>
                    </svg>
                    <input
                        id="recentSearchInput"
                        type="text"
                        oninput="filterRecentRows()"
                        placeholder="Cari material atau pengepul..."
                        class="w-full h-9 pl-9 pr-3 rounded-xl border border-[#E5E7EB] bg-white text-[12.5px] text-[#111827] placeholder-[#9CA3AF] focus:outline-none focus:border-[#1F5C24] transition"
                    >
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-[#E9ECE9] overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-[#F4F6F4] text-[12px] font-medium text-[#6B7280] border-b border-[#EEF0EE]">
                                <th class="px-5 py-3.5 font-medium">Waktu</th>
                                <th class="px-4 py-3.5 font-medium">Aktivitas</th>
                                <th class="px-4 py-3.5 font-medium">Material</th>
                                <th class="px-4 py-3.5 font-medium">Mitra</th>
                                <th class="px-4 py-3.5 font-medium">Estimasi Bersih</th>
                                <th class="px-5 py-3.5 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody id="recentMaterialTableBody" class="divide-y divide-[#F0F2F0] text-[13px]">
                            <tr><td colspan="6" class="px-5 py-8 text-center text-[#6B7280]">Memuat aktivitas terkini...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
<script>
let dashboardDataCache = null;
let recentRowsCache = [];

function exportCsrdReport() {
    if (!dashboardDataCache) {
        SirkulaUI.toast('Data belum siap untuk diekspor.', 'warning');
        return;
    }
    const stocks = dashboardDataCache.stocks || [];
    const header = ['Batch ID', 'Material', 'Kualitas', 'Berat (kg)', 'Lokasi', 'Diperbarui'];
    const rows = stocks.map(s => [
        s.id,
        `"${(s.material?.name || '-').replace(/"/g, '""')}"`,
        `"${(s.quality || '-').replace(/"/g, '""')}"`,
        s.available_kg,
        `"${(s.location || '-').replace(/"/g, '""')}"`,
        s.updated_at || ''
    ]);
    const csv = [header.join(','), ...rows.map(r => r.join(','))].join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `sirkula-csrd-report-${new Date().toISOString().slice(0, 10)}.csv`;
    a.click();
    URL.revokeObjectURL(url);
    SirkulaUI.toast('Laporan CSRD berhasil diunduh.');
}

function renderStatusDotPill(statusKey, customLabel = null) {
    const isPending = statusKey === 'pending_approval' || statusKey === 'draft' || statusKey === 'awaiting_approval';
    const isRejected = statusKey === 'rejected' || statusKey === 'cancelled';
    if (isPending) {
        return `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11.5px] font-medium bg-[#FEF7E0] text-[#9A6B11]"><span class="w-1.5 h-1.5 rounded-full bg-[#C68A15]"></span>${SirkulaUI.escapeHtml(customLabel || 'Menunggu persetujuan')}</span>`;
    }
    if (isRejected) {
        return `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11.5px] font-medium bg-red-50 text-red-700"><span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>${SirkulaUI.escapeHtml(customLabel || 'Ditolak')}</span>`;
    }
    return `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11.5px] font-medium bg-[#E8F6EC] text-[#1F7A38]"><span class="w-1.5 h-1.5 rounded-full bg-[#2E9448]"></span>${SirkulaUI.escapeHtml(customLabel || 'Tercatat')}</span>`;
}

function renderRecentRows(rows) {
    const tbody = document.getElementById('recentMaterialTableBody');
    if (!rows || rows.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" class="px-5 py-8 text-center text-[#6B7280]">Belum ada aktivitas material yang cocok.</td></tr>`;
        return;
    }
    tbody.innerHTML = rows.map(r => `
        <tr class="hover:bg-[#FAFBF9]">
            <td class="px-5 py-4 text-[#4B5563] whitespace-nowrap">${SirkulaUI.escapeHtml(r.time)}</td>
            <td class="px-4 py-4 font-medium text-[#111827] max-w-[230px]">${SirkulaUI.escapeHtml(r.activity)}</td>
            <td class="px-4 py-4 text-[#374151] whitespace-nowrap">${SirkulaUI.escapeHtml(r.material)}</td>
            <td class="px-4 py-4 text-[#4B5563] whitespace-nowrap">${SirkulaUI.escapeHtml(r.partner)}</td>
            <td class="px-4 py-4 font-medium text-[#111827] whitespace-nowrap">${SirkulaUI.escapeHtml(r.net)}</td>
            <td class="px-5 py-4 whitespace-nowrap">${renderStatusDotPill(r.statusKey, r.statusLabel)}</td>
        </tr>
    `).join('');
}

function filterRecentRows() {
    const q = document.getElementById('recentSearchInput').value.trim().toLowerCase();
    if (!q) {
        renderRecentRows(recentRowsCache);
        return;
    }
    const filtered = recentRowsCache.filter(r =>
        r.material.toLowerCase().includes(q) ||
        r.partner.toLowerCase().includes(q) ||
        r.activity.toLowerCase().includes(q)
    );
    renderRecentRows(filtered);
}

document.addEventListener('DOMContentLoaded', async () => {
    try {
        const [dashRes, buyersRes, offersRes, insightsRes] = await Promise.all([
            SirkulaAPI.get('/dashboard'),
            SirkulaAPI.get('/buyers?per_page=50'),
            SirkulaAPI.get('/sales-offers?per_page=50'),
            SirkulaAPI.get('/dashboard/insights').catch(() => ({ data: { insights: [] } })),
        ]);

        // Tampilkan Alert Banner proaktif jika ada insight dari backend
        const insights = insightsRes?.data?.insights || [];
        if (insights.length > 0) {
            const topInsight = insights[0];
            const alertBanner = document.getElementById('dashboardAlertBanner');
            const alertText = document.getElementById('dashboardAlertText');
            const alertAction = document.getElementById('dashboardAlertAction');

            const prefix = topInsight.type === 'unmatched_stock'
                ? 'Perlu ditindaklanjuti: '
                : 'Data perlu diperbarui: ';
            const extraCount = insights.length > 1 ? ` (+${insights.length - 1} pemberitahuan lainnya)` : '';
            alertText.textContent = `${prefix}${topInsight.message}${extraCount}`;

            if (topInsight.entity_type === 'buyer_offer') {
                alertAction.textContent = 'Perbarui pengepul';
                alertAction.href = '{{ route('buyers') }}';
            } else {
                alertAction.textContent = 'Perbarui stok';
                alertAction.href = '{{ route('stocks') }}';
            }
            alertBanner.classList.remove('hidden');
        }

        const d = dashRes.data;
        dashboardDataCache = d;
        const s = d.summary;
        const stocks = d.stocks || [];
        const buyers = buyersRes.data || [];
        const salesOffers = offersRes.data || [];

        // Fetch buyer offers count across active buyers from simulation data
        const buyerOffersGroups = await Promise.all(
            buyers.map(b => SirkulaAPI.get(`/buyers/${b.id}/offers?per_page=50`).then(r => r.data || []).catch(() => []))
        );
        const allBuyerOffers = buyerOffersGroups.flat();
        const activeBuyerOffers = allBuyerOffers.filter(o => o.active);
        const stockMaterialIds = new Set(stocks.map(b => b.material_id));
        const matchedBuyerOffers = activeBuyerOffers.filter(o => stockMaterialIds.has(o.material_id));

        // Latest update timestamp
        const latestStockDate = stocks.length > 0
            ? stocks.reduce((max, b) => (b.updated_at > max ? b.updated_at : max), stocks[0].updated_at)
            : new Date().toISOString();

        // Update Sidebar Dashboard badge
        const dashBadge = document.getElementById('navBadgeDashboard');
        if (dashBadge) {
            dashBadge.textContent = stocks.length + salesOffers.length;
            dashBadge.classList.remove('hidden');
        }

        // KPI 1: Total stok tersedia
        document.getElementById('kpiTotalKg').textContent = SirkulaUI.formatKg(s.total_available_kg);
        document.getElementById('kpiStockUpdated').textContent = `Diperbarui ${SirkulaUI.formatDateLong(latestStockDate)}`;

        // KPI 2: Jenis material aktif
        const uniqueMaterials = [...new Set(stocks.map(b => b.material?.name).filter(Boolean))];
        const uniqueWarehouses = [...new Set(stocks.map(b => b.location).filter(Boolean))];
        document.getElementById('kpiMaterialCount').textContent = `${uniqueMaterials.length} Jenis`;
        document.getElementById('kpiMaterialNames').textContent = uniqueMaterials.length > 0 ? uniqueMaterials.join(', ') : '-';
        document.getElementById('kpiWarehousesCount').textContent = `${uniqueWarehouses.length} gudang penyimpanan aktif`;

        // KPI 3: Penawaran aktif
        document.getElementById('kpiActiveOffers').textContent = `${activeBuyerOffers.length} aktif`;
        document.getElementById('kpiMatchedOffers').textContent = `${matchedBuyerOffers.length} cocok`;
        document.getElementById('kpiBuyersCount').textContent = `Dari ${s.active_buyers_count} pengepul terdata`;

        // KPI 4: Menunggu persetujuan
        const pendingOffers = salesOffers.filter(o => o.status === 'pending_approval' || o.status === 'draft');
        const pendingCount = Math.max(s.pending_approvals_count, pendingOffers.length);
        document.getElementById('kpiPendingDrafts').textContent = `${pendingCount} draft`;
        const pendingLabel = document.getElementById('kpiPendingLabel');
        if (pendingCount > 0) {
            pendingLabel.textContent = 'Perlu ditinjau';
            pendingLabel.className = 'text-[12px] font-medium text-[#D94F4F]';
        } else {
            pendingLabel.textContent = 'Semua aman';
            pendingLabel.className = 'text-[12px] font-medium text-[#2E7D32]';
        }
        document.getElementById('kpiPendingUpdated').textContent = `Diperbarui ${SirkulaUI.formatDateLong(latestStockDate)}`;

        // Tabel Ringkasan Stok Material
        const stocksBody = document.getElementById('dashboardStocksBody');
        if (stocks.length === 0) {
            stocksBody.innerHTML = `<tr><td colspan="6" class="px-4 py-8 text-center text-[#6B7280]">Belum ada batch stok material.</td></tr>`;
        } else {
            const nowMs = Date.now();
            stocksBody.innerHTML = stocks.map(b => {
                const updatedMs = new Date(b.updated_at).getTime();
                const isStale = !Number.isNaN(updatedMs) && (nowMs - updatedMs) > (30 * 24 * 60 * 60 * 1000);
                const needsEdit = isStale || Number(b.available_kg) <= 0;
                return `
                    <tr class="hover:bg-[#FAFBF9]">
                        <td class="px-4 py-3.5 font-semibold text-[#111827] whitespace-nowrap">${SirkulaUI.escapeHtml(b.material?.name || '-')}</td>
                        <td class="px-4 py-3.5 text-[#4B5563] capitalize whitespace-nowrap">${SirkulaUI.escapeHtml(b.quality)}</td>
                        <td class="px-4 py-3.5 font-semibold text-[#111827] whitespace-nowrap">${SirkulaUI.formatKg(b.available_kg)}</td>
                        <td class="px-4 py-3.5 text-[#4B5563] whitespace-nowrap">${SirkulaUI.escapeHtml(b.location)}</td>
                        <td class="px-4 py-3.5 whitespace-nowrap ${isStale ? 'text-[#D94F4F]' : 'text-[#4B5563]'}">${SirkulaUI.formatDateLong(b.updated_at)}</td>
                        <td class="px-4 py-3.5 text-right whitespace-nowrap">
                            ${needsEdit
                                ? `<a href="{{ route('stocks') }}" class="text-[12.5px] font-medium text-[#374151] hover:underline">Edit stok</a>`
                                : `<a href="{{ route('matches') }}?stock_id=${b.id}" class="text-[12.5px] font-medium text-[#2E7D32] hover:underline">Cari pembeli</a>`
                            }
                        </td>
                    </tr>
                `;
            }).join('');
        }

        // Panel Kanan: Menunggu persetujuan
        const pendingListEl = document.getElementById('pendingApprovalList');
        if (pendingOffers.length > 0) {
            pendingListEl.innerHTML = pendingOffers.slice(0, 4).map(o => `
                <div class="py-3.5 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[13.5px] font-semibold text-[#111827] truncate">${SirkulaUI.escapeHtml(o.buyer?.name || 'Pengepul')}</p>
                        <p class="text-[12px] text-[#6B7280] mt-0.5 truncate">
                            ${SirkulaUI.formatKg(o.quantity_kg)} ${SirkulaUI.escapeHtml(o.batch?.material?.name || '')} &middot; ${SirkulaUI.formatRupiah(o.net_amount)}
                        </p>
                    </div>
                    <a href="{{ route('offers') }}" class="px-3.5 py-1.5 rounded-lg border border-[#E5E7EB] bg-white hover:bg-gray-50 text-[12.5px] font-medium text-[#374151] shrink-0 transition">
                        Tinjau
                    </a>
                </div>
            `).join('');
        } else {
            // Jika belum ada sales offer pending, tampilkan rekomendasi penawaran simulasi siap buat draft
            const quickSuggestions = stocks.slice(0, 2).map(b => {
                const bestOffer = activeBuyerOffers
                    .filter(o => o.material_id === b.material_id && Number(b.available_kg) >= Number(o.min_kg || 0))
                    .map(o => ({
                        ...o,
                        buyerName: buyers.find(x => x.id === o.buyer_id)?.name || 'Pengepul',
                        net: o.transport_cost !== null ? (Number(b.available_kg) * Number(o.price_per_kg) - Number(o.transport_cost)) : null,
                    }))
                    .sort((a, b2) => (b2.net ?? 0) - (a.net ?? 0))[0];
                return bestOffer ? { batch: b, offer: bestOffer } : null;
            }).filter(Boolean);

            if (quickSuggestions.length > 0) {
                pendingListEl.innerHTML = quickSuggestions.map(item => `
                    <div class="py-3.5 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-[13.5px] font-semibold text-[#111827] truncate">${SirkulaUI.escapeHtml(item.offer.buyerName)}</p>
                            <p class="text-[12px] text-[#6B7280] mt-0.5 truncate">
                                ${SirkulaUI.formatKg(item.batch.available_kg)} ${SirkulaUI.escapeHtml(item.batch.material?.name || '')} &middot; ${SirkulaUI.formatRupiah(item.offer.net)}
                            </p>
                        </div>
                        <a href="{{ route('matches') }}?stock_id=${item.batch.id}" class="px-3.5 py-1.5 rounded-lg border border-[#E5E7EB] bg-white hover:bg-gray-50 text-[12.5px] font-medium text-[#374151] shrink-0 transition">
                            Tinjau
                        </a>
                    </div>
                `).join('');
            } else {
                pendingListEl.innerHTML = `<p class="py-6 text-[13px] text-[#6B7280] text-center">Belum ada draft menunggu persetujuan.</p>`;
            }
        }

        // Baris 3: Kumpulan material terkini (gabungan sales offers + stok batch simulasi)
        const rows = [];

        salesOffers.forEach(o => {
            const actText = o.status === 'completed'
                ? 'Transaksi disetujui & selesai'
                : (o.status === 'pending_approval' || o.status === 'draft'
                    ? 'Agent menyiapkan draft penawaran'
                    : 'Penawaran diperbarui');
            rows.push({
                rawDate: o.updated_at || o.created_at,
                time: SirkulaUI.formatDateShortTime(o.updated_at || o.created_at),
                activity: actText,
                material: `${o.batch?.material?.name || 'Material'} · ${SirkulaUI.formatKg(o.quantity_kg)}`,
                partner: o.buyer?.name || o.batch?.location || '-',
                net: o.net_amount !== null ? SirkulaUI.formatRupiah(o.net_amount) : '-',
                statusKey: o.status,
                statusLabel: o.status === 'pending_approval' || o.status === 'draft' ? 'Menunggu persetujuan' : 'Tercatat',
            });
        });

        stocks.forEach(b => {
            const bestOffer = activeBuyerOffers
                .filter(o => o.material_id === b.material_id && Number(b.available_kg) >= Number(o.min_kg || 0))
                .map(o => ({
                    buyerName: buyers.find(x => x.id === o.buyer_id)?.name || b.location,
                    net: o.transport_cost !== null ? (Number(b.available_kg) * Number(o.price_per_kg) - Number(o.transport_cost)) : null,
                }))
                .sort((a, b2) => (b2.net ?? 0) - (a.net ?? 0))[0];

            rows.push({
                rawDate: b.updated_at || b.created_at,
                time: SirkulaUI.formatDateShortTime(b.updated_at || b.created_at),
                activity: 'Stok material dicatat',
                material: `${b.material?.name || 'Material'} (${b.quality}) · ${SirkulaUI.formatKg(b.available_kg)}`,
                partner: bestOffer ? `${b.location} · ${bestOffer.buyerName}` : b.location,
                net: bestOffer && bestOffer.net !== null ? SirkulaUI.formatRupiah(bestOffer.net) : '-',
                statusKey: 'completed',
                statusLabel: 'Tercatat',
            });
        });

        rows.sort((a, b) => new Date(b.rawDate).getTime() - new Date(a.rawDate).getTime());
        recentRowsCache = rows;
        renderRecentRows(recentRowsCache);

    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
});
</script>
@endpush
