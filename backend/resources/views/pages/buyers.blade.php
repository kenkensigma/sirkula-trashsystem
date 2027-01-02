@extends('layouts.app')

@section('title', 'Pengepul')
@section('page_title', 'Pengepul')

@section('header_actions')
    <a href="{{ route('matches') }}" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg border border-[#E5E7EB] bg-white hover:bg-gray-50 text-[#111827] text-[13px] font-medium transition">
        <svg class="w-4 h-4 text-[#374151]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <rect x="4" y="8" width="16" height="10" rx="2"/><path stroke-linecap="round" d="M12 4v4M9 13h.01M15 13h.01"/>
        </svg>
        Bandingkan Harga
    </a>
    <button type="button" onclick="openAddBuyerModal()" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-medium transition cursor-pointer">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        Tambah pengepul
    </button>
@endsection

@section('content')
    <div class="space-y-5">
        {{-- Baris 1: 3 Kartu KPI --}}
        <section class="grid grid-cols-1 md:grid-cols-3 gap-4">
            {{-- KPI 1: Total pengepul aktif --}}
            <div class="bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between min-h-[140px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] font-medium text-[#6B7280]">Total pengepul aktif</span>
                    <svg class="w-[17px] h-[17px] text-[#374151]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </div>
                <p id="buyerKpiActiveCount" class="my-2 text-[30px] font-bold tracking-tight text-[#111827] leading-none">—</p>
                <p id="buyerKpiAreas" class="text-[12px] text-[#6B7280]">Memuat data pengepul...</p>
            </div>

            {{-- KPI 2: Penawaran beli aktif --}}
            <div class="bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between min-h-[140px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] font-medium text-[#6B7280]">Penawaran beli aktif</span>
                    <svg class="w-[17px] h-[17px] text-[#374151]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M8.5 12.5l2.2 2.2 4.8-5.2"/>
                    </svg>
                </div>
                <p id="buyerKpiOffersCount" class="my-2 text-[30px] font-bold tracking-tight text-[#111827] leading-none">—</p>
                <p id="buyerKpiMaterialsNote" class="text-[12px] text-[#6B7280]">Memuat daftar harga...</p>
            </div>

            {{-- KPI 3: Perlu pembaruan data --}}
            <div class="bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between min-h-[140px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] font-medium text-[#6B7280]">Perlu pembaruan data</span>
                    <svg class="w-[17px] h-[17px] text-[#D93838]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5v4.5l3 2"/>
                    </svg>
                </div>
                <p id="buyerKpiIncompleteCount" class="my-2 text-[30px] font-bold tracking-tight text-[#111827] leading-none">—</p>
                <p id="buyerKpiIncompleteNote" class="text-[12px] text-[#6B7280]">Memeriksa kelengkapan data...</p>
            </div>
        </section>

        {{-- Baris 2: Filter & Pencarian --}}
        <section class="flex flex-wrap items-center gap-2.5">
            <div class="relative w-full sm:w-[300px]">
                <svg class="w-4 h-4 text-[#9CA3AF] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 103.5 10.5a7.5 7.5 0 0013.15 6.15z"/>
                </svg>
                <input
                    id="buyerSearchInput"
                    type="text"
                    oninput="applyBuyerFilters()"
                    placeholder="Cari pengepul, area, atau material..."
                    class="w-full h-10 pl-9 pr-3.5 rounded-xl border border-[#E5E7EB] bg-white text-[13px] text-[#111827] placeholder-[#9CA3AF] focus:outline-none focus:border-[#1F5C24] transition"
                >
            </div>

            <select id="buyerMaterialFilter" onchange="applyBuyerFilters()" class="h-10 px-3.5 rounded-xl border border-[#E5E7EB] bg-white text-[13px] text-[#374151] focus:outline-none focus:border-[#1F5C24] cursor-pointer">
                <option value="">Semua material</option>
            </select>

            <select id="buyerStatusFilter" onchange="applyBuyerFilters()" class="h-10 px-3.5 rounded-xl border border-[#E5E7EB] bg-white text-[13px] text-[#374151] focus:outline-none focus:border-[#1F5C24] cursor-pointer">
                <option value="">Semua status</option>
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
            </select>
        </section>

        {{-- Baris 3: Tabel Pengepul & Penawaran Beli --}}
        <section class="bg-white rounded-2xl border border-[#E9ECE9] overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-[#F4F6F4] text-[12px] font-medium text-[#6B7280] border-b border-[#EEF0EE]">
                            <th class="px-5 py-3.5 font-medium">Pengepul</th>
                            <th class="px-4 py-3.5 font-medium">Status</th>
                            <th class="px-4 py-3.5 font-medium">Material & Harga</th>
                            <th class="px-4 py-3.5 font-medium">Min – Max</th>
                            <th class="px-4 py-3.5 font-medium">Biaya Angkut</th>
                            <th class="px-4 py-3.5 font-medium">Pembaruan</th>
                            <th class="px-5 py-3.5 font-medium text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="buyersTableBody" class="divide-y divide-[#F0F2F0] text-[13px]">
                        <tr><td colspan="7" class="px-5 py-10 text-center text-[#6B7280]">Memuat daftar pengepul...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Modal Tambah Pengepul --}}
    <div id="addBuyerModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4" onclick="if(event.target===this) closeModal('addBuyerModal')">
        <div class="bg-white rounded-2xl w-full max-w-md border border-[#E5EAE6] shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-[#F0F2F0] flex items-center justify-between">
                <h3 class="text-[16px] font-semibold text-[#111827]">Tambah Pengepul Baru</h3>
                <button type="button" onclick="closeModal('addBuyerModal')" class="text-[#9CA3AF] hover:text-[#374151] text-xl leading-none cursor-pointer">&times;</button>
            </div>
            <form id="addBuyerForm" onsubmit="submitAddBuyer(event)" class="p-6 space-y-3.5">
                <div>
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Nama Pengepul</label>
                    <input id="buyerName" type="text" required placeholder="mis. CV Hijau Lestari" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                </div>
                <div>
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Wilayah / Area</label>
                    <input id="buyerArea" type="text" required placeholder="mis. Denpasar Selatan" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                </div>
                <div>
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Kontak (WA / Telepon)</label>
                    <input id="buyerContact" type="text" required placeholder="0812-xxxx-xxxx" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                </div>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeModal('addBuyerModal')" class="px-4 py-2 rounded-lg border border-[#E5E7EB] text-[13px] font-medium text-[#4B5563] cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-semibold cursor-pointer">Simpan Pengepul</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Tambah Penawaran Beli (Buyer Offer) --}}
    <div id="addOfferModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4" onclick="if(event.target===this) closeModal('addOfferModal')">
        <div class="bg-white rounded-2xl w-full max-w-lg border border-[#E5EAE6] shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-[#F0F2F0] flex items-center justify-between">
                <h3 id="addOfferModalTitle" class="text-[16px] font-semibold text-[#111827]">Tambah Harga Beli Pengepul</h3>
                <button type="button" onclick="closeModal('addOfferModal')" class="text-[#9CA3AF] hover:text-[#374151] text-xl leading-none cursor-pointer">&times;</button>
            </div>
            <form id="addOfferForm" onsubmit="submitAddOffer(event)" class="p-6 space-y-3.5">
                <input type="hidden" id="offerBuyerId">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Material</label>
                        <select id="offerMaterialId" required class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] bg-white focus:outline-none focus:border-[#1F5C24]"></select>
                    </div>
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Kualitas</label>
                        <input id="offerQuality" type="text" required placeholder="mis. bersih" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Harga / kg (Rp)</label>
                        <input id="offerPrice" type="number" step="1" min="1" required placeholder="4000" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    </div>
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Biaya Angkut (Rp, opsional)</label>
                        <input id="offerTransport" type="number" step="1" min="0" placeholder="Kosongkan jika belum tahu" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Minimum Beli (kg)</label>
                        <input id="offerMinKg" type="number" step="0.1" min="0" placeholder="50" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    </div>
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Maksimum Beli (kg)</label>
                        <input id="offerMaxKg" type="number" step="0.1" min="0" placeholder="500" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    </div>
                </div>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeModal('addOfferModal')" class="px-4 py-2 rounded-lg border border-[#E5E7EB] text-[13px] font-medium text-[#4B5563] cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-semibold cursor-pointer">Simpan Harga</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Edit Penawaran Beli (PATCH /api/v1/buyer-offers/{id}) --}}
    <div id="editOfferModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4" onclick="if(event.target===this) closeModal('editOfferModal')">
        <div class="bg-white rounded-2xl w-full max-w-md border border-[#E5EAE6] shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-[#F0F2F0] flex items-center justify-between">
                <h3 class="text-[16px] font-semibold text-[#111827]">Edit Harga & Syarat Beli</h3>
                <button type="button" onclick="closeModal('editOfferModal')" class="text-[#9CA3AF] hover:text-[#374151] text-xl leading-none cursor-pointer">&times;</button>
            </div>
            <form onsubmit="submitEditOffer(event)" class="p-6 space-y-3.5">
                <input type="hidden" id="editOfferId">
                <div>
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Kualitas</label>
                    <input id="editOfferQuality" type="text" required class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Harga / kg (Rp)</label>
                        <input id="editOfferPrice" type="number" step="1" min="1" required class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    </div>
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Biaya Angkut (Rp)</label>
                        <input id="editOfferTransport" type="number" step="1" min="0" placeholder="Opsional" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Minimum (kg)</label>
                        <input id="editOfferMinKg" type="number" step="0.1" min="0" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    </div>
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Maksimum (kg)</label>
                        <input id="editOfferMaxKg" type="number" step="0.1" min="0" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    </div>
                </div>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeModal('editOfferModal')" class="px-4 py-2 rounded-lg border border-[#E5E7EB] text-[13px] font-medium text-[#4B5563] cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-semibold cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
let materialsCache = [];
let buyerRowsCache = [];

function openModal(id) {
    const el = document.getElementById(id);
    el.classList.remove('hidden');
    el.classList.add('flex');
}
function closeModal(id) {
    const el = document.getElementById(id);
    el.classList.add('hidden');
    el.classList.remove('flex');
}
function openAddBuyerModal() {
    document.getElementById('addBuyerForm').reset();
    openModal('addBuyerModal');
}
function openAddOfferModal(buyerId, buyerName) {
    document.getElementById('addOfferForm').reset();
    document.getElementById('offerBuyerId').value = buyerId;
    document.getElementById('addOfferModalTitle').textContent = `Tambah Harga Beli — ${buyerName}`;
    openModal('addOfferModal');
}

function openEditOfferModal(offerId) {
    const row = buyerRowsCache.find(r => r.offer && r.offer.id === offerId);
    if (!row || !row.offer) return;
    const o = row.offer;
    document.getElementById('editOfferId').value = o.id;
    document.getElementById('editOfferQuality').value = o.quality || '';
    document.getElementById('editOfferPrice').value = o.price_per_kg ?? '';
    document.getElementById('editOfferTransport').value = o.transport_cost ?? '';
    document.getElementById('editOfferMinKg').value = o.min_kg ?? '';
    document.getElementById('editOfferMaxKg').value = o.max_kg ?? '';
    openModal('editOfferModal');
}

function formatDateShort(iso) {
    if (!iso) return '-';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
}

async function loadMaterials() {
    const res = await SirkulaAPI.get('/materials');
    materialsCache = res.data || [];
    document.getElementById('buyerMaterialFilter').innerHTML =
        `<option value="">Semua material</option>` +
        materialsCache.map(m => `<option value="${m.id}">${SirkulaUI.escapeHtml(m.name)}</option>`).join('');
    document.getElementById('offerMaterialId').innerHTML =
        materialsCache.map(m => `<option value="${m.id}">${SirkulaUI.escapeHtml(m.name)}</option>`).join('');
}

function renderBuyerRows(rows) {
    const tbody = document.getElementById('buyersTableBody');
    if (!rows || rows.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" class="px-5 py-10 text-center text-[#6B7280]">Tidak ada data pengepul ditemukan.</td></tr>`;
        return;
    }

    const nowMs = Date.now();
    const staleLimitMs = 14 * 24 * 60 * 60 * 1000;

    tbody.innerHTML = rows.map(r => {
        const b = r.buyer;
        const o = r.offer;
        const updatedAt = o ? o.updated_at : b.updated_at;
        const updatedMs = new Date(updatedAt).getTime();
        const isStale = !Number.isNaN(updatedMs) && (nowMs - updatedMs) > staleLimitMs;
        const isActive = b.active && (!o || o.active);

        const statusBadge = isActive
            ? `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11.5px] font-medium bg-[#E8F6EC] text-[#1F7A38]"><span class="w-1.5 h-1.5 rounded-full bg-[#2E9448]"></span>Aktif</span>`
            : `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11.5px] font-medium text-[#C93636]"><span class="w-1.5 h-1.5 rounded-full bg-[#D93838]"></span>Nonaktif</span>`;

        const materialCol = o
            ? `<p class="font-medium text-[#111827]">${SirkulaUI.escapeHtml(o.material?.name || '-')} <span class="text-[#6B7280] font-normal">(${SirkulaUI.escapeHtml(o.quality)})</span></p><p class="text-[12px] text-[#2E7D32] font-medium">${SirkulaUI.formatRupiah(o.price_per_kg)}/kg</p>`
            : `<span class="text-[#9CA3AF]">Belum ada penawaran</span>`;

        const minMaxCol = o ? `${o.min_kg ?? 0} – ${o.max_kg ?? '∞'} kg` : '-';

        const transportCol = o
            ? (o.transport_cost !== null
                ? `<span class="font-medium text-[#111827]">${SirkulaUI.formatRupiah(o.transport_cost)}</span>`
                : `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11.5px] font-medium bg-[#FEF7E0] text-[#9A6B11]"><span class="w-1.5 h-1.5 rounded-full bg-[#C68A15]"></span>Belum diisi</span>`)
            : '-';

        return `
            <tr class="hover:bg-[#FAFBF9]">
                <td class="px-5 py-4 whitespace-nowrap">
                    <p class="font-medium text-[#111827]">${SirkulaUI.escapeHtml(b.name)}</p>
                    <p class="text-[11.5px] text-[#6B7280]">${SirkulaUI.escapeHtml(b.area)} &middot; ${SirkulaUI.escapeHtml(b.contact)}</p>
                </td>
                <td class="px-4 py-4 whitespace-nowrap">${statusBadge}</td>
                <td class="px-4 py-4 whitespace-nowrap">${materialCol}</td>
                <td class="px-4 py-4 text-[#374151] whitespace-nowrap">${minMaxCol}</td>
                <td class="px-4 py-4 whitespace-nowrap">${transportCol}</td>
                <td class="px-4 py-4 whitespace-nowrap ${isStale ? 'text-[#D94F4F]' : 'text-[#374151]'}">${formatDateShort(updatedAt)}</td>
                <td class="px-5 py-4 text-right whitespace-nowrap">
                    ${o
                        ? `<button type="button" onclick="openEditOfferModal(${o.id})" class="text-[12.5px] font-medium text-[#111827] hover:underline cursor-pointer">Edit</button>`
                        : `<button type="button" onclick="toggleBuyerActive(${b.id}, ${b.active ? 'false' : 'true'})" class="text-[12.5px] font-medium text-[#111827] hover:underline cursor-pointer">${b.active ? 'Nonaktifkan' : 'Aktifkan'}</button>`
                    }
                    <button type="button" onclick='openAddOfferModal(${b.id}, ${JSON.stringify(b.name)})' class="ml-3 text-[12.5px] font-medium text-[#2E7D32] hover:underline cursor-pointer">+ Harga</button>
                </td>
            </tr>
        `;
    }).join('');
}

function applyBuyerFilters() {
    const q = document.getElementById('buyerSearchInput').value.trim().toLowerCase();
    const matId = document.getElementById('buyerMaterialFilter').value;
    const statusFilter = document.getElementById('buyerStatusFilter').value;

    const filtered = buyerRowsCache.filter(r => {
        const b = r.buyer;
        const o = r.offer;
        const isActive = b.active && (!o || o.active);

        if (statusFilter === 'active' && !isActive) return false;
        if (statusFilter === 'inactive' && isActive) return false;
        if (matId && (!o || String(o.material_id) !== matId)) return false;
        if (q) {
            const hay = `${b.name} ${b.area} ${b.contact} ${o?.material?.name || ''} ${o?.quality || ''}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });

    renderBuyerRows(filtered);
}

async function loadBuyers() {
    try {
        const res = await SirkulaAPI.get('/buyers?per_page=100');
        const buyers = res.data || [];
        const offersGroups = await Promise.all(
            buyers.map(b => SirkulaAPI.get(`/buyers/${b.id}/offers?per_page=50`).then(r => r.data || []).catch(() => []))
        );

        const rows = [];
        const allOffers = [];
        buyers.forEach((b, idx) => {
            const offers = offersGroups[idx];
            if (offers.length === 0) {
                rows.push({ buyer: b, offer: null });
            } else {
                offers.forEach(o => {
                    allOffers.push(o);
                    rows.push({ buyer: b, offer: o });
                });
            }
        });

        buyerRowsCache = rows;

        // KPI Updates
        const activeBuyers = buyers.filter(b => b.active);
        const areas = new Set(activeBuyers.map(b => b.area).filter(Boolean));
        const activeOffers = allOffers.filter(o => o.active);
        const offerMaterials = [...new Set(activeOffers.map(o => o.material?.name).filter(Boolean))];
        const nowMs = Date.now();
        const staleLimitMs = 14 * 24 * 60 * 60 * 1000;
        const needsUpdate = allOffers.filter(o => {
            const ms = new Date(o.updated_at).getTime();
            return o.transport_cost === null || (!Number.isNaN(ms) && (nowMs - ms) > staleLimitMs);
        });

        document.getElementById('buyerKpiActiveCount').textContent = `${activeBuyers.length} pengepul`;
        document.getElementById('buyerKpiAreas').textContent = `${buyers.length} total terdata di ${areas.size} area`;

        document.getElementById('buyerKpiOffersCount').textContent = `${activeOffers.length} penawaran`;
        document.getElementById('buyerKpiMaterialsNote').textContent = offerMaterials.length > 0
            ? `${offerMaterials.join(', ')} terverifikasi`
            : 'Belum ada penawaran beli';

        document.getElementById('buyerKpiIncompleteCount').textContent = `${needsUpdate.length} entri`;
        document.getElementById('buyerKpiIncompleteNote').textContent = needsUpdate.length > 0
            ? `${needsUpdate.length} penawaran biaya angkut kosong / >14 hari`
            : 'Semua harga pengepul lengkap & terbaru';

        applyBuyerFilters();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function submitAddBuyer(e) {
    e.preventDefault();
    try {
        await SirkulaAPI.post('/buyers', {
            name: document.getElementById('buyerName').value.trim(),
            area: document.getElementById('buyerArea').value.trim(),
            contact: document.getElementById('buyerContact').value.trim(),
            active: true,
        });
        closeModal('addBuyerModal');
        SirkulaUI.toast('Pengepul baru berhasil ditambahkan.', 'success');
        await loadBuyers();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function toggleBuyerActive(id, active) {
    try {
        await SirkulaAPI.patch(`/buyers/${id}`, { active });
        SirkulaUI.toast('Status pengepul diperbarui.', 'success');
        await loadBuyers();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function submitAddOffer(e) {
    e.preventDefault();
    const buyerId = document.getElementById('offerBuyerId').value;
    const transportVal = document.getElementById('offerTransport').value;
    const minVal = document.getElementById('offerMinKg').value;
    const maxVal = document.getElementById('offerMaxKg').value;

    try {
        await SirkulaAPI.post(`/buyers/${buyerId}/offers`, {
            material_id: Number(document.getElementById('offerMaterialId').value),
            quality: document.getElementById('offerQuality').value.trim(),
            price_per_kg: Number(document.getElementById('offerPrice').value),
            min_kg: minVal !== '' ? Number(minVal) : 0,
            max_kg: maxVal !== '' ? Number(maxVal) : null,
            transport_cost: transportVal !== '' ? Number(transportVal) : null,
            source: 'manual',
            active: true,
        });
        closeModal('addOfferModal');
        SirkulaUI.toast('Harga beli pengepul berhasil disimpan.', 'success');
        await loadBuyers();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function submitEditOffer(e) {
    e.preventDefault();
    const id = document.getElementById('editOfferId').value;
    const transportVal = document.getElementById('editOfferTransport').value;
    const minVal = document.getElementById('editOfferMinKg').value;
    const maxVal = document.getElementById('editOfferMaxKg').value;

    try {
        await SirkulaAPI.patch(`/buyer-offers/${id}`, {
            quality: document.getElementById('editOfferQuality').value.trim(),
            price_per_kg: Number(document.getElementById('editOfferPrice').value),
            min_kg: minVal !== '' ? Number(minVal) : 0,
            max_kg: maxVal !== '' ? Number(maxVal) : null,
            transport_cost: transportVal !== '' ? Number(transportVal) : null,
        });
        closeModal('editOfferModal');
        SirkulaUI.toast('Harga & syarat beli berhasil diperbarui.', 'success');
        await loadBuyers();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

document.addEventListener('DOMContentLoaded', async () => {
    try {
        await loadMaterials();
        await loadBuyers();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
});
</script>
@endpush
