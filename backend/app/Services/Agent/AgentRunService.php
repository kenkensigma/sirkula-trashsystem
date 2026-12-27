<?php

namespace App\Services\Agent;

use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Approval;
use App\Models\SalesOffer;
use App\Models\StockBatch;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Throwable;

class AgentRunService
{
    public function __construct(
        private readonly AgentToolDispatcher $dispatcher,
        private readonly AgentLlmClient $llmClient,
        private readonly AgentIntentParser $intentParser,
        private readonly AgentConversationService $conversation,
        private readonly AuditService $audit,
    ) {}

    public function listRuns(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = AgentRun::query()
            ->with(['steps', 'messages', 'stockBatch.material', 'pendingOffer.buyer'])
            ->where('bank_id', $user->bank_id)
            ->orderByDesc('id');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->paginate($perPage);
    }

    public function getRun(User $user, int $runId): AgentRun
    {
        $run = AgentRun::with(['steps', 'messages', 'stockBatch.material', 'pendingOffer.buyer', 'pendingOffer.approvals'])
            ->findOrFail($runId);

        if ((int) $run->bank_id !== (int) $user->bank_id) {
            throw new AuthorizationException('Agent run ini bukan milik bank sampah Anda.');
        }

        return $run;
    }

    public function startRun(User $user, array $data): AgentRun
    {
        $stockId = isset($data['stock_id']) ? (int) $data['stock_id'] : null;
        if ($stockId !== null) {
            $batch = StockBatch::findOrFail($stockId);
            if ((int) $batch->bank_id !== (int) $user->bank_id) {
                throw new AuthorizationException('Stok ini bukan milik bank sampah Anda.');
            }
        }

        $run = AgentRun::create([
            'bank_id' => $user->bank_id,
            'user_id' => $user->id,
            'stock_id' => $stockId,
            'instruction' => trim((string) $data['instruction']),
            'status' => AgentRun::STATUS_RUNNING,
            'max_steps' => (int) config('sirkula.agent.max_steps', 25),
        ]);

        $this->audit->record($user->bank_id, $user->id, 'agent_run', $run->id, 'agent_run_started', [
            'stock_id' => $stockId,
        ]);

        return $this->executeAnalysisPhase($user, $run, $data);
    }

    public function provideInput(User $user, int $runId, array $input): AgentRun
    {
        $run = $this->getRun($user, $runId);

        $action = $input['action'] ?? null;
        if ($action === 'cancel') {
            $run->status = AgentRun::STATUS_CANCELLED;
            $run->pending_question = null;
            $run->save();

            return $this->getRun($user, $run->id);
        }

        if ($action === 'retry' && $run->status === AgentRun::STATUS_FAILED) {
            $run->status = AgentRun::STATUS_RUNNING;
            $run->error_message = null;
            $run->save();

            return $this->executeAnalysisPhase($user, $run, $input);
        }

        if (! in_array($run->status, [AgentRun::STATUS_NEEDS_INPUT, AgentRun::STATUS_AWAITING_APPROVAL], true)) {
            return $run;
        }

        // Direct buyer selection by ID
        if (! empty($input['selected_buyer_offer_id'])) {
            return $this->executeDraftAndApprovalPhase($user, $run, (int) $input['selected_buyer_offer_id']);
        }

        // Direct stock_id or quantity_kg clarification
        if (isset($input['stock_id']) || isset($input['quantity_kg'])) {
            $resolvedData = [];
            if (isset($input['stock_id'])) {
                $batch = StockBatch::findOrFail((int) $input['stock_id']);
                if ((int) $batch->bank_id !== (int) $user->bank_id) {
                    throw new AuthorizationException('Stok ini bukan milik bank sampah Anda.');
                }
                $run->stock_id = $batch->id;
                $run->save();
                $resolvedData['stock_id'] = $batch->id;
            }
            if (isset($input['quantity_kg'])) {
                $resolvedData['quantity_kg'] = (float) $input['quantity_kg'];
            }
            $run->status = AgentRun::STATUS_RUNNING;
            $run->pending_question = null;
            $run->save();

            return $this->executeAnalysisPhase($user, $run, $resolvedData);
        }

        // Natural language multi-turn classification on `answer`
        if (! empty($input['answer'])) {
            $answerText = trim((string) $input['answer']);
            $classified = $this->conversation->classifyUserReply($run, $answerText);

            if ($classified['action'] === 'cancel') {
                $run->status = AgentRun::STATUS_CANCELLED;
                $run->pending_question = null;
                $run->save();

                return $this->getRun($user, $run->id);
            }

            if ($classified['action'] === 'select_buyer' && ! empty($classified['buyer_offer_id'])) {
                return $this->executeDraftAndApprovalPhase($user, $run, (int) $classified['buyer_offer_id']);
            }

            if ($classified['action'] === 'question') {
                $qa = $this->conversation->answerFollowUp(
                    $user,
                    $run,
                    (string) ($classified['question'] ?? $answerText),
                    fn (User $u, array $d) => $this->startRun($u, $d)
                );

                if ($qa['spawned_run'] !== null) {
                    return $qa['spawned_run'];
                }

                $result = $run->result_json ?? [];
                $result['last_qa_answer'] = $qa['answer'];
                $run->result_json = $result;
                $run->save();

                return $this->getRun($user, $run->id);
            }

            if (in_array($classified['action'], ['provide_quantity', 'new_search'], true)) {
                $resolvedData = [];
                if (! empty($classified['quantity_kg'])) {
                    $resolvedData['quantity_kg'] = (float) $classified['quantity_kg'];
                }
                $run->instruction = $run->instruction.' | Balasan pengguna: '.$answerText;
                $run->status = AgentRun::STATUS_RUNNING;
                $run->pending_question = null;
                $run->save();

                return $this->executeAnalysisPhase($user, $run, $resolvedData);
            }
        }

        return $run;
    }

    public function askQuestion(User $user, int $runId, string $question): array
    {
        $run = $this->getRun($user, $runId);

        return $this->conversation->answerFollowUp(
            $user,
            $run,
            $question,
            fn (User $u, array $d) => $this->startRun($u, $d)
        );
    }

    public function analyzeBuyerReply(User $user, int $runId, string $text): array
    {
        $run = $this->getRun($user, $runId);

        return $this->conversation->analyzeBuyerReply($user, $run, $text);
    }

    public function syncOfferDecision(User $user, SalesOffer $offer, Approval $approval): void
    {
        $runs = AgentRun::where('bank_id', $user->bank_id)
            ->where('pending_offer_id', $offer->id)
            ->where('status', AgentRun::STATUS_AWAITING_APPROVAL)
            ->get();

        foreach ($runs as $run) {
            if ($approval->status === Approval::STATUS_APPROVED) {
                try {
                    $recorded = $this->invokeTool($user, $run, 'record_approved_offer', [
                        'approval_id' => $approval->id,
                    ]);

                    $result = $run->result_json ?? [];
                    $result['approved_offer'] = $recorded;
                    $result['summary'] = "Penawaran #{$offer->id} (v{$offer->version}) untuk {$recorded['buyer_name']} telah disetujui. Salin pesan yang tersedia dan tandai pengiriman manual setelah dikirim.";
                    $run->result_json = $result;
                    $run->status = AgentRun::STATUS_COMPLETED;
                    $run->pending_question = null;
                    $run->save();
                } catch (Throwable $e) {
                    $run->status = AgentRun::STATUS_FAILED;
                    $run->error_message = $e->getMessage();
                    $run->save();
                }
            } elseif ($approval->status === Approval::STATUS_REJECTED) {
                $result = $run->result_json ?? [];
                $result['rejected_offer_id'] = $offer->id;
                $result['summary'] = "Persetujuan untuk penawaran #{$offer->id} ditolak. Anda dapat memilih kandidat pengepul lain atau merevisi draft penawaran.";
                $run->result_json = $result;
                $run->status = AgentRun::STATUS_NEEDS_INPUT;
                $run->pending_question = 'Persetujuan ditolak. Pilih kandidat pengepul lain atau revisi draft penawaran di halaman Penawaran.';
                $run->save();
            }
        }
    }

    private function executeAnalysisPhase(User $user, AgentRun $run, array $context): AgentRun
    {
        try {
            $parsed = $this->intentParser->parse($user, $run->instruction, [
                'stock_id' => $run->stock_id ?? ($context['stock_id'] ?? null),
                'quantity_kg' => $context['quantity_kg'] ?? null,
                'area' => $context['area'] ?? null,
                'location' => $context['location'] ?? null,
            ]);

            if (! empty($parsed['unsupported_constraint'])) {
                $run->status = AgentRun::STATUS_NEEDS_INPUT;
                $run->pending_question = $parsed['question'] ?: 'Permintaan mengandung syarat yang belum didukung sistem. Jelaskan material dan jumlah kg yang ingin dicari.';
                $run->result_json = [
                    'parsed_intent' => $parsed,
                    'simulation' => (bool) config('sirkula.simulation_mode', true),
                ];
                $run->save();

                return $this->getRun($user, $run->id);
            }

            $createdStock = null;
            // Handle add_stock or add_stock_and_find_buyers
            if (in_array($parsed['intent'], ['add_stock', 'add_stock_and_find_buyers'], true) && $run->stock_id === null) {
                if (empty($parsed['material_id']) || empty($parsed['quantity_kg']) || (float) $parsed['quantity_kg'] <= 0) {
                    $run->status = AgentRun::STATUS_NEEDS_INPUT;
                    $run->pending_question = $parsed['question'] ?: 'Sebutkan jenis material (mis. PET/Kardus) dan berat dalam kg untuk ditambahkan ke inventaris.';
                    $run->result_json = [
                        'parsed_intent' => $parsed,
                        'simulation' => (bool) config('sirkula.simulation_mode', true),
                    ];
                    $run->save();

                    return $this->getRun($user, $run->id);
                }

                $createdStock = $this->invokeTool($user, $run, 'add_stock_batch', [
                    'material_id' => (int) $parsed['material_id'],
                    'quality' => (string) ($parsed['quality'] ?: 'bersih'),
                    'available_kg' => (float) $parsed['quantity_kg'],
                    'location' => (string) ($parsed['location'] ?: 'Gudang Utama'),
                ]);

                $run->stock_id = (int) $createdStock['stock_id'];
                $run->save();

                if ($parsed['intent'] === 'add_stock') {
                    $run->status = AgentRun::STATUS_COMPLETED;
                    $run->result_json = [
                        'parsed_intent' => $parsed,
                        'created_stock' => $createdStock,
                        'stock' => $createdStock,
                        'summary' => "Stok {$createdStock['material']} ({$createdStock['quality']}) sebanyak {$createdStock['available_kg']} kg berhasil ditambahkan di {$createdStock['location']} (Batch #{$createdStock['stock_id']}).",
                        'simulation' => (bool) config('sirkula.simulation_mode', true),
                    ];
                    $run->save();

                    return $this->getRun($user, $run->id);
                }
            }

            // Resolve stock_id if not yet set
            $stockId = $run->stock_id ?? ($context['stock_id'] ?? null);
            if ($stockId === null) {
                $resolution = $this->resolveStockBatchForIntent($user, $parsed);
                if ($resolution['ambiguous']) {
                    $run->status = AgentRun::STATUS_NEEDS_INPUT;
                    $run->pending_question = $resolution['question'];
                    $run->result_json = [
                        'parsed_intent' => $parsed,
                        'available_stocks' => $resolution['batches'],
                        'simulation' => (bool) config('sirkula.simulation_mode', true),
                    ];
                    $run->save();

                    return $this->getRun($user, $run->id);
                }
                $stockId = $resolution['stock_id'];
                $run->stock_id = $stockId;
                $run->save();
            }

            // Hybrid LLM tool-calling loop when enabled
            if (config('sirkula.agent.mode', 'workflow') === 'hybrid' && $this->llmClient->isExternalProviderEnabled()) {
                $hybridResult = $this->tryExecuteHybridToolLoop($user, $run, (int) $stockId, $parsed, $createdStock);
                if ($hybridResult !== null) {
                    return $hybridResult;
                }
            }

            // Deterministic workflow pipeline (guaranteed fallback)
            $inventory = $this->invokeTool($user, $run, 'get_inventory', [
                'stock_id' => $stockId,
            ]);

            if ((float) $inventory['available_kg'] <= 0) {
                $run->status = AgentRun::STATUS_FAILED;
                $run->error_message = "Stok batch #{$stockId} ({$inventory['material']}) kosong (0 kg).";
                $run->save();

                return $this->getRun($user, $run->id);
            }

            $requestedQty = $context['quantity_kg'] ?? $parsed['quantity_kg'];
            if ($requestedQty === null) {
                if (! empty($parsed['ambiguous'])) {
                    $run->status = AgentRun::STATUS_NEEDS_INPUT;
                    $run->pending_question = $parsed['question'] ?: "Berapa kg {$inventory['material']} ({$inventory['quality']}) yang ingin dijual? Stok tersedia saat ini {$inventory['available_kg']} kg.";
                    $run->result_json = [
                        'parsed_intent' => $parsed,
                        'stock' => $inventory,
                        'simulation' => (bool) config('sirkula.simulation_mode', true),
                    ];
                    $run->save();

                    return $this->getRun($user, $run->id);
                }

                $requestedQty = (float) $inventory['available_kg'];
            } else {
                $requestedQty = (float) $requestedQty;
            }

            if ($requestedQty <= 0 || $requestedQty > (float) $inventory['available_kg']) {
                $run->status = AgentRun::STATUS_NEEDS_INPUT;
                $run->pending_question = "Jumlah yang diminta ({$requestedQty} kg) tidak sesuai dengan stok tersedia ({$inventory['available_kg']} kg). Masukkan jumlah valid.";
                $run->result_json = [
                    'parsed_intent' => $parsed,
                    'stock' => $inventory,
                    'simulation' => (bool) config('sirkula.simulation_mode', true),
                ];
                $run->save();

                return $this->getRun($user, $run->id);
            }

            $area = isset($context['area']) ? (string) $context['area'] : ($parsed['area'] ?? null);
            $searchResult = $this->invokeTool($user, $run, 'search_buyers', [
                'material_id' => $inventory['material_id'],
                'quality' => $inventory['quality'],
                'quantity_kg' => $requestedQty,
                'area' => $area,
            ]);

            $rankedOptions = [];
            $hasIncomplete = false;

            foreach ($searchResult['eligible_candidates'] as $candidate) {
                if ($run->steps_count >= $run->max_steps) {
                    break;
                }

                $req = $this->invokeTool($user, $run, 'get_buyer_requirements', [
                    'buyer_offer_id' => $candidate['buyer_offer_id'],
                ]);

                $calc = $this->invokeTool($user, $run, 'calculate_net_value', [
                    'quantity_kg' => $requestedQty,
                    'price_per_kg' => $req['price_per_kg'],
                    'costs' => $req['transport_cost'],
                ]);

                if (! $calc['data_complete']) {
                    $hasIncomplete = true;
                }

                $rankedOptions[] = [
                    'buyer_id' => $req['buyer_id'],
                    'buyer_name' => $req['buyer_name'],
                    'buyer_offer_id' => $req['buyer_offer_id'],
                    'area' => $req['area'],
                    'price_per_kg' => $req['price_per_kg'],
                    'transport_cost' => $req['transport_cost'],
                    'gross' => $calc['gross'],
                    'net' => $calc['net'],
                    'data_complete' => $calc['data_complete'],
                    'net_status' => $calc['net_status'],
                    'assumptions' => $calc['assumptions'],
                    'updated_at' => $req['updated_at'],
                    'source' => $req['source'],
                ];
            }

            $objective = $parsed['objective'] ?? 'highest_net';
            usort($rankedOptions, function (array $a, array $b) use ($objective): int {
                if ($a['data_complete'] !== $b['data_complete']) {
                    return $a['data_complete'] ? -1 : 1;
                }
                if ($objective === 'highest_price_per_kg') {
                    return $b['price_per_kg'] <=> $a['price_per_kg'];
                }
                $netA = $a['net'] ?? $a['gross'];
                $netB = $b['net'] ?? $b['gross'];

                return $netB <=> $netA;
            });

            if ($rankedOptions === []) {
                $run->status = AgentRun::STATUS_COMPLETED;
                $run->result_json = [
                    'parsed_intent' => $parsed,
                    'created_stock' => $createdStock,
                    'stock' => $inventory,
                    'requested_quantity_kg' => $requestedQty,
                    'ranked_options' => [],
                    'ineligible_candidates' => $searchResult['ineligible_candidates'],
                    'summary' => ($createdStock ? "Stok {$createdStock['material']} ({$createdStock['available_kg']} kg) sudah dicatat. " : '').'Tidak ada kandidat pengepul yang memenuhi syarat saat ini. Periksa alasan penolakan atau perbarui data pengepul.',
                    'simulation' => (bool) config('sirkula.simulation_mode', true),
                ];
                $run->save();

                return $this->getRun($user, $run->id);
            }

            $llmError = $parsed['llm_error'] ?? null;
            $summary = $this->buildDeterministicSummary($inventory, $requestedQty, $rankedOptions, $searchResult['ineligible_candidates'], $hasIncomplete, $createdStock);
            if ($this->llmClient->isExternalProviderEnabled()) {
                [$llmSummary, $explainError] = $this->generateLlmExplanation($run->instruction, $inventory, $requestedQty, $rankedOptions, $searchResult['ineligible_candidates']);
                if ($llmSummary !== null) {
                    $summary = $llmSummary;
                }
                if ($explainError !== null) {
                    $llmError = $explainError;
                }
            }

            $run->result_json = array_filter([
                'parsed_intent' => $parsed,
                'created_stock' => $createdStock,
                'stock' => $inventory,
                'requested_quantity_kg' => $requestedQty,
                'ranked_options' => $rankedOptions,
                'ineligible_candidates' => $searchResult['ineligible_candidates'],
                'has_incomplete_data' => $hasIncomplete,
                'recommended_buyer_offer_id' => $rankedOptions[0]['data_complete'] ? $rankedOptions[0]['buyer_offer_id'] : null,
                'summary' => $summary,
                'llm_error' => $llmError,
                'simulation' => (bool) config('sirkula.simulation_mode', true),
            ], fn ($v) => $v !== null);

            // Auto-create draft for best complete option when user explicitly asked for add-stock + auto-draft
            $autoOfferId = null;
            if (! empty($context['selected_buyer_offer_id'])) {
                $autoOfferId = (int) $context['selected_buyer_offer_id'];
            } elseif (! empty($parsed['auto_draft']) && ! empty($rankedOptions[0]['data_complete'])) {
                $autoOfferId = (int) $rankedOptions[0]['buyer_offer_id'];
            }

            if ($autoOfferId !== null) {
                $run->save();

                return $this->executeDraftAndApprovalPhase($user, $run, $autoOfferId);
            }

            $run->status = AgentRun::STATUS_NEEDS_INPUT;
            $run->pending_question = 'Pilih salah satu kandidat pengepul di atas untuk dibuatkan draft penawaran dan diajukan persetujuannya.';
            $run->save();

            return $this->getRun($user, $run->id);
        } catch (Throwable $e) {
            $run->status = AgentRun::STATUS_FAILED;
            $run->error_message = $this->llmClient->sanitizeError($e->getMessage());
            $run->save();

            return $this->getRun($user, $run->id);
        }
    }

    private function tryExecuteHybridToolLoop(User $user, AgentRun $run, int $stockId, array $parsed, ?array $createdStock): ?AgentRun
    {
        try {
            $readTools = $this->dispatcher->getReadToolDefinitions();
            $messages = [
                [
                    'role' => 'system',
                    'content' => 'Anda adalah AI Agent SIRKULA. Gunakan tools baca yang tersedia untuk memeriksa stok (stock_id='.$stockId.'), mencari kandidat pengepul, mengambil syarat beli, dan menghitung nilai bersih lewat calculate_net_value. Jangan menghitung uang sendiri dan jangan memanggil tool mutasi. Akhiri dengan ringkasan singkat Bahasa Indonesia tanpa em dash.',
                ],
                [
                    'role' => 'user',
                    'content' => $run->instruction,
                ],
            ];

            $inventory = null;
            $searchResult = null;
            $requirementsMap = [];
            $calcMap = [];
            $finalMessage = null;

            for ($turn = 0; $turn < 8 && $run->steps_count < $run->max_steps; $turn++) {
                $res = $this->llmClient->chatWithTools($messages, $readTools, ['temperature' => 0.1]);

                if ($res['type'] === 'message') {
                    $finalMessage = trim((string) ($res['content'] ?? ''));
                    break;
                }

                $messages[] = $res['raw_message'] ?? [
                    'role' => 'assistant',
                    'tool_calls' => $res['tool_calls'],
                ];

                foreach ($res['tool_calls'] as $call) {
                    $toolName = $call['name'];
                    if (! in_array($toolName, AgentToolDispatcher::READ_TOOLS, true)) {
                        $errOut = ['error' => "Tool '{$toolName}' tidak diizinkan pada fase analisis."];
                        $messages[] = [
                            'role' => 'tool',
                            'tool_call_id' => $call['id'],
                            'name' => $toolName,
                            'content' => json_encode($errOut),
                        ];
                        continue;
                    }

                    $output = $this->invokeTool($user, $run, $toolName, $call['arguments']);

                    if ($toolName === 'get_inventory') {
                        $inventory = $output;
                    } elseif ($toolName === 'search_buyers') {
                        $searchResult = $output;
                    } elseif ($toolName === 'get_buyer_requirements') {
                        $requirementsMap[$output['buyer_offer_id']] = $output;
                    } elseif ($toolName === 'calculate_net_value') {
                        $calcMap[] = ['args' => $call['arguments'], 'calc' => $output];
                    }

                    $truncated = mb_substr((string) json_encode($output), 0, 2000);
                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $call['id'],
                        'name' => $toolName,
                        'content' => $truncated,
                    ];
                }
            }

            if ($inventory === null || $searchResult === null) {
                return null;
            }

            // Ensure every eligible candidate has backend-verified calculation
            $requestedQty = (float) ($parsed['quantity_kg'] ?? $inventory['available_kg']);
            $rankedOptions = [];
            $hasIncomplete = false;

            foreach ($searchResult['eligible_candidates'] as $cand) {
                $offerId = (int) $cand['buyer_offer_id'];
                $req = $requirementsMap[$offerId] ?? $this->invokeTool($user, $run, 'get_buyer_requirements', ['buyer_offer_id' => $offerId]);
                $calc = $this->invokeTool($user, $run, 'calculate_net_value', [
                    'quantity_kg' => $requestedQty,
                    'price_per_kg' => $req['price_per_kg'],
                    'costs' => $req['transport_cost'],
                ]);
                if (! $calc['data_complete']) {
                    $hasIncomplete = true;
                }
                $rankedOptions[] = [
                    'buyer_id' => $req['buyer_id'],
                    'buyer_name' => $req['buyer_name'],
                    'buyer_offer_id' => $req['buyer_offer_id'],
                    'area' => $req['area'],
                    'price_per_kg' => $req['price_per_kg'],
                    'transport_cost' => $req['transport_cost'],
                    'gross' => $calc['gross'],
                    'net' => $calc['net'],
                    'data_complete' => $calc['data_complete'],
                    'net_status' => $calc['net_status'],
                    'assumptions' => $calc['assumptions'],
                    'updated_at' => $req['updated_at'],
                    'source' => $req['source'],
                ];
            }

            usort($rankedOptions, function (array $a, array $b): int {
                if ($a['data_complete'] !== $b['data_complete']) {
                    return $a['data_complete'] ? -1 : 1;
                }

                return ($b['net'] ?? $b['gross']) <=> ($a['net'] ?? $a['gross']);
            });

            $summary = $finalMessage ?: $this->buildDeterministicSummary($inventory, $requestedQty, $rankedOptions, $searchResult['ineligible_candidates'], $hasIncomplete, $createdStock);

            $run->result_json = [
                'mode' => 'hybrid',
                'parsed_intent' => $parsed,
                'created_stock' => $createdStock,
                'stock' => $inventory,
                'requested_quantity_kg' => $requestedQty,
                'ranked_options' => $rankedOptions,
                'ineligible_candidates' => $searchResult['ineligible_candidates'],
                'has_incomplete_data' => $hasIncomplete,
                'recommended_buyer_offer_id' => ($rankedOptions !== [] && $rankedOptions[0]['data_complete']) ? $rankedOptions[0]['buyer_offer_id'] : null,
                'summary' => $summary,
                'simulation' => (bool) config('sirkula.simulation_mode', true),
            ];

            if (! empty($parsed['auto_draft']) && $rankedOptions !== [] && ! empty($rankedOptions[0]['data_complete'])) {
                $run->save();

                return $this->executeDraftAndApprovalPhase($user, $run, (int) $rankedOptions[0]['buyer_offer_id']);
            }

            $run->status = $rankedOptions === [] ? AgentRun::STATUS_COMPLETED : AgentRun::STATUS_NEEDS_INPUT;
            $run->pending_question = $rankedOptions === [] ? null : 'Pilih salah satu kandidat pengepul di atas untuk dibuatkan draft penawaran dan diajukan persetujuannya.';
            $run->save();

            return $this->getRun($user, $run->id);
        } catch (Throwable $e) {
            Log::warning('SIRKULA hybrid loop fallback: '.$this->llmClient->sanitizeError($e->getMessage()));

            return null;
        }
    }

    private function executeDraftAndApprovalPhase(User $user, AgentRun $run, int $buyerOfferId): AgentRun
    {
        try {
            $result = $run->result_json ?? [];
            $stockId = (int) ($run->stock_id ?? ($result['stock']['stock_id'] ?? 0));
            $qty = (float) ($result['requested_quantity_kg'] ?? ($result['stock']['available_kg'] ?? 0));

            $draft = $this->invokeTool($user, $run, 'create_offer_draft', [
                'stock_id' => $stockId,
                'buyer_offer_id' => $buyerOfferId,
                'quantity_kg' => $qty,
            ]);

            $approvalReq = $this->invokeTool($user, $run, 'request_approval', [
                'offer_id' => $draft['offer_id'],
                'version' => $draft['version'],
            ]);

            $result['draft_offer'] = $draft;
            $result['approval_request'] = $approvalReq;
            $result['summary'] = "Draft penawaran #{$draft['offer_id']} (v{$draft['version']}) untuk {$draft['buyer_name']} telah dibuat dan menunggu persetujuan pengelola. Stok belum dikurangi.";

            $run->pending_offer_id = $draft['offer_id'];
            $run->pending_question = 'Setujui atau tolak draft penawaran ini sebelum pesan dikirim secara manual.';
            $run->result_json = $result;
            $run->status = AgentRun::STATUS_AWAITING_APPROVAL;
            $run->save();

            return $this->getRun($user, $run->id);
        } catch (Throwable $e) {
            $run->status = AgentRun::STATUS_FAILED;
            $run->error_message = $this->llmClient->sanitizeError($e->getMessage());
            $run->save();

            return $this->getRun($user, $run->id);
        }
    }

    private function invokeTool(User $user, AgentRun $run, string $toolName, array $input): array
    {
        if ($run->steps_count >= $run->max_steps) {
            throw new \RuntimeException("Batas langkah Agent ({$run->max_steps}) tercapai.");
        }

        $stepNumber = $run->steps_count + 1;
        $step = AgentStep::create([
            'run_id' => $run->id,
            'step_number' => $stepNumber,
            'tool_name' => $toolName,
            'input_json' => $input,
            'status' => 'running',
            'started_at' => now(),
        ]);

        try {
            $output = $this->dispatcher->dispatch($user, $toolName, $input);

            $step->output_summary = $output;
            $step->status = 'completed';
            $step->finished_at = now();
            $step->save();

            $run->steps_count = $stepNumber;
            $run->save();

            return $output;
        } catch (Throwable $e) {
            $step->status = 'failed';
            $step->error_message = $this->llmClient->sanitizeError($e->getMessage());
            $step->finished_at = now();
            $step->save();

            $run->steps_count = $stepNumber;
            $run->save();

            throw $e;
        }
    }

    private function resolveStockBatchForIntent(User $user, array $parsed): array
    {
        $batches = StockBatch::with('material')
            ->where('bank_id', $user->bank_id)
            ->where('available_kg', '>', 0)
            ->get();

        if ($batches->isEmpty()) {
            return [
                'ambiguous' => true,
                'question' => 'Belum ada stok tersedia di bank sampah ini. Tambahkan stok terlebih dahulu.',
                'batches' => [],
            ];
        }

        $filtered = $batches;
        if (! empty($parsed['material_id'])) {
            $byMat = $batches->where('material_id', (int) $parsed['material_id'])->values();
            if ($byMat->isNotEmpty()) {
                $filtered = $byMat;
            }
        }

        if (! empty($parsed['quality'])) {
            $byQual = $filtered->filter(
                fn (StockBatch $b) => mb_strtolower($b->quality) === mb_strtolower((string) $parsed['quality'])
            )->values();
            if ($byQual->isNotEmpty()) {
                $filtered = $byQual;
            }
        }

        if ($filtered->count() === 1) {
            return [
                'ambiguous' => false,
                'stock_id' => $filtered->first()->id,
            ];
        }

        return [
            'ambiguous' => true,
            'question' => 'Batch stok mana yang ingin Anda carikan pembelinya? Pilih salah satu batch stok di bawah ini.',
            'batches' => $batches->map(fn (StockBatch $b) => [
                'stock_id' => $b->id,
                'material' => $b->material->name,
                'quality' => $b->quality,
                'available_kg' => (float) $b->available_kg,
                'location' => $b->location,
            ])->all(),
        ];
    }

    private function buildDeterministicSummary(
        array $inventory,
        float $requestedQty,
        array $rankedOptions,
        array $ineligible,
        bool $hasIncomplete,
        ?array $createdStock = null
    ): string {
        $top = $rankedOptions[0];
        $lines = [];

        if ($createdStock !== null) {
            $lines[] = "Stok {$createdStock['material']} ({$createdStock['quality']}) sebanyak {$createdStock['available_kg']} kg sudah dicatat di {$createdStock['location']}.";
        }

        if ($top['data_complete']) {
            $netStr = number_format((float) $top['net'], 0, ',', '.');
            $lines[] = "Untuk {$requestedQty} kg {$inventory['material']} ({$inventory['quality']}), opsi nilai bersih terbaik adalah {$top['buyer_name']} dengan estimasi bersih Rp {$netStr}.";
        } else {
            $lines[] = "Untuk {$requestedQty} kg {$inventory['material']} ({$inventory['quality']}), terdapat kandidat layak tetapi data biaya angkut belum lengkap sehingga nilai bersih belum dapat dipastikan.";
        }

        if ($hasIncomplete && $top['data_complete']) {
            $lines[] = 'Catatan: ada kandidat lain yang biaya angkutnya belum diisi (status belum lengkap).';
        }

        if ($ineligible !== []) {
            $reasons = array_map(
                fn (array $item) => $item['buyer_name'].' ('.implode('; ', $item['ineligible_reasons']).')',
                $ineligible
            );
            $lines[] = 'Kandidat tidak lolos: '.implode(', ', $reasons).'.';
        }

        return implode(' ', $lines);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function generateLlmExplanation(
        string $instruction,
        array $inventory,
        float $requestedQty,
        array $rankedOptions,
        array $ineligible
    ): array {
        try {
            $res = $this->llmClient->chatWithTools([
                [
                    'role' => 'system',
                    'content' => 'Anda adalah asisten analitik bank sampah SIRKULA. Ringkas hasil perhitungan backend secara faktual dalam bahasa Indonesia tanpa mengubah angka dan tanpa menggunakan karakter em dash.',
                ],
                [
                    'role' => 'user',
                    'content' => json_encode([
                        'instruction' => $instruction,
                        'stock' => $inventory,
                        'quantity_kg' => $requestedQty,
                        'ranked_options' => $rankedOptions,
                        'ineligible_candidates' => $ineligible,
                    ]),
                ],
            ], [], ['temperature' => 0.1, 'timeout' => 10]);

            $content = trim((string) ($res['content'] ?? ''));

            return [$content !== '' ? $content : null, null];
        } catch (Throwable $e) {
            $sanitized = $this->llmClient->sanitizeError($e->getMessage());
            Log::warning('SIRKULA LLM explanation fallback: '.$sanitized);

            return [null, $sanitized];
        }
    }
}
