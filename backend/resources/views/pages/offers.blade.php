@extends('layouts.app')

@section('title', 'Penawaran & Approval')
@section('page_title', 'Penawaran Penjualan & Approval')
@section('page_subtitle', 'Kelola siklus draft, persetujuan manusia (human-in-the-loop), pengiriman manual, hingga konfirmasi transaksi atomik')

@section('header_actions')
    <a href="{{ route('matches') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-semibold transition">
        + Buat via Matching
    </a>
@endsection

@section('content')
    <div class="space-y-4">
        {{-- Filter Status --}}
        <div class="bg-white rounded-2xl border border-[#E4ECE5] p-3.5 flex flex-wrap items-center gap-2">
            @php
                $statuses = [
                    '' => 'Semua Status',
                    'draft' => 'Draft',
                    'pending_approval' => 'Menunggu Approval',
                    'approved' => 'Disetujui',
                    'sent_manual' => 'Terkirim Manual',
                    'completed' => 'Selesai',
                    'rejected' => 'Ditolak',
                ];
            @endphp
            @foreach ($statuses as $val => $lbl)
                <button type="button" onclick="setStatusFilter('{{ $val }}')" data-status-btn="{{ $val }}" class="status-filter-btn px-3 py-1.5 rounded-xl text-[12.5px] font-medium transition cursor-pointer {{ $val === '' ? 'bg-[#1F5C24] text-white' : 'bg-[#F4F7F4] text-[#4B5563] hover:bg-[#EAF3EB]' }}">
                    {{ $lbl }}
                </button>
            @endforeach
        </div>

        {{-- Daftar Penawaran --}}
        <div id="offersList" class="space-y-4">
            <div class="bg-white rounded-2xl border border-[#E4ECE5] p-8 text-center text-[13px] text-[#6B7280]">
                Memuat daftar penawaran...
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
let currentStatusFilter = '';

function setStatusFilter(status) {
    currentStatusFilter = status;
    document.querySelectorAll('.status-filter-btn').forEach(btn => {
        const active = btn.dataset.statusBtn === status;
        btn.className = `status-filter-btn px-3 py-1.5 rounded-xl text-[12.5px] font-medium transition cursor-pointer ${active ? 'bg-[#1F5C24] text-white' : 'bg-[#F4F7F4] text-[#4B5563] hover:bg-[#EAF3EB]'}`;
    });
    loadOffers();
}

async function loadOffers() {
    const container = document.getElementById('offersList');
    const params = new URLSearchParams({ per_page: 50 });
    if (currentStatusFilter) params.set('status', currentStatusFilter);

    try {
        const res = await SirkulaAPI.get(`/sales-offers?${params.toString()}`);
        const offers = res.data || [];
        if (offers.length === 0) {
            container.innerHTML = `<div class="bg-white rounded-2xl border border-[#E4ECE5] p-10 text-center text-[13px] text-[#6B7280]">Belum ada penawaran pada filter ini.</div>`;
            return;
        }

        container.innerHTML = offers.map(o => `
            <div class="bg-white rounded-2xl border border-[#E4ECE5] p-5 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-[15.5px] font-bold text-[#111827]">Penawaran #${o.id} &middot; ${SirkulaUI.escapeHtml(o.buyer?.name || 'Pengepul')}</h3>
                            ${SirkulaUI.statusBadge(o.status)}
                            <span class="text-[11.5px] px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 font-medium">v${o.version}</span>
                        </div>
                        <p class="text-[12.5px] text-[#6B7280] mt-1">
                            Batch #${o.batch_id} (${SirkulaUI.escapeHtml(o.batch?.material?.name || '-')} · ${SirkulaUI.escapeHtml(o.batch?.quality || '-')}) &middot; Volume: <strong>${SirkulaUI.formatKg(o.quantity_kg)}</strong>
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="text-[11px] uppercase tracking-wider text-[#6B7280]">Estimasi Bersih</p>
                        <p class="text-[19px] font-bold text-[#1F5C24]">${SirkulaUI.formatRupiah(o.net_amount)}</p>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-[#FAFBF9] rounded-xl p-3.5 border border-[#EEF2EE] text-[12.5px]">
                    <div>
                        <p class="text-[#6B7280]">Harga / kg</p>
                        <p class="font-semibold text-[#111827]">${SirkulaUI.formatRupiah(o.price_per_kg)}</p>
                    </div>
                    <div>
                        <p class="text-[#6B7280]">Gross</p>
                        <p class="font-semibold text-[#111827]">${SirkulaUI.formatRupiah(o.gross_amount)}</p>
                    </div>
                    <div>
                        <p class="text-[#6B7280]">Biaya Angkut</p>
                        <p class="font-semibold text-[#111827]">${o.transport_cost !== null ? SirkulaUI.formatRupiah(o.transport_cost) : 'Belum diisi'}</p>
                    </div>
                    <div>
                        <p class="text-[#6B7280]">Biaya Lainnya</p>
                        <p class="font-semibold text-[#111827]">${SirkulaUI.formatRupiah(o.other_costs)}</p>
                    </div>
                </div>

                ${o.draft_message ? `
                    <div class="rounded-xl bg-[#F7FAF7] border border-[#E4ECE5] p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-[#5B705D] mb-1">Draft Pesan Penawaran</p>
                        <p class="text-[12.5px] text-[#374151] whitespace-pre-wrap">${SirkulaUI.escapeHtml(o.draft_message)}</p>
                    </div>
                ` : ''}

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[#F0F4F0]">
                    <span class="text-[11.5px] text-[#6B7280]">Diperbarui: ${SirkulaUI.formatDate(o.updated_at)}</span>
                    <div class="flex flex-wrap items-center gap-2">
                        ${o.status === 'draft' || o.status === 'rejected' ? `
                            <button type="button" onclick="requestApproval(${o.id}, ${o.version})" class="px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-[12.5px] font-semibold cursor-pointer">
                                Ajukan Approval
                            </button>
                        ` : ''}
                        ${o.status === 'pending_approval' ? `
                            <button type="button" onclick="approveOffer(${o.id}, ${o.version})" class="px-3.5 py-2 rounded-xl bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[12.5px] font-semibold cursor-pointer">
                                Setujui (Approve)
                            </button>
                            <button type="button" onclick="rejectOffer(${o.id}, ${o.version})" class="px-3.5 py-2 rounded-xl border border-red-200 bg-red-50 hover:bg-red-100 text-red-700 text-[12.5px] font-semibold cursor-pointer">
                                Tolak
                            </button>
                        ` : ''}
                        ${o.status === 'approved' ? `
                            <button type="button" onclick="markSent(${o.id})" class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-[12.5px] font-semibold cursor-pointer">
                                Tandai Terkirim Manual
                            </button>
                        ` : ''}
                        ${o.status === 'approved' || o.status === 'sent_manual' || o.status === 'accepted' ? `
                            <button type="button" onclick="confirmOffer(${o.id}, ${o.quantity_kg})" class="px-3.5 py-2 rounded-xl bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[12.5px] font-semibold cursor-pointer">
                                Konfirmasi Transaksi
                            </button>
                        ` : ''}
                    </div>
                </div>
            </div>
        `).join('');
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function requestApproval(id, version) {
    try {
        await SirkulaAPI.post(`/sales-offers/${id}/request-approval`, { offer_version: version });
        SirkulaUI.toast(`Penawaran #${id} diajukan untuk approval.`);
        await loadOffers();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function approveOffer(id, version) {
    const notes = prompt('Catatan persetujuan (opsional):', 'Disetujui oleh pengelola');
    if (notes === null) return;
    try {
        await SirkulaAPI.post(`/sales-offers/${id}/approve`, { offer_version: version, notes });
        SirkulaUI.toast(`Penawaran #${id} disetujui.`);
        await loadOffers();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function rejectOffer(id, version) {
    const notes = prompt('Alasan penolakan:', 'Perlu revisi harga');
    if (notes === null) return;
    try {
        await SirkulaAPI.post(`/sales-offers/${id}/reject`, { offer_version: version, notes });
        SirkulaUI.toast(`Penawaran #${id} ditolak.`, 'warning');
        await loadOffers();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function markSent(id) {
    try {
        await SirkulaAPI.post(`/sales-offers/${id}/mark-sent`, {});
        SirkulaUI.toast(`Penawaran #${id} ditandai terkirim manual.`);
        await loadOffers();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function confirmOffer(id, defaultQty) {
    const actualInput = prompt(`Konfirmasi transaksi Penawaran #${id}.\nMasukkan berat aktual terjual (kg):`, String(defaultQty));
    if (actualInput === null) return;
    const actualQty = Number(actualInput);
    if (!actualQty || actualQty <= 0) {
        SirkulaUI.toast('Berat aktual harus lebih dari 0 kg.', 'error');
        return;
    }

    const idempotencyKey = `web-confirm-${id}-${Date.now()}`;
    try {
        await SirkulaAPI.post(`/sales-offers/${id}/confirm`, {
            actual_quantity_kg: actualQty,
            idempotency_key: idempotencyKey,
        });
        SirkulaUI.toast(`Transaksi Penawaran #${id} berhasil dikonfirmasi & stok diperbarui!`);
        await loadOffers();
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

document.addEventListener('DOMContentLoaded', loadOffers);
</script>
@endpush
