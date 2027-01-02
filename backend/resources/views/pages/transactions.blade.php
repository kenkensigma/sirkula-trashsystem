@extends('layouts.app')

@section('title', 'Riwayat Transaksi')
@section('page_title', 'Riwayat Transaksi Selesai')
@section('page_subtitle', 'Catatan transaksi penjualan material terkonfirmasi beserta rincian gross, biaya, dan pendapatan bersih')

@section('content')
    <div class="space-y-5">
        {{-- Ringkasan Transaksi --}}
        <section class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white rounded-2xl border border-[#E4ECE5] p-5">
                <p class="text-[12px] font-medium text-[#6B7280]">Total Transaksi</p>
                <p id="txTotalCount" class="mt-1.5 text-[24px] font-bold text-[#111827]">0</p>
            </div>
            <div class="bg-white rounded-2xl border border-[#E4ECE5] p-5">
                <p class="text-[12px] font-medium text-[#6B7280]">Total Volume Terjual</p>
                <p id="txTotalKg" class="mt-1.5 text-[24px] font-bold text-[#111827]">0 kg</p>
            </div>
            <div class="bg-white rounded-2xl border border-[#E4ECE5] p-5">
                <p class="text-[12px] font-medium text-[#6B7280]">Total Nilai Bersih</p>
                <p id="txTotalNet" class="mt-1.5 text-[24px] font-bold text-[#1F5C24]">Rp 0</p>
            </div>
        </section>

        {{-- Tabel Transaksi --}}
        <section class="bg-white rounded-2xl border border-[#E4ECE5] overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-[#F7FAF7] text-[11.5px] uppercase tracking-wider text-[#6B7280] border-b border-[#EEF2EE]">
                            <th class="px-5 py-3.5 font-semibold">ID & Penawaran</th>
                            <th class="px-4 py-3.5 font-semibold">Pengepul & Material</th>
                            <th class="px-4 py-3.5 font-semibold">Volume</th>
                            <th class="px-4 py-3.5 font-semibold">Gross</th>
                            <th class="px-4 py-3.5 font-semibold">Biaya</th>
                            <th class="px-4 py-3.5 font-semibold">Bersih (Net)</th>
                            <th class="px-5 py-3.5 font-semibold">Waktu Konfirmasi</th>
                        </tr>
                    </thead>
                    <tbody id="transactionsBody" class="divide-y divide-[#F0F4F0] text-[13px]">
                        <tr><td colspan="7" class="px-5 py-8 text-center text-[#6B7280]">Memuat riwayat transaksi...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', async () => {
    const tbody = document.getElementById('transactionsBody');
    try {
        const res = await SirkulaAPI.get('/transactions?per_page=100');
        const txs = res.data || [];

        const totalKg = txs.reduce((acc, t) => acc + Number(t.quantity_kg || 0), 0);
        const totalNet = txs.reduce((acc, t) => acc + Number(t.net || 0), 0);

        document.getElementById('txTotalCount').textContent = txs.length;
        document.getElementById('txTotalKg').textContent = SirkulaUI.formatKg(totalKg);
        document.getElementById('txTotalNet').textContent = SirkulaUI.formatRupiah(totalNet);

        if (txs.length === 0) {
            tbody.innerHTML = `<tr><td colspan="7" class="px-5 py-10 text-center text-[#6B7280]">Belum ada transaksi terkonfirmasi.</td></tr>`;
            return;
        }

        tbody.innerHTML = txs.map(t => `
            <tr class="hover:bg-[#FAFBF9]">
                <td class="px-5 py-3.5">
                    <p class="font-bold text-[#111827]">TX #${t.id}</p>
                    <p class="text-[11.5px] text-[#6B7280]">Offer #${t.offer_id}</p>
                </td>
                <td class="px-4 py-3.5">
                    <p class="font-semibold text-[#111827]">${SirkulaUI.escapeHtml(t.offer?.buyer?.name || '-')}</p>
                    <p class="text-[11.5px] text-[#6B7280]">${SirkulaUI.escapeHtml(t.offer?.batch?.material?.name || '-')}</p>
                </td>
                <td class="px-4 py-3.5 font-medium">${SirkulaUI.formatKg(t.quantity_kg)}</td>
                <td class="px-4 py-3.5">${SirkulaUI.formatRupiah(t.gross)}</td>
                <td class="px-4 py-3.5 text-[#6B7280]">${SirkulaUI.formatRupiah(t.costs)}</td>
                <td class="px-4 py-3.5 font-bold text-[#1F5C24]">${SirkulaUI.formatRupiah(t.net)}</td>
                <td class="px-5 py-3.5 text-[12px] text-[#6B7280]">${SirkulaUI.formatDate(t.confirmed_at || t.created_at)}</td>
            </tr>
        `).join('');
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
});
</script>
@endpush
