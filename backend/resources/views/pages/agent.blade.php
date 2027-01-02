@extends('layouts.app')

@section('title', 'AI Agent Sirkula')
@section('page_title', 'AI Agent Koordinasi Sirkula')
@section('page_subtitle', 'Berikan instruksi bahasa Indonesia untuk mencocokkan stok, menyiapkan draft penawaran, atau menganalisis balasan pengepul')

@section('content')
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
        {{-- Kolom Kiri: Input Instruksi & Riwayat Run --}}
        <div class="xl:col-span-5 space-y-5">
            <section class="bg-white rounded-2xl border border-[#E4ECE5] p-5">
                <h2 class="text-[15px] font-bold text-[#111827] mb-1">Jalankan Instruksi Baru</h2>
                <p class="text-[12px] text-[#6B7280] mb-3">Contoh: "Jual 150 kg PET bersih ke pengepul dengan nilai bersih tertinggi"</p>

                <form id="agentForm" onsubmit="startAgentRun(event)" class="space-y-3">
                    <textarea id="agentInstruction" rows="3" required minlength="3" placeholder="Tulis instruksi operasional Anda di sini..." class="w-full p-3.5 rounded-xl border border-[#E5E7EB] text-[13.5px] focus:outline-none focus:border-[#1F5C24] focus:ring-2 focus:ring-[#1F5C24]/15"></textarea>

                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" onclick="usePrompt('Jual 150 kg PET bersih ke pengepul dengan nilai bersih tertinggi')" class="px-2.5 py-1 rounded-lg bg-[#F3F7F4] hover:bg-[#EAF3EB] text-[11.5px] text-[#1F5C24] font-medium cursor-pointer">
                            Jual 150 kg PET bersih
                        </button>
                        <button type="button" onclick="usePrompt('Carikan pengepul terbaik untuk 80 kg Kardus kering')" class="px-2.5 py-1 rounded-lg bg-[#F3F7F4] hover:bg-[#EAF3EB] text-[11.5px] text-[#1F5C24] font-medium cursor-pointer">
                            Match 80 kg Kardus kering
                        </button>
                    </div>

                    <div class="flex items-center gap-2 pt-1">
                        <button type="button" onclick="previewIntent()" class="px-3.5 py-2.5 rounded-xl border border-[#E5E7EB] text-[13px] font-semibold text-[#374151] hover:bg-gray-50 transition cursor-pointer">
                            Preview Intent
                        </button>
                        <button type="submit" id="btnRunAgent" class="flex-1 py-2.5 px-4 rounded-xl bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-semibold transition cursor-pointer">
                            Jalankan AI Agent
                        </button>
                    </div>
                </form>

                <div id="intentPreviewBox" class="hidden mt-3 rounded-xl bg-[#F7FAF7] border border-[#DCEBDD] p-3 text-[12px] text-[#1F5C24] overflow-x-auto"></div>
            </section>

            <section class="bg-white rounded-2xl border border-[#E4ECE5] overflow-hidden">
                <div class="px-5 py-3.5 border-b border-[#EEF2EE] flex items-center justify-between">
                    <h2 class="text-[14.5px] font-bold text-[#111827]">Riwayat Agent Run</h2>
                    <button type="button" onclick="loadRuns()" class="text-[12px] font-semibold text-[#1F5C24] hover:underline cursor-pointer">Refresh</button>
                </div>
                <div id="runsList" class="divide-y divide-[#F0F4F0] max-h-[420px] overflow-y-auto">
                    <div class="p-5 text-[13px] text-[#6B7280] text-center">Memuat riwayat...</div>
                </div>
            </section>
        </div>

        {{-- Kolom Kanan: Detail Run, Steps, Klarifikasi, Q&A & Balasan Pengepul --}}
        <div class="xl:col-span-7">
            <section id="runDetailPanel" class="bg-white rounded-2xl border border-[#E4ECE5] p-6 min-h-[520px]">
                <div class="h-full flex flex-col items-center justify-center text-center py-16 text-[#6B7280]">
                    <div class="w-12 h-12 rounded-2xl bg-[#EAF3EB] text-[#1F5C24] flex items-center justify-center mb-3">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>
                    </div>
                    <p class="text-[14px] font-semibold text-[#111827]">Pilih atau jalankan Agent Run</p>
                    <p class="text-[12.5px] mt-1 max-w-sm">Detail langkah tool-calling, klarifikasi human-in-the-loop, dan tanya-jawab lanjutan akan tampil di sini.</p>
                </div>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
<script>
let selectedRunId = null;

function usePrompt(text) {
    document.getElementById('agentInstruction').value = text;
}

async function previewIntent() {
    const instruction = document.getElementById('agentInstruction').value.trim();
    if (instruction.length < 3) {
        SirkulaUI.toast('Tulis instruksi minimal 3 karakter.', 'warning');
        return;
    }
    const box = document.getElementById('intentPreviewBox');
    box.classList.remove('hidden');
    box.textContent = 'Memproses intent...';
    try {
        const res = await SirkulaAPI.post('/agent/parse-intent', { instruction });
        box.innerHTML = `<p class="font-semibold mb-1">Hasil Parse Intent:</p><pre class="text-[11.5px] whitespace-pre-wrap">${SirkulaUI.escapeHtml(JSON.stringify(res.data, null, 2))}</pre>`;
    } catch (err) {
        box.textContent = err.message;
        SirkulaUI.toast(err.message, 'error');
    }
}

async function startAgentRun(e) {
    e.preventDefault();
    const instruction = document.getElementById('agentInstruction').value.trim();
    const btn = document.getElementById('btnRunAgent');
    btn.disabled = true;
    btn.textContent = 'Menjalankan...';

    try {
        const res = await SirkulaAPI.post('/agent/runs', { instruction });
        const run = res.data;
        SirkulaUI.toast(`Agent Run #${run.run_id || run.id} berhasil dijalankan.`);
        await loadRuns();
        await selectRun(run.run_id || run.id);
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Jalankan AI Agent';
    }
}

async function loadRuns() {
    const list = document.getElementById('runsList');
    try {
        const res = await SirkulaAPI.get('/agent/runs?per_page=20');
        const runs = res.data || [];
        if (runs.length === 0) {
            list.innerHTML = `<div class="p-6 text-[13px] text-[#6B7280] text-center">Belum ada Agent Run.</div>`;
            return;
        }
        list.innerHTML = runs.map(r => `
            <button type="button" onclick="selectRun(${r.id})" class="w-full text-left px-5 py-3.5 hover:bg-[#FAFBF9] transition cursor-pointer ${selectedRunId === r.id ? 'bg-[#F3F8F4]' : ''}">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12px] font-bold text-[#1F5C24]">Run #${r.id}</span>
                    ${SirkulaUI.statusBadge(r.status)}
                </div>
                <p class="text-[13px] font-medium text-[#111827] mt-1 line-clamp-2">${SirkulaUI.escapeHtml(r.instruction)}</p>
                <p class="text-[11px] text-[#6B7280] mt-1">${SirkulaUI.formatDate(r.created_at)}</p>
            </button>
        `).join('');
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function selectRun(id) {
    selectedRunId = id;
    const panel = document.getElementById('runDetailPanel');
    panel.innerHTML = `<p class="text-[13px] text-[#6B7280]">Memuat detail Run #${id}...</p>`;
    try {
        const res = await SirkulaAPI.get(`/agent/runs/${id}`);
        const run = res.data;
        renderRunDetail(run);
        loadRuns();
    } catch (err) {
        panel.innerHTML = `<p class="text-red-600 text-[13px]">${SirkulaUI.escapeHtml(err.message)}</p>`;
    }
}

function renderRunDetail(run) {
    const panel = document.getElementById('runDetailPanel');
    const steps = run.steps || [];
    const messages = run.messages || [];

    panel.innerHTML = `
        <div class="space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3 pb-4 border-b border-[#EEF2EE]">
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="text-[17px] font-bold text-[#111827]">Agent Run #${run.id}</h3>
                        ${SirkulaUI.statusBadge(run.status)}
                    </div>
                    <p class="text-[13.5px] text-[#374151] mt-1">${SirkulaUI.escapeHtml(run.instruction)}</p>
                </div>
                ${run.pending_offer_id ? `
                    <a href="{{ route('offers') }}" class="px-3.5 py-2 rounded-xl bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[12.5px] font-semibold">
                        Tinjau Penawaran #${run.pending_offer_id} &rarr;
                    </a>
                ` : ''}
            </div>

            ${run.status === 'needs_input' && run.pending_question ? `
                <div class="rounded-xl bg-amber-50 border border-amber-200 p-4 space-y-3">
                    <p class="text-[13px] font-semibold text-amber-900">Agent memerlukan klarifikasi:</p>
                    <p class="text-[13px] text-amber-800">${SirkulaUI.escapeHtml(run.pending_question)}</p>
                    <form onsubmit="submitRunInput(event, ${run.id})" class="flex gap-2">
                        <input id="clarificationAnswer" type="text" required placeholder="Tulis jawaban klarifikasi..." class="flex-1 h-10 px-3 rounded-xl border border-amber-300 bg-white text-[13px] focus:outline-none focus:border-[#1F5C24]">
                        <button type="submit" class="px-4 h-10 rounded-xl bg-[#1F5C24] text-white text-[13px] font-semibold cursor-pointer">Kirim</button>
                    </form>
                </div>
            ` : ''}

            ${run.error_message ? `
                <div class="rounded-xl bg-red-50 border border-red-200 p-3.5 text-[13px] text-red-700">${SirkulaUI.escapeHtml(run.error_message)}</div>
            ` : ''}

            {{-- Langkah Tool Calling --}}
            <div>
                <h4 class="text-[13.5px] font-bold text-[#111827] mb-2.5">Langkah Eksekusi (${steps.length})</h4>
                <div class="space-y-2">
                    ${steps.length === 0 ? '<p class="text-[12.5px] text-[#6B7280]">Belum ada langkah tercatat.</p>' : steps.map(st => `
                        <div class="rounded-xl border border-[#EEF2EE] bg-[#FAFBF9] p-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[12.5px] font-semibold text-[#111827]">#${st.step_number} · ${SirkulaUI.escapeHtml(st.tool_name || st.name || 'Step')}</span>
                                <span class="text-[11px] font-medium px-2 py-0.5 rounded-full ${st.status === 'failed' ? 'bg-red-100 text-red-700' : 'bg-[#EAF3EB] text-[#1F5C24]'}">${SirkulaUI.escapeHtml(st.status)}</span>
                            </div>
                            ${st.summary ? `<p class="text-[12px] text-[#4B5563] mt-1">${SirkulaUI.escapeHtml(st.summary)}</p>` : ''}
                        </div>
                    `).join('')}
                </div>
            </div>

            {{-- Tanya Jawab Lanjutan --}}
            <div class="pt-3 border-t border-[#EEF2EE] space-y-3">
                <h4 class="text-[13.5px] font-bold text-[#111827]">Tanya Jawab & Analisis Balasan Pengepul</h4>
                ${messages.length > 0 ? `
                    <div class="space-y-2 max-h-[220px] overflow-y-auto pr-1">
                        ${messages.map(m => `
                            <div class="rounded-xl p-3 text-[12.5px] ${m.role === 'user' ? 'bg-[#EAF3EB] text-[#111827] ml-8' : 'bg-[#F7FAF7] border border-[#E4ECE5] text-[#374151] mr-8'}">
                                <p class="text-[10.5px] font-bold uppercase tracking-wider text-[#6B7280] mb-0.5">${SirkulaUI.escapeHtml(m.role)}</p>
                                <p class="whitespace-pre-wrap">${SirkulaUI.escapeHtml(m.content)}</p>
                            </div>
                        `).join('')}
                    </div>
                ` : ''}

                <form onsubmit="askRunQuestion(event, ${run.id})" class="flex gap-2">
                    <input id="askInput" type="text" required minlength="2" placeholder="Tanyakan sesuatu tentang hasil run ini..." class="flex-1 h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    <button type="submit" class="px-4 h-10 rounded-xl bg-[#1F5C24] hover:bg-[#194B1D] text-white text-[13px] font-semibold cursor-pointer">Tanya</button>
                </form>

                <form onsubmit="analyzeBuyerReply(event, ${run.id})" class="flex gap-2">
                    <input id="replyInput" type="text" required minlength="2" placeholder="Tempel pesan balasan WhatsApp pengepul untuk dianalisis..." class="flex-1 h-10 px-3 rounded-xl border border-[#E5E7EB] text-[13px] focus:outline-none focus:border-[#1F5C24]">
                    <button type="submit" class="px-4 h-10 rounded-xl bg-[#EAF3EB] text-[#1F5C24] hover:bg-[#DCEBDD] text-[13px] font-semibold cursor-pointer">Analisis Balasan</button>
                </form>
                <div id="buyerReplyAnalysisBox" class="hidden rounded-xl bg-[#F7FAF7] border border-[#DCEBDD] p-3 text-[12px] text-[#374151]"></div>
            </div>
        </div>
    `;
}

async function submitRunInput(e, id) {
    e.preventDefault();
    const answer = document.getElementById('clarificationAnswer').value.trim();
    try {
        await SirkulaAPI.post(`/agent/runs/${id}/input`, { answer });
        SirkulaUI.toast('Klarifikasi berhasil dikirim.');
        await selectRun(id);
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function askRunQuestion(e, id) {
    e.preventDefault();
    const question = document.getElementById('askInput').value.trim();
    try {
        const res = await SirkulaAPI.post(`/agent/runs/${id}/ask`, { question });
        SirkulaUI.toast('Jawaban diterima.');
        await selectRun(id);
    } catch (err) {
        SirkulaUI.toast(err.message, 'error');
    }
}

async function analyzeBuyerReply(e, id) {
    e.preventDefault();
    const text = document.getElementById('replyInput').value.trim();
    const box = document.getElementById('buyerReplyAnalysisBox');
    box.classList.remove('hidden');
    box.textContent = 'Menganalisis balasan pengepul...';
    try {
        const res = await SirkulaAPI.post(`/agent/runs/${id}/buyer-reply`, { text });
        box.innerHTML = `<p class="font-semibold text-[#1F5C24] mb-1">Hasil Analisis Balasan Pengepul:</p><pre class="text-[11.5px] whitespace-pre-wrap">${SirkulaUI.escapeHtml(JSON.stringify(res.data, null, 2))}</pre>`;
    } catch (err) {
        box.textContent = err.message;
        SirkulaUI.toast(err.message, 'error');
    }
}

document.addEventListener('DOMContentLoaded', loadRuns);
</script>
@endpush
