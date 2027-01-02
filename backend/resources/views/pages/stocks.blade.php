@extends('layouts.app')

@section('title', 'Inventaris')
@section('page_title', 'Inventaris')

@section('header_actions')
    <a href="{{ route('matches') }}" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg border border-[#E5E7EB] bg-white hover:bg-gray-50 text-[#111827] text-[13px] font-medium transition">
        <svg class="w-4 h-4 text-[#374151]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <rect x="4" y="8" width="16" height="10" rx="2"/><path stroke-linecap="round" d="M12 4v4M9 13h.01M15 13h.01"/>
        </svg>
        Carikan Pembeli
    </a>
    <button type="button" onclick="openAddStockModal()" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-medium transition cursor-pointer">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        Tambah stok
    </button>
@endsection

@section('content')
    <div class="space-y-5">
        {{-- Baris 1: 3 Kartu KPI --}}
        <section class="grid grid-cols-1 md:grid-cols-3 gap-4">
            {{-- KPI 1: Total stok tersedia --}}
            <div class="bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between min-h-[140px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] font-medium text-[#6B7280]">Total stok tersedia</span>
                    <svg class="w-[17px] h-[17px] text-[#374151]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 19h12l-1.5-9h-9L6 19zm3-9V7a3 3 0 016 0v3m-6-6h6"/>
                    </svg>
                </div>
                <p id="invKpiTotalKg" class="my-2 text-[30px] font-bold tracking-tight text-[#111827] leading-none">—</p>
                <p id="invKpiEntries" class="text-[12px] text-[#6B7280]">Memuat data stok...</p>
            </div>

            {{-- KPI 2: Siap ditawarkan --}}
            <div class="bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between min-h-[140px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] font-medium text-[#6B7280]">Siap ditawarkan</span>
                    <svg class="w-[17px] h-[17px] text-[#374151]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M8.5 12.5l2.2 2.2 4.8-5.2"/>
                    </svg>
                </div>
                <p id="invKpiReadyKg" class="my-2 text-[30px] font-bold tracking-tight text-[#111827] leading-none">—</p>
                <p id="invKpiReadyNote" class="text-[12px] text-[#6B7280]">Memuat verifikasi...</p>
            </div>

            {{-- KPI 3: Perlu pembaruan data --}}
            <div class="bg-white rounded-2xl border border-[#E9ECE9] p-5 flex flex-col justify-between min-h-[140px]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] font-medium text-[#6B7280]">Perlu pembaruan data</span>
                    <svg class="w-[17px] h-[17px] text-[#D93838]" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5v4.5l3 2"/>
                    </svg>
                </div>
                <p id="invKpiStaleCount" class="my-2 text-[30px] font-bold tracking-tight text-[#111827] leading-none">—</p>
                <p id="invKpiStaleNote" class="text-[12px] text-[#6B7280]">Memeriksa tanggal pembaruan...</p>
            </div>
        </section>

        {{-- Baris 2: Filter & Pencarian --}}
        <section class="flex flex-wrap items-center gap-2.5">
            <div class="relative w-full sm:w-[300px]">
                <svg class="w-4 h-4 text-[#9CA3AF] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 103.5 10.5a7.5 7.5 0 0013.15 6.15z"/>
                </svg>
                <input
                    id="filterSearch"
                    type="text"
                    oninput="applyClientFilters()"
                    placeholder="Kelompok atau Pemasok..."
                    class="w-full h-10 pl-9 pr-3.5 rounded-xl border border-[#E5E7EB] bg-white text-[13px] text-[#111827] placeholder-[#9CA3AF] focus:outline-none focus:border-[#1F5C24] transition"
                >
            </div>

            <select id="filterMaterial" onchange="loadStocks()" class="h-10 px-3.5 rounded-xl border border-[#E5E7EB] bg-white text-[13px] text-[#374151] focus:outline-none focus:border-[#1F5C24] cursor-pointer">
                <option value="">Semua material</option>
            </select>

            <select id="filterQuality" onchange="applyClientFilters()" class="h-10 px-3.5 rounded-xl border border-[#E5E7EB] bg-white text-[13px] text-[#374151] focus:outline-none focus:border-[#1F5C24] cursor-pointer">
                <option value="">Semua kualitas</option>
            </select>
        </section>

        {{-- Baris 3: Tabel Inventaris --}}
        <section class="bg-white rounded-2xl border border-[#E9ECE9] overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-[#F4F6F4] text-[12px] font-medium text-[#6B7280] border-b border-[#EEF0EE]">
                            <th class="px-5 py-3.5 font-medium">Material</th>
                            <th class="px-4 py-3.5 font-medium">Kualitas</th>
                            <th class="px-4 py-3.5 font-medium text-right">Berat tersedia</th>
                            <th class="px-4 py-3.5 font-medium">Lokasi</th>
                            <th class="px-4 py-3.5 font-medium">Pembaruan</th>
                            <th class="px-4 py-3.5 font-medium">Catatan</th>
                            <th class="px-5 py-3.5 font-medium text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="stocksTableBody" class="divide-y divide-[#F0F2F0] text-[13px]">
                        <tr><td colspan="7" class="px-5 py-10 text-center text-[#6B7280]">Memuat inventaris stok...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Modal Tambah Stok + Deteksi Foto AI --}}
    <div id="addStockModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4" onclick="if(event.target===this) closeModal('addStockModal')">
        <div class="bg-white rounded-2xl w-full max-w-lg border border-[#E5EAE6] shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-[#F0F2F0] flex items-center justify-between">
                <h3 class="text-[16px] font-semibold text-[#111827]">Tambah Stok Material</h3>
                <button type="button" onclick="closeModal('addStockModal')" class="text-[#9CA3AF] hover:text-[#374151] text-xl leading-none cursor-pointer">&times;</button>
            </div>
            <div class="p-6 space-y-4 max-h-[82vh] overflow-y-auto">
                {{-- AI Photo Suggestion Box --}}
                <div class="rounded-xl border border-dashed border-[#B8D0BA] bg-[#F5FAF5] p-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <p class="text-[12.5px] font-semibold text-[#1F5C24]">Deteksi Material dari Foto (Opsional)</p>
                            <p class="text-[11.5px] text-[#5B705D]">Unggah foto material (JPG/PNG) untuk usulan otomatis.</p>
                        </div>
                        <label class="px-3 py-1.5 rounded-lg bg-white border border-[#C5DEC8] text-[12px] font-semibold text-[#1F5C24] hover:bg-[#EAF3EB] cursor-pointer shrink-0">
                            Pilih Foto
                            <input id="photoInput" type="file" accept="image/jpeg,image/png" class="hidden" onchange="analyzePhoto(this)">
                        </label>
                    </div>
                    <div id="photoSuggestionResult" class="hidden mt-2.5 text-[12px] text-[#1F5C24] bg-white rounded-lg p-2.5 border border-[#DCEBDD]"></div>
                </div>

                <form id="addStockForm" onsubmit="submitAddStock(event)" class="space-y-3.5">
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Material</label>
                        <select id="addMaterialId" required class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] bg-white focus:outline-none focus:border-[#1F5C24]"></select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[12px] font-semibold text-[#374151] mb-1">Kualitas</label>
                            <input id="addQuality" type="text" required placeholder="mis. bersih" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                        </div>
                        <div>
                            <label class="block text-[12px] font-semibold text-[#374151] mb-1">Berat Tersedia (kg)</label>
                            <input id="addAvailableKg" type="number" step="0.01" min="0.01" required placeholder="150" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Lokasi Gudang</label>
                        <input id="addLocation" type="text" required placeholder="mis. Gudang A" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    </div>
                    <div>
                        <label class="block text-[12px] font-semibold text-[#374151] mb-1">Catatan (Opsional)</label>
                        <textarea id="addNotes" rows="2" placeholder="Sudah dipilah dalam karung..." class="w-full p-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]"></textarea>
                    </div>
                    <div class="pt-2 flex justify-end gap-2">
                        <button type="button" onclick="closeModal('addStockModal')" class="px-4 py-2 rounded-lg border border-[#E5E7EB] text-[13px] font-medium text-[#4B5563] hover:bg-gray-50 cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-semibold cursor-pointer">Simpan Stok</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal Edit Batch Stok (PATCH /api/v1/stocks/{id}) --}}
    <div id="editStockModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4" onclick="if(event.target===this) closeModal('editStockModal')">
        <div class="bg-white rounded-2xl w-full max-w-md border border-[#E5EAE6] shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-[#F0F2F0] flex items-center justify-between">
                <h3 class="text-[16px] font-semibold text-[#111827]">Edit Informasi Stok</h3>
                <button type="button" onclick="closeModal('editStockModal')" class="text-[#9CA3AF] hover:text-[#374151] text-xl leading-none cursor-pointer">&times;</button>
            </div>
            <form onsubmit="submitEditStock(event)" class="p-6 space-y-3.5">
                <input type="hidden" id="editBatchId">
                <div>
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Kualitas</label>
                    <input id="editQuality" type="text" required class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                </div>
                <div>
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Lokasi</label>
                    <input id="editLocation" type="text" required class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                </div>
                <div>
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Catatan</label>
                    <textarea id="editNotes" rows="2" class="w-full p-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]"></textarea>
                </div>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeModal('editStockModal')" class="px-4 py-2 rounded-lg border border-[#E5E7EB] text-[13px] font-medium text-[#4B5563] cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-semibold cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Tandai Keluar / Penyesuaian Stok Atomik (POST /api/v1/stocks/{id}/adjustments) --}}
    <div id="adjustModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4" onclick="if(event.target===this) closeModal('adjustModal')">
        <div class="bg-white rounded-2xl w-full max-w-md border border-[#E5EAE6] shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-[#F0F2F0] flex items-center justify-between">
                <h3 class="text-[16px] font-semibold text-[#111827]">Tandai Stok Keluar / Penyesuaian</h3>
                <button type="button" onclick="closeModal('adjustModal')" class="text-[#9CA3AF] hover:text-[#374151] text-xl leading-none cursor-pointer">&times;</button>
            </div>
            <form onsubmit="submitAdjustStock(event)" class="p-6 space-y-3.5">
                <input type="hidden" id="adjustBatchId">
                <p id="adjustBatchInfo" class="text-[12.5px] text-[#4B5563] bg-[#F7F8F7] rounded-xl p-3 border border-[#ECEFED]"></p>
                <div>
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Perubahan Berat (kg) — negatif (-) untuk stok keluar</label>
                    <input id="adjustDeltaKg" type="number" step="0.01" required placeholder="mis. -50 atau +25" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                </div>
                <div>
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Alasan</label>
                    <input id="adjustReason" type="text" required minlength="3" placeholder="mis. Penjualan keluar / penyesuaian timbang" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                </div>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeModal('adjustModal')" class="px-4 py-2 rounded-lg border border-[#E5E7EB] text-[13px] font-medium text-[#4B5563] cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-semibold cursor-pointer">Konfirmasi</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
let materialsCache = [];
let stocksCache = [];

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

function openAddStockModal() {
    document.getElementById('addStockForm').reset();
    document.getElementById('photoSuggestionResult').classList.add('hidden');
    openModal('addStockModal');
}

function formatDateShort(iso) {
    if (!iso) return '-';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
}

function renderQualityBadge(quality) {
    const q = String(quality || '').toLowerCase();
    if (q.includes('basah') || q.includes('kotor') || q.includes('rusak')) {
        return `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11.5px] font-medium text-[#C93636]"><span class="w-1.5 h-1.5 rounded-full bg-[#D93838]"></span>${SirkulaUI.escapeHtml(quality)}</span>`;
    }
    if (q.includes('campur') || q.includes('sedang')) {
        return `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11.5px] font-medium bg-[#FEF7E0] text-[#9A6B11]"><span class="w-1.5 h-1.5 rounded-full bg-[#C68A15]"></span>${SirkulaUI.escapeHtml(quality)}</span>`;
    }
    return `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11.5px] font-medium bg-[#E8F6EC] text-[#1F7A38] capitalize"><span class="w-1.5 h-1.5 rounded-full bg-[#2E9448]"></span>${SirkulaUI.escapeHtml(quality)}</span>`;
}

async function loadMaterials() {
    const res = await SirkulaAPI.get('/materials');
    materialsCache = res.data || [];
    document.getElementById('filterMaterial').innerHTML =
        `<option value="">Semua material</option>` +
        materialsCache.map(m => `<option value="${m.id}">${SirkulaUI.escapeHtml(m.name)}</option>`).join('');
    document.getElementById('addMaterialId').innerHTML =
        materialsCache.map(m => `<option value="${m.id}">${SirkulaUI.escapeHtml(m.name)} (${SirkulaUI.escapeHtml(m.unit)})</option>`).join('');
}

function updateKpis(batches) {
    const nowMs = Date.now();
    const staleLimitMs = 14 * 24 * 60 * 60 * 1000;

    const totalKg = batches.reduce((sum, b) => sum + Number(b.available_kg || 0), 0);
    const activeBatches = batches.filter(b => Number(b.available_kg) > 0);
    const warehouses = new Set(activeBatches.map(b => b.location).filter(Boolean));
    const readyMaterials = [...new Set(activeBatches.map(b => b.material?.name).filter(Boolean))];
    const staleBatches = batches.filter(b => {
        const ms = new Date(b.updated_at).getTime();
        return !Number.isNaN(ms) && (nowMs - ms) > staleLimitMs;
    });

    document.getElementById('invKpiTotalKg').textContent = SirkulaUI.formatKg(totalKg);
    document.getElementById('invKpiEntries').textContent = `${activeBatches.length} entri stok aktif di ${warehouses.size} gudang`;

    document.getElementById('invKpiReadyKg').textContent = SirkulaUI.formatKg(totalKg);
    document.getElementById('invKpiReadyNote').textContent = readyMaterials.length > 0
        ? `${readyMaterials.join(', ')} terverifikasi`
        : 'Belum ada stok terverifikasi';

    document.getElementById('invKpiStaleCount').textContent = `${staleBatches.length} entri`;
    document.getElementById('invKpiStaleNote').textContent = staleBatches.length > 0
        ? `${staleBatches.length} Material belum diperbarui selama 14 hari`
        : 'Semua material diperbarui dalam 14 hari terakhir';
}

function renderStocksTable(list) {
    const tbody = document.getElementById('stocksTableBody');
    if (!list || list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" class="px-5 py-10 text-center text-[#6B7280]">Tidak ada entri stok ditemukan.</td></tr>`;
        return;
    }

    const nowMs = Date.now();
    const staleLimitMs = 14 * 24 * 60 * 60 * 1000;

    tbody.innerHTML = list.map(b => {
        const updatedMs = new Date(b.updated_at).getTime();
        const isStale = !Number.isNaN(updatedMs) && (nowMs - updatedMs) > staleLimitMs;
        const kgText = `${Number(b.available_kg || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 })}kg`;

        return `
            <tr class="hover:bg-[#FAFBF9]">
                <td class="px-5 py-4 font-medium text-[#111827] whitespace-nowrap">${SirkulaUI.escapeHtml(b.material?.name || '-')}</td>
                <td class="px-4 py-4 whitespace-nowrap">${renderQualityBadge(b.quality)}</td>
                <td class="px-4 py-4 text-right font-medium text-[#111827] whitespace-nowrap">${kgText}</td>
                <td class="px-4 py-4 text-[#374151] whitespace-nowrap">${SirkulaUI.escapeHtml(b.location)}</td>
                <td class="px-4 py-4 whitespace-nowrap ${isStale ? 'text-[#D94F4F]' : 'text-[#374151]'}">${formatDateShort(b.updated_at)}</td>
                <td class="px-4 py-4 text-[#374151] max-w-[260px] truncate">${SirkulaUI.escapeHtml(b.notes || '-')}</td>
                <td class="px-5 py-4 text-right whitespace-nowrap">
                    <button type="button" onclick="openEditModal(${b.id})" class="text-[12.5px] font-medium text-[#111827] hover:underline cursor-pointer">Edit</button>
                    <button type="button" onclick="openAdjustModal(${b.id})" class="ml-3 text-[12.5px] font-medium text-[#2E7D32] hover:underline cursor-pointer">Tandai Keluar</button>
                </td>
            </tr>
        `;
    }).join('');
}

function populateQualityDropdown(batches) {
    const sel = document.getElementById('filterQuality');
    const currentVal = sel.value;
    const qualities = [...new Set(batches.map(b => b.quality).filter(Boolean))];
    sel.innerHTML = `<option value="">Semua kualitas</option>` +
        qualities.map(q => `<option value="${SirkulaUI.escapeHtml(q)}">${SirkulaUI.escapeHtml(q)}</option>`).join('');
    if (qualities.includes(currentVal)) sel.value = currentVal;
}

function applyClientFilters() {
    const q = document.getElementById('filterSearch').value.trim().toLowerCase();
    const qualityFilter = document.getElementById('filterQuality').value.toLowerCase();

    const filtered = stocksCache.filter(b => {
        const matchQuality = !qualityFilter || String(b.quality || '').toLowerCase() === qualityFilter;
        const matchSearch = !q ||
            String(b.material?.name || '').toLowerCase().includes(q) ||
            String(b.location || '').toLowerCase().includes(q) ||
            String(b.notes || '').toLowerCase().includes(q);
        return matchQuality && matchSearch;
    });

    renderStocksTable(filtered);
}

async function loadStocks() {
    const matId = document.getElementById('filterMaterial').value;
    const params = new URLSearchParams({ per_page: 100 });
    if (matId) params.set('material_id', matId);

    try {
        const res = await SirkulaAPI.get(`/stocks?${params.toString()}`);
        stocksCache = res.data || [];
        updateKpis(stocksCache);
        populateQualityDropdown(stocksCache);
        applyClientFilters();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function analyzePhoto(input) {
    if (!input.files || !input.files[0]) return;
    const box = document.getElementById('photoSuggestionResult');
    box.classList.remove('hidden');
    box.textContent = 'Menganalisis foto material...';

    const fd = new FormData();
    fd.append('photo', input.files[0]);

    try {
        const res = await SirkulaAPI.post('/stocks/photo-suggestion', fd);
        const s = res.data;
        box.innerHTML = `<strong>Usulan AI:</strong> Material <strong>${SirkulaUI.escapeHtml(s.suggested_material || s.material_name || '-')}</strong>, Kualitas <strong>${SirkulaUI.escapeHtml(s.suggested_quality || s.quality || '-')}</strong>`;

        if (s.material_id) {
            document.getElementById('addMaterialId').value = String(s.material_id);
        } else if (s.suggested_material) {
            const found = materialsCache.find(m => m.name.toLowerCase() === String(s.suggested_material).toLowerCase());
            if (found) document.getElementById('addMaterialId').value = String(found.id);
        }
        if (s.suggested_quality || s.quality) {
            document.getElementById('addQuality').value = s.suggested_quality || s.quality;
        }
        SirkulaUI.toast('Saran material dari foto berhasil diterapkan.', 'success');
    } catch (err) {
        box.textContent = `Gagal menganalisis foto: ${err.message}`;
        SirkulaUI.toast(err.message, 'error');
    }
}

async function submitAddStock(e) {
    e.preventDefault();
    try {
        await SirkulaAPI.post('/stocks', {
            material_id: Number(document.getElementById('addMaterialId').value),
            quality: document.getElementById('addQuality').value.trim(),
            available_kg: Number(document.getElementById('addAvailableKg').value),
            location: document.getElementById('addLocation').value.trim(),
            notes: document.getElementById('addNotes').value.trim() || null,
        });
        closeModal('addStockModal');
        SirkulaUI.toast('Batch stok berhasil ditambahkan.', 'success');
        await loadStocks();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

function openEditModal(id) {
    const b = stocksCache.find(x => x.id === id);
    if (!b) return;
    document.getElementById('editBatchId').value = id;
    document.getElementById('editQuality').value = b.quality || '';
    document.getElementById('editLocation').value = b.location || '';
    document.getElementById('editNotes').value = b.notes || '';
    openModal('editStockModal');
}

async function submitEditStock(e) {
    e.preventDefault();
    const id = document.getElementById('editBatchId').value;
    try {
        await SirkulaAPI.patch(`/stocks/${id}`, {
            quality: document.getElementById('editQuality').value.trim(),
            location: document.getElementById('editLocation').value.trim(),
            notes: document.getElementById('editNotes').value.trim() || null,
        });
        closeModal('editStockModal');
        SirkulaUI.toast('Informasi batch stok berhasil diperbarui.', 'success');
        await loadStocks();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

function openAdjustModal(id) {
    const b = stocksCache.find(x => x.id === id);
    if (!b) return;
    document.getElementById('adjustBatchId').value = id;
    document.getElementById('adjustDeltaKg').value = '';
    document.getElementById('adjustReason').value = '';
    document.getElementById('adjustBatchInfo').innerHTML = `<strong>${SirkulaUI.escapeHtml(b.material?.name)} (${SirkulaUI.escapeHtml(b.quality)})</strong> — ${SirkulaUI.escapeHtml(b.location)}<br>Stok tersedia saat ini: <strong>${SirkulaUI.formatKg(b.available_kg)}</strong>`;
    openModal('adjustModal');
}

async function submitAdjustStock(e) {
    e.preventDefault();
    const id = document.getElementById('adjustBatchId').value;
    try {
        await SirkulaAPI.post(`/stocks/${id}/adjustments`, {
            delta_kg: Number(document.getElementById('adjustDeltaKg').value),
            reason: document.getElementById('adjustReason').value.trim(),
        });
        closeModal('adjustModal');
        SirkulaUI.toast('Stok berhasil diperbarui.', 'success');
        await loadStocks();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

document.addEventListener('DOMContentLoaded', async () => {
    try {
        await loadMaterials();
        await loadStocks();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
});
</script>
@endpush
