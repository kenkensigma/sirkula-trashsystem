@extends('layouts.app')

@section('title', 'Matching Nilai Bersih')
@section('page_title', 'Matching Nilai Bersih Deterministik')
@section('page_subtitle', 'Bandingkan penawaran pengepul berdasarkan nilai bersih (Gross - Biaya Angkut) dan syarat volume')

@section('content')
    <div class="space-y-5">
        {{-- Form Pencarian Match --}}
        <section class="bg-white rounded-2xl border border-[#E4ECE5] p-5">
            <form id="matchForm" onsubmit="runMatching(event)" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3.5 items-end">
                <div class="lg:col-span-4">
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Pilih Batch Stok</label>
                    <select id="matchStockId" required class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] bg-white focus:outline-none focus:border-[#1F5C24]">
                        <option value="">Memuat batch stok...</option>
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Kuantitas (kg)</label>
                    <input id="matchQty" type="number" step="0.01" min="0.01" placeholder="Otomatis penuh" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                </div>
                <div class="lg:col-span-3">
                    <label class="block text-[12px] font-semibold text-[#374151] mb-1">Tujuan Optimasi</label>
                    <select id="matchObjective" class="w-full h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] bg-white focus:outline-none focus:border-[#1F5C24]">
                        <option value="highest_net">Nilai Bersih Tertinggi (Net)</option>
                        <option value="highest_price_per_kg">Harga per Kg Tertinggi</option>
                    </select>
                </div>
                <div class="lg:col-span-3">
                    <button type="submit" class="w-full h-10 px-4 rounded-xl bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-semibold transition cursor-pointer">
                        Hitung Nilai Bersih
                    </button>
                </div>
            </form>
        </section>

        {{-- Hasil Matching --}}
        <section id="matchResultContainer" class="hidden space-y-4">
            <div id="matchMetaBanner" class="bg-white rounded-2xl border border-[#E4ECE5] p-4 flex flex-wrap items-center justify-between gap-2 text-[13px]"></div>
            <div id="matchOptionsGrid" class="grid grid-cols-1 md:grid-cols-2 gap-4"></div>
        </section>
    </div>
@endsection

@push('scripts')
<script>
let lastMatchResult = null;

async function loadStocksDropdown() {
    const res = await SirkulaAPI.get('/stocks?per_page=100');
    const batches = (res.data || []).filter(b => Number(b.available_kg) > 0);
    const sel = document.getElementById('matchStockId');

    if (batches.length === 0) {
        sel.innerHTML = `<option value="">Tidak ada stok tersedia (> 0 kg)</option>`;
        return;
    }

    sel.innerHTML = batches.map(b =>
        `<option value="${b.id}">#${b.id} ${SirkulaUI.escapeHtml(b.material?.name)} (${SirkulaUI.escapeHtml(b.quality)}) — ${SirkulaUI.formatKg(b.available_kg)} · ${SirkulaUI.escapeHtml(b.location)}</option>`
    ).join('');

    const urlStockId = new URLSearchParams(window.location.search).get('stock_id');
    if (urlStockId && batches.some(b => String(b.id) === urlStockId)) {
        sel.value = urlStockId;
        document.getElementById('matchForm').dispatchEvent(new Event('submit'));
    }
}

async function runMatching(e) {
    e.preventDefault();
    const stockId = Number(document.getElementById('matchStockId').value);
    if (!stockId) return;

    const qtyVal = document.getElementById('matchQty').value;
    const objective = document.getElementById('matchObjective').value;

    try {
        const res = await SirkulaAPI.post('/matches', {
            stock_id: stockId,
            quantity_kg: qtyVal !== '' ? Number(qtyVal) : null,
            objective,
        });
        lastMatchResult = res.data;
        renderMatchResults(lastMatchResult);
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

function renderMatchResults(data) {
    const container = document.getElementById('matchResultContainer');
    container.classList.remove('hidden');

    document.getElementById('matchMetaBanner').innerHTML = `
        <div>
            <span class="font-bold text-[#111827]">${SirkulaUI.escapeHtml(data.stock.material)} (${SirkulaUI.escapeHtml(data.stock.quality)})</span>
            <span class="text-[#6B7280] ml-2">Volume dihitung: <strong class="text-[#1F5C24]">${SirkulaUI.formatKg(data.requested_quantity_kg)}</strong></span>
        </div>
        <div class="text-[12px] text-[#6B7280]">
            Ditemukan <strong>${data.options.length}</strong> penawaran pengepul
        </div>
    `;

    const grid = document.getElementById('matchOptionsGrid');
    if (!data.options || data.options.length === 0) {
        grid.innerHTML = `<div class="col-span-full bg-white rounded-2xl border border-[#E4ECE5] p-8 text-center text-[13px] text-[#6B7280]">Belum ada pengepul dengan syarat beli untuk material ini.</div>`;
        return;
    }

    grid.innerHTML = data.options.map((opt, idx) => {
        const isBest = idx === 0 && opt.eligible && opt.data_complete;
        return `
            <div class="bg-white rounded-2xl border ${isBest ? 'border-[#1F5C24] ring-1 ring-[#1F5C24]/20' : 'border-[#E4ECE5]'} p-5 flex flex-col justify-between gap-4">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="text-[15px] font-bold text-[#111827]">${SirkulaUI.escapeHtml(opt.buyer_name)}</h3>
                                ${isBest ? `<span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-[#1F5C24] text-white">Rekomendasi Terbaik</span>` : ''}
                                ${!opt.eligible ? `<span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-50 text-red-700 border border-red-200">Tidak Lolos</span>` : ''}
                                ${opt.eligible && !opt.data_complete ? `<span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">Data Belum Lengkap</span>` : ''}
                            </div>
                            <p class="text-[12px] text-[#6B7280] mt-0.5">${SirkulaUI.escapeHtml(opt.buyer_area)} &middot; ${SirkulaUI.escapeHtml(opt.buyer_contact)}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-[11px] uppercase tracking-wider text-[#6B7280]">Nilai Bersih</p>
                            <p class="text-[18px] font-bold ${opt.net !== null ? 'text-[#1F5C24]' : 'text-amber-700'}">
                                ${opt.net !== null ? SirkulaUI.formatRupiah(opt.net) : 'Incomplete'}
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 grid grid-cols-3 gap-2 text-[12px] bg-[#FAFBF9] rounded-xl p-3 border border-[#EEF2EE]">
                        <div>
                            <p class="text-[#6B7280]">Harga/kg</p>
                            <p class="font-semibold text-[#111827]">${SirkulaUI.formatRupiah(opt.price_per_kg)}</p>
                        </div>
                        <div>
                            <p class="text-[#6B7280]">Gross</p>
                            <p class="font-semibold text-[#111827]">${SirkulaUI.formatRupiah(opt.gross)}</p>
                        </div>
                        <div>
                            <p class="text-[#6B7280]">Biaya Angkut</p>
                            <p class="font-semibold text-[#111827]">${opt.transport_cost !== null ? SirkulaUI.formatRupiah(opt.transport_cost) : 'Kosong'}</p>
                        </div>
                    </div>

                    ${opt.ineligible_reasons && opt.ineligible_reasons.length > 0 ? `
                        <ul class="mt-3 space-y-1 text-[12px] text-red-700 bg-red-50 rounded-xl p-3 border border-red-100">
                            ${opt.ineligible_reasons.map(r => `<li>&bull; ${SirkulaUI.escapeHtml(r)}</li>`).join('')}
                        </ul>
                    ` : ''}
                </div>

                <div class="flex items-center justify-between gap-2 pt-2 border-t border-[#F0F4F0]">
                    <span class="text-[11.5px] text-[#6B7280]">Syarat: ${opt.min_kg} – ${opt.max_kg ?? '∞'} kg</span>
                    ${opt.eligible ? `
                        <button type="button" onclick="createDraftFromMatch(${data.stock.id}, ${opt.buyer_offer_id}, ${data.requested_quantity_kg})" class="px-3.5 py-2 rounded-xl bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[12.5px] font-semibold transition cursor-pointer">
                            Buat Draft Penawaran
                        </button>
                    ` : `<span class="text-[12px] text-gray-400">Tidak memenuhi syarat</span>`}
                </div>
            </div>
        `;
    }).join('');
}

async function createDraftFromMatch(stockId, buyerOfferId, qty) {
    try {
        const res = await SirkulaAPI.post('/sales-offers', {
            stock_id: stockId,
            buyer_offer_id: buyerOfferId,
            quantity_kg: qty,
        });
        SirkulaUI.toast(`Draft penawaran #${res.data.id} berhasil dibuat! Mengarahkan ke Penawaran...`);
        setTimeout(() => { window.location.href = '{{ route('offers') }}'; }, 800);
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

document.addEventListener('DOMContentLoaded', loadStocksDropdown);
</script>
@endpush
