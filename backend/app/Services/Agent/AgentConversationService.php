<?php

namespace App\Services\Agent;

use App\Exceptions\DomainConflictException;
use App\Models\AgentMessage;
use App\Models\AgentRun;
use App\Models\SalesOffer;
use App\Models\User;
use App\Services\AuditService;
use App\Services\SalesOfferService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class AgentConversationService
{
    public function __construct(
        private readonly AgentLlmClient $llmClient,
        private readonly SalesOfferService $salesOffers,
        private readonly AuditService $audit,
    ) {}

    public function answerFollowUp(User $user, AgentRun $run, string $question, callable $spawnNewRun): array
    {
        $maxMessages = (int) config('sirkula.agent.max_messages_per_run', 20);
        if ($run->messages()->count() >= $maxMessages) {
            throw new DomainConflictException("Batas percakapan per run ({$maxMessages} pesan) tercapai.");
        }

        $question = trim($question);
        if (mb_strlen($question) > 500) {
            throw ValidationException::withMessages([
                'question' => ['Pertanyaan maksimal 500 karakter.'],
            ]);
        }

        AgentMessage::create([
            'run_id' => $run->id,
            'role' => 'user',
            'content' => $question,
            'created_at' => now(),
        ]);

        // Detect if user asks for a what-if new quantity scenario (e.g. "kalau 200 kg bagaimana?")
        if ($newQty = $this->detectWhatIfQuantity($question)) {
            $newRun = $spawnNewRun($user, [
                'instruction' => $run->instruction." (uji skenario {$newQty} kg: {$question})",
                'stock_id' => $run->stock_id,
                'quantity_kg' => $newQty,
            ]);

            $answerText = "Saya menjalankan analisis baru (Run #{$newRun->id}) untuk skenario {$newQty} kg sesuai pertanyaan Anda.";
            AgentMessage::create([
                'run_id' => $run->id,
                'role' => 'assistant',
                'content' => $answerText,
                'meta_json' => ['new_intent' => true, 'spawned_run_id' => $newRun->id],
                'created_at' => now(),
            ]);

            return [
                'answer' => $answerText,
                'new_intent' => true,
                'spawned_run' => $newRun,
                'messages' => $run->messages()->get(),
            ];
        }

        $answerText = $this->generateGroundedAnswer($run, $question);

        AgentMessage::create([
            'run_id' => $run->id,
            'role' => 'assistant',
            'content' => $answerText,
            'meta_json' => ['new_intent' => false],
            'created_at' => now(),
        ]);

        return [
            'answer' => $answerText,
            'new_intent' => false,
            'spawned_run' => null,
            'messages' => $run->messages()->get(),
        ];
    }

    public function classifyUserReply(AgentRun $run, string $replyText): array
    {
        $options = $run->result_json['ranked_options'] ?? [];

        if ($this->llmClient->isExternalProviderEnabled()) {
            try {
                $raw = $this->llmClient->chatJson([
                    [
                        'role' => 'system',
                        'content' => implode("\n", [
                            'Klasifikasikan balasan pengguna terhadap hasil Agent SIRKULA ke JSON ketat.',
                            'action: "select_buyer" | "provide_quantity" | "new_search" | "question" | "cancel"',
                            'Field: action, buyer_offer_id (integer|null, harus dari ranked_options), quantity_kg (number|null), question (string|null).',
                        ]),
                    ],
                    [
                        'role' => 'user',
                        'content' => json_encode([
                            'reply' => $replyText,
                            'ranked_options' => array_map(fn (array $o) => [
                                'buyer_offer_id' => $o['buyer_offer_id'] ?? null,
                                'buyer_name' => $o['buyer_name'] ?? null,
                            ], $options),
                        ]),
                    ],
                ], ['timeout' => 10, 'temperature' => 0.1]);

                $action = (string) ($raw['action'] ?? '');
                if (in_array($action, ['select_buyer', 'provide_quantity', 'new_search', 'question', 'cancel'], true)) {
                    $validIds = array_column($options, 'buyer_offer_id');
                    $selectedId = isset($raw['buyer_offer_id']) && in_array((int) $raw['buyer_offer_id'], $validIds, true)
                        ? (int) $raw['buyer_offer_id']
                        : null;

                    return [
                        'action' => $action,
                        'buyer_offer_id' => $selectedId,
                        'quantity_kg' => isset($raw['quantity_kg']) && is_numeric($raw['quantity_kg']) ? (float) $raw['quantity_kg'] : null,
                        'question' => $raw['question'] ?? $replyText,
                    ];
                }
            } catch (Throwable) {
                // Fall back to deterministic classifier below
            }
        }

        return $this->classifyDeterministic($run, $replyText, $options);
    }

    public function analyzeBuyerReply(User $user, AgentRun $run, string $text): array
    {
        $text = trim($text);
        $extracted = null;
        $llmError = null;

        if ($this->llmClient->isExternalProviderEnabled()) {
            try {
                $extracted = $this->llmClient->chatJson([
                    [
                        'role' => 'system',
                        'content' => implode("\n", [
                            'Ekstrak balasan pengepul (WhatsApp/chat) menjadi JSON ketat.',
                            'Field: intent ("accept"|"counter_offer"|"reject"|"schedule"|"question"), offered_price_per_kg (number|null), pickup_by ("buyer"|"seller"|null), transport_cost (number|null), schedule_note (string|null), notes (string).',
                        ]),
                    ],
                    ['role' => 'user', 'content' => $text],
                ], ['timeout' => 10, 'temperature' => 0.1]);
            } catch (Throwable $e) {
                $llmError = $this->llmClient->sanitizeError($e->getMessage());
            }
        }

        if (! is_array($extracted)) {
            $extracted = $this->extractBuyerReplyDeterministic($text);
        }

        $offerId = $run->pending_offer_id ?? ($run->result_json['draft_offer']['offer_id'] ?? null);
        $proposedAction = $this->mapReplyToProposedAction($extracted, $offerId);

        $this->audit->record($user->bank_id, $user->id, 'agent_run', $run->id, 'buyer_reply_analyzed', [
            'intent' => $extracted['intent'] ?? 'question',
            'proposed_action' => $proposedAction['action'],
            'offer_id' => $offerId,
        ]);

        return [
            'extracted' => $extracted,
            'proposed_action' => $proposedAction,
            'requires_confirmation' => true,
            'offer_id' => $offerId,
            'simulation' => (bool) config('sirkula.simulation_mode', true),
            'llm_error' => $llmError,
        ];
    }

    public function applyBuyerReply(User $user, int $offerId, string $action, array $payload, ?string $idempotencyKey = null): array
    {
        $offer = $this->salesOffers->getOffer($user, $offerId);

        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $existing = DB::table('audit_events')
                ->where('bank_id', $user->bank_id)
                ->where('entity_type', 'sales_offer')
                ->where('entity_id', $offer->id)
                ->where('event', 'buyer_reply_applied')
                ->where('metadata->idempotency_key', trim($idempotencyKey))
                ->first();

            if ($existing) {
                return [
                    'offer' => $offer,
                    'applied_action' => $action,
                    'idempotent_replay' => true,
                ];
            }
        }

        $updatedOffer = match ($action) {
            'update_offer_terms' => $this->salesOffers->updateDraft($user, $offer->id, array_filter([
                'price_per_kg' => $payload['price_per_kg'] ?? null,
                'transport_cost' => array_key_exists('transport_cost', $payload) ? $payload['transport_cost'] : null,
                'quantity_kg' => $payload['quantity_kg'] ?? null,
            ], fn ($v) => $v !== null)),
            'mark_accepted' => $this->markAccepted($user, $offer),
            'mark_rejected' => $this->salesOffers->reject($user, $offer->id, $offer->version, $payload['notes'] ?? 'Ditolak oleh pengepul')['offer'],
            'add_note' => $this->addScheduleNote($offer, $payload['schedule_note'] ?? ($payload['notes'] ?? '')),
            default => throw ValidationException::withMessages([
                'action' => ["Aksi '{$action}' tidak dikenali."],
            ]),
        };

        $this->audit->record($user->bank_id, $user->id, 'sales_offer', $offer->id, 'buyer_reply_applied', [
            'action' => $action,
            'payload' => $payload,
            'idempotency_key' => $idempotencyKey,
        ]);

        return [
            'offer' => $updatedOffer,
            'applied_action' => $action,
            'idempotent_replay' => false,
        ];
    }

    private function markAccepted(User $user, SalesOffer $offer): SalesOffer
    {
        if (! in_array($offer->status, [SalesOffer::STATUS_SENT_MANUAL, SalesOffer::STATUS_APPROVED], true)) {
            throw new DomainConflictException("Penawaran berstatus {$offer->status} belum dapat ditandai diterima pengepul.");
        }

        $offer->status = SalesOffer::STATUS_ACCEPTED;
        $offer->save();

        return $this->salesOffers->getOffer($user, $offer->id);
    }

    private function addScheduleNote(SalesOffer $offer, string $note): SalesOffer
    {
        $clean = trim($note);
        if ($clean !== '') {
            $snapshot = $offer->snapshot_json ?? [];
            $snapshot['buyer_schedule_note'] = $clean;
            $offer->snapshot_json = $snapshot;
            $offer->save();
        }

        return $offer->fresh(['buyer', 'batch.material', 'buyerOffer', 'approvals', 'transaction']);
    }

    private function generateGroundedAnswer(AgentRun $run, string $question): string
    {
        $result = $run->result_json ?? [];
        $steps = $run->steps()->get(['step_number', 'tool_name', 'status', 'output_summary'])->toArray();

        if ($this->llmClient->isExternalProviderEnabled()) {
            try {
                $res = $this->llmClient->chatWithTools([
                    [
                        'role' => 'system',
                        'content' => 'Jawab pertanyaan pengguna HANYA berdasarkan fakta JSON hasil run dan langkah tool SIRKULA yang diberikan. DILARANG mengarang angka, pembeli, atau klaim baru, dan DILARANG memakai karakter em dash.',
                    ],
                    [
                        'role' => 'user',
                        'content' => json_encode([
                            'question' => $question,
                            'result_json' => $result,
                            'steps' => $steps,
                        ]),
                    ],
                ], [], ['temperature' => 0.1, 'timeout' => 10]);

                $text = trim((string) ($res['content'] ?? ''));
                if ($text !== '') {
                    return $text;
                }
            } catch (Throwable) {
                // Fall back to deterministic grounded answer
            }
        }

        return $this->buildDeterministicGroundedAnswer($result, $question);
    }

    private function buildDeterministicGroundedAnswer(array $result, string $question): string
    {
        $lower = mb_strtolower($question);
        $options = $result['ranked_options'] ?? [];
        $ineligible = $result['ineligible_candidates'] ?? [];

        if (str_contains($lower, 'tidak masuk') || str_contains($lower, 'gagal') || str_contains($lower, 'ditolak') || str_contains($lower, 'pengepul d')) {
            if ($ineligible === []) {
                return 'Semua kandidat yang ditemukan untuk material ini memenuhi syarat.';
            }
            $parts = array_map(
                fn (array $c) => "{$c['buyer_name']}: ".implode('; ', $c['ineligible_reasons'] ?? []),
                $ineligible
            );

            return 'Kandidat yang tidak lolos syarat: '.implode(' | ', $parts).'.';
        }

        if (str_contains($lower, 'belum lengkap') || str_contains($lower, 'kosong')) {
            $incomplete = array_filter($options, fn (array $o) => empty($o['data_complete']));
            if ($incomplete === []) {
                return 'Seluruh kandidat layak pada hasil ini memiliki data biaya angkut yang lengkap.';
            }
            $names = array_map(fn (array $o) => $o['buyer_name'], $incomplete);

            return 'Kandidat dengan data biaya belum lengkap: '.implode(', ', $names).'.';
        }

        if (str_contains($lower, 'selisih') && count($options) >= 2) {
            $first = $options[0];
            $second = $options[1];
            if ($first['net'] !== null && $second['net'] !== null) {
                $diff = number_format(abs((float) $first['net'] - (float) $second['net']), 0, ',', '.');

                return "Selisih estimasi nilai bersih antara {$first['buyer_name']} (Rp ".number_format((float) $first['net'], 0, ',', '.').") dan {$second['buyer_name']} (Rp ".number_format((float) $second['net'], 0, ',', '.').") adalah Rp {$diff}.";
            }
        }

        return (string) ($result['summary'] ?? 'Belum ada ringkasan hasil yang tersedia untuk pertanyaan tersebut.');
    }

    private function detectWhatIfQuantity(string $question): ?float
    {
        $lower = mb_strtolower($question);
        if ((str_contains($lower, 'kalau') || str_contains($lower, 'jika') || str_contains($lower, 'misal') || str_contains($lower, 'ganti'))
            && preg_match('/(\d+(?:[.,]\d+)?)\s*(?:kg|kilo)\b/i', $lower, $m)
        ) {
            return (float) str_replace(',', '.', $m[1]);
        }

        return null;
    }

    private function classifyDeterministic(AgentRun $run, string $replyText, array $options): array
    {
        $lower = mb_strtolower(trim($replyText));

        if (in_array($lower, ['batal', 'cancel', 'batalkan', 'tidak jadi'], true)) {
            return ['action' => 'cancel'];
        }

        if (str_contains($lower, '?') || str_starts_with($lower, 'kenapa') || str_starts_with($lower, 'mengapa') || str_starts_with($lower, 'berapa')) {
            return ['action' => 'question', 'question' => $replyText];
        }

        foreach ($options as $opt) {
            $nameLower = mb_strtolower((string) ($opt['buyer_name'] ?? ''));
            $shortName = trim(str_ireplace('(simulasi)', '', $nameLower));
            if ($nameLower !== '' && (str_contains($lower, $nameLower) || ($shortName !== '' && str_contains($lower, $shortName)))) {
                return [
                    'action' => 'select_buyer',
                    'buyer_offer_id' => (int) $opt['buyer_offer_id'],
                ];
            }
        }

        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(?:kg|kilo)\b/i', $lower, $m)) {
            $qty = (float) str_replace(',', '.', $m[1]);
            if (str_contains($lower, 'ganti') || str_contains($lower, 'ubah')) {
                return ['action' => 'new_search', 'quantity_kg' => $qty];
            }

            return ['action' => 'provide_quantity', 'quantity_kg' => $qty];
        }

        return ['action' => 'question', 'question' => $replyText];
    }

    private function extractBuyerReplyDeterministic(string $text): array
    {
        $lower = mb_strtolower($text);
        $intent = 'question';
        $offeredPrice = null;
        $pickupBy = null;
        $transportCost = null;
        $scheduleNote = null;

        if (str_contains($lower, 'tolak') || str_contains($lower, 'tidak bisa') || str_contains($lower, 'maaf penuh') || str_contains($lower, 'batal')) {
            $intent = 'reject';
        } elseif (str_contains($lower, 'ambil sendiri') || str_contains($lower, 'jemput sendiri')) {
            $pickupBy = 'buyer';
            $transportCost = 0.0;
        }

        if (preg_match('/(\d[\d.]*)\s*(?:\/kg|per\s*kg)?/i', $lower, $m)) {
            $numStr = str_replace('.', '', $m[1]);
            if (is_numeric($numStr) && (float) $numStr >= 500) {
                $offeredPrice = (float) $numStr;
                if ($intent !== 'reject') {
                    $intent = 'counter_offer';
                }
            }
        }

        if (preg_match('/(senin|selasa|rabu|kamis|jumat|sabtu|minggu|besok|lusa)/i', $lower, $dayMatch)) {
            $scheduleNote = 'Jadwal disebut pengepul: '.$dayMatch[1];
            if ($intent === 'question') {
                $intent = 'schedule';
            }
        }

        if ($intent === 'question' && (str_contains($lower, 'oke') || str_contains($lower, 'setuju') || str_contains($lower, 'deal') || str_contains($lower, 'bisa'))) {
            $intent = 'accept';
        }

        return [
            'intent' => $intent,
            'offered_price_per_kg' => $offeredPrice,
            'pickup_by' => $pickupBy,
            'transport_cost' => $transportCost,
            'schedule_note' => $scheduleNote,
            'notes' => $text,
        ];
    }

    private function mapReplyToProposedAction(array $extracted, ?int $offerId): array
    {
        $intent = $extracted['intent'] ?? 'question';

        if ($intent === 'counter_offer' || isset($extracted['offered_price_per_kg']) || isset($extracted['transport_cost'])) {
            $payload = [];
            if (! empty($extracted['offered_price_per_kg'])) {
                $payload['price_per_kg'] = (float) $extracted['offered_price_per_kg'];
            }
            if (array_key_exists('transport_cost', $extracted) && $extracted['transport_cost'] !== null) {
                $payload['transport_cost'] = (float) $extracted['transport_cost'];
            }

            return [
                'action' => 'update_offer_terms',
                'offer_id' => $offerId,
                'label' => 'Perbarui harga/biaya pada draft penawaran (versi akan naik & butuh approval baru jika sudah disetujui)',
                'payload' => $payload,
            ];
        }

        if ($intent === 'accept') {
            return [
                'action' => 'mark_accepted',
                'offer_id' => $offerId,
                'label' => 'Tandai penawaran diterima pengepul',
                'payload' => [],
            ];
        }

        if ($intent === 'reject') {
            return [
                'action' => 'mark_rejected',
                'offer_id' => $offerId,
                'label' => 'Tandai penawaran ditolak pengepul',
                'payload' => ['notes' => $extracted['notes'] ?? 'Ditolak pengepul'],
            ];
        }

        return [
            'action' => 'add_note',
            'offer_id' => $offerId,
            'label' => 'Simpan catatan jadwal/balasan pengepul',
            'payload' => ['schedule_note' => $extracted['schedule_note'] ?? ($extracted['notes'] ?? '')],
        ];
    }
}
