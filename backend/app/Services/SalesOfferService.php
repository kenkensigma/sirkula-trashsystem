<?php

namespace App\Services;

use App\Exceptions\DomainConflictException;
use App\Models\Approval;
use App\Models\BuyerOffer;
use App\Models\SalesOffer;
use App\Models\StockBatch;
use App\Models\User;
use App\Services\Agent\AgentLlmClient;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesOfferService
{
    public function __construct(
        private readonly MatchingService $matching,
        private readonly AuditService $audit,
        private readonly AgentLlmClient $llmClient,
    ) {}

    public function listOffers(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = SalesOffer::query()
            ->with(['buyer', 'batch.material', 'buyerOffer', 'approvals', 'transaction'])
            ->where('bank_id', $user->bank_id)
            ->orderByDesc('updated_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['buyer_id'])) {
            $query->where('buyer_id', (int) $filters['buyer_id']);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->paginate($perPage);
    }

    public function getOffer(User $user, int $offerId): SalesOffer
    {
        $offer = SalesOffer::with(['buyer', 'batch.material', 'buyerOffer', 'approvals.requester', 'approvals.decider', 'transaction'])
            ->findOrFail($offerId);

        if ((int) $offer->bank_id !== (int) $user->bank_id) {
            throw new AuthorizationException('Penawaran ini bukan milik bank sampah Anda.');
        }

        return $offer;
    }

    public function createDraft(
        User $user,
        int $stockId,
        int $buyerOfferId,
        float $quantityKg,
        float $otherCosts = 0.0,
        ?string $customMessage = null
    ): SalesOffer {
        $batch = StockBatch::with(['material', 'bank'])->findOrFail($stockId);
        if ((int) $batch->bank_id !== (int) $user->bank_id) {
            throw new AuthorizationException('Stok ini bukan milik bank sampah Anda.');
        }

        $buyerOffer = BuyerOffer::with(['buyer', 'material'])->findOrFail($buyerOfferId);
        if ((int) $buyerOffer->buyer->bank_id !== (int) $user->bank_id) {
            throw new AuthorizationException('Penawaran pengepul ini bukan milik bank sampah Anda.');
        }

        $qty = round($quantityKg, 3);
        $this->validateOfferEligibility($batch, $buyerOffer, $qty);

        $calc = $this->matching->calculateNetValue(
            $qty,
            (float) $buyerOffer->price_per_kg,
            $buyerOffer->transport_cost !== null ? (float) $buyerOffer->transport_cost : null,
            $otherCosts
        );

        $message = $customMessage !== null && trim($customMessage) !== ''
            ? trim($customMessage)
            : $this->buildDraftMessage(
                $batch->bank->name,
                $buyerOffer->buyer->name,
                $batch->material->name,
                $batch->quality,
                $qty,
                (float) $buyerOffer->price_per_kg,
                $calc['transport_cost'],
                $calc['net'],
                $buyerOffer->source === 'simulation'
            );

        $offer = SalesOffer::create([
            'bank_id' => $user->bank_id,
            'buyer_id' => $buyerOffer->buyer_id,
            'batch_id' => $batch->id,
            'buyer_offer_id' => $buyerOffer->id,
            'quantity_kg' => $qty,
            'price_per_kg' => (float) $buyerOffer->price_per_kg,
            'transport_cost' => $calc['transport_cost'],
            'other_costs' => round($otherCosts, 2),
            'gross_amount' => $calc['gross'],
            'net_amount' => $calc['net'],
            'draft_message' => $message,
            'status' => SalesOffer::STATUS_DRAFT,
            'version' => 1,
        ]);

        $this->audit->record($user->bank_id, $user->id, 'sales_offer', $offer->id, 'offer_draft_created', [
            'version' => 1,
            'quantity_kg' => $qty,
            'buyer_id' => $buyerOffer->buyer_id,
        ]);

        return $this->getOffer($user, $offer->id);
    }

    public function updateDraft(User $user, int $offerId, array $data): SalesOffer
    {
        return DB::transaction(function () use ($user, $offerId, $data) {
            $offer = SalesOffer::with(['batch.material', 'batch.bank', 'buyer', 'buyerOffer'])
                ->where('id', $offerId)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $offer->bank_id !== (int) $user->bank_id) {
                throw new AuthorizationException('Penawaran ini bukan milik bank sampah Anda.');
            }

            if (in_array($offer->status, [SalesOffer::STATUS_COMPLETED, SalesOffer::STATUS_CANCELLED], true)) {
                throw new DomainConflictException('Penawaran yang sudah selesai atau dibatalkan tidak dapat diubah.');
            }

            $newBuyerOffer = $offer->buyerOffer;
            if (isset($data['buyer_offer_id']) && (int) $data['buyer_offer_id'] !== (int) $offer->buyer_offer_id) {
                $newBuyerOffer = BuyerOffer::with(['buyer', 'material'])->findOrFail((int) $data['buyer_offer_id']);
                if ((int) $newBuyerOffer->buyer->bank_id !== (int) $user->bank_id) {
                    throw new AuthorizationException('Penawaran pengepul ini bukan milik bank sampah Anda.');
                }
            }

            $newQty = array_key_exists('quantity_kg', $data) ? round((float) $data['quantity_kg'], 3) : (float) $offer->quantity_kg;
            $newPrice = array_key_exists('price_per_kg', $data) ? round((float) $data['price_per_kg'], 2) : (float) $offer->price_per_kg;
            $newTransport = array_key_exists('transport_cost', $data)
                ? ($data['transport_cost'] !== null && $data['transport_cost'] !== '' ? round((float) $data['transport_cost'], 2) : null)
                : ($offer->transport_cost !== null ? (float) $offer->transport_cost : null);
            $newOtherCosts = array_key_exists('other_costs', $data) ? round((float) $data['other_costs'], 2) : (float) $offer->other_costs;

            $this->validateOfferEligibility($offer->batch, $newBuyerOffer, $newQty);

            $commercialChanged = (
                $newBuyerOffer->id !== $offer->buyer_offer_id ||
                round($newQty, 3) !== round((float) $offer->quantity_kg, 3) ||
                round($newPrice, 2) !== round((float) $offer->price_per_kg, 2) ||
                $newTransport !== ($offer->transport_cost !== null ? round((float) $offer->transport_cost, 2) : null) ||
                round($newOtherCosts, 2) !== round((float) $offer->other_costs, 2)
            );

            $calc = $this->matching->calculateNetValue($newQty, $newPrice, $newTransport, $newOtherCosts);

            $offer->buyer_id = $newBuyerOffer->buyer_id;
            $offer->buyer_offer_id = $newBuyerOffer->id;
            $offer->quantity_kg = $newQty;
            $offer->price_per_kg = $newPrice;
            $offer->transport_cost = $calc['transport_cost'];
            $offer->other_costs = $newOtherCosts;
            $offer->gross_amount = $calc['gross'];
            $offer->net_amount = $calc['net'];

            if (array_key_exists('draft_message', $data) && trim((string) $data['draft_message']) !== '') {
                $offer->draft_message = trim((string) $data['draft_message']);
            } elseif ($commercialChanged) {
                $offer->draft_message = $this->buildDraftMessage(
                    $offer->batch->bank->name,
                    $newBuyerOffer->buyer->name,
                    $offer->batch->material->name,
                    $offer->batch->quality,
                    $newQty,
                    $newPrice,
                    $calc['transport_cost'],
                    $calc['net'],
                    $newBuyerOffer->source === 'simulation'
                );
            }

            $wasApprovalFlow = in_array($offer->status, [
                SalesOffer::STATUS_PENDING_APPROVAL,
                SalesOffer::STATUS_APPROVED,
                SalesOffer::STATUS_SENT_MANUAL,
                SalesOffer::STATUS_REJECTED,
            ], true);

            if ($commercialChanged && $wasApprovalFlow) {
                $offer->version = $offer->version + 1;
                $offer->status = SalesOffer::STATUS_DRAFT;
                $offer->sent_at = null;
                $offer->snapshot_json = null;

                Approval::where('offer_id', $offer->id)
                    ->whereIn('status', [Approval::STATUS_PENDING, Approval::STATUS_APPROVED])
                    ->update(['status' => Approval::STATUS_SUPERSEDED]);

                $this->audit->record($user->bank_id, $user->id, 'sales_offer', $offer->id, 'offer_revised_requires_reapproval', [
                    'new_version' => $offer->version,
                ]);
            }

            $offer->save();

            return $this->getOffer($user, $offer->id);
        });
    }

    public function requestApproval(User $user, int $offerId, ?int $version = null): array
    {
        return DB::transaction(function () use ($user, $offerId, $version) {
            $offer = SalesOffer::where('id', $offerId)->lockForUpdate()->firstOrFail();

            if ((int) $offer->bank_id !== (int) $user->bank_id) {
                throw new AuthorizationException('Penawaran ini bukan milik bank sampah Anda.');
            }

            if ($offer->status !== SalesOffer::STATUS_DRAFT) {
                throw new DomainConflictException(
                    "Persetujuan hanya dapat diajukan dari status draft (status saat ini: {$offer->status})."
                );
            }

            if ($version !== null && $version !== (int) $offer->version) {
                throw new DomainConflictException(
                    "Versi penawaran tidak cocok (dikirim: v{$version}, aktif: v{$offer->version})."
                );
            }

            $offer->status = SalesOffer::STATUS_PENDING_APPROVAL;
            $offer->save();

            $approval = Approval::create([
                'offer_id' => $offer->id,
                'offer_version' => $offer->version,
                'action' => 'approve_offer',
                'requested_by' => $user->id,
                'status' => Approval::STATUS_PENDING,
            ]);

            $this->audit->record($user->bank_id, $user->id, 'sales_offer', $offer->id, 'approval_requested', [
                'approval_id' => $approval->id,
                'offer_version' => $offer->version,
            ]);

            return [
                'offer' => $this->getOffer($user, $offer->id),
                'approval' => $approval,
            ];
        });
    }

    public function approve(User $user, int $offerId, int $offerVersion, ?string $notes = null): array
    {
        return DB::transaction(function () use ($user, $offerId, $offerVersion, $notes) {
            $offer = SalesOffer::with(['buyer', 'batch.material', 'buyerOffer'])
                ->where('id', $offerId)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $offer->bank_id !== (int) $user->bank_id) {
                throw new AuthorizationException('Penawaran ini bukan milik bank sampah Anda.');
            }

            if ((int) $offerVersion !== (int) $offer->version) {
                throw new DomainConflictException(
                    "Persetujuan ditolak: versi penawaran sudah berubah ke v{$offer->version}, bukan v{$offerVersion}."
                );
            }

            if ($offer->status !== SalesOffer::STATUS_PENDING_APPROVAL) {
                throw new DomainConflictException(
                    "Penawaran hanya dapat disetujui saat berstatus pending_approval (status saat ini: {$offer->status})."
                );
            }

            $approval = Approval::where('offer_id', $offer->id)
                ->where('offer_version', $offer->version)
                ->where('status', Approval::STATUS_PENDING)
                ->latest('id')
                ->first();

            if (! $approval) {
                throw new DomainConflictException('Tidak ditemukan permintaan persetujuan aktif untuk versi penawaran ini.');
            }

            $approval->status = Approval::STATUS_APPROVED;
            $approval->decided_by = $user->id;
            $approval->decided_at = now();
            $approval->notes = $notes;
            $approval->save();

            $offer->status = SalesOffer::STATUS_APPROVED;
            $offer->snapshot_json = [
                'approved_version' => $offer->version,
                'approved_at' => now()->toIso8601String(),
                'approved_by' => $user->id,
                'buyer' => [
                    'id' => $offer->buyer->id,
                    'name' => $offer->buyer->name,
                    'area' => $offer->buyer->area,
                    'contact' => $offer->buyer->contact,
                ],
                'material' => $offer->batch->material->name,
                'quality' => $offer->batch->quality,
                'quantity_kg' => (float) $offer->quantity_kg,
                'price_per_kg' => (float) $offer->price_per_kg,
                'transport_cost' => $offer->transport_cost !== null ? (float) $offer->transport_cost : null,
                'other_costs' => (float) $offer->other_costs,
                'gross_amount' => (float) $offer->gross_amount,
                'net_amount' => $offer->net_amount !== null ? (float) $offer->net_amount : null,
                'buyer_offer_updated_at' => $offer->buyerOffer->updated_at?->toIso8601String(),
            ];
            $offer->save();

            $this->audit->record($user->bank_id, $user->id, 'sales_offer', $offer->id, 'offer_approved', [
                'approval_id' => $approval->id,
                'offer_version' => $offer->version,
            ]);

            return [
                'offer' => $this->getOffer($user, $offer->id),
                'approval' => $approval,
            ];
        });
    }

    public function reject(User $user, int $offerId, ?int $offerVersion = null, ?string $notes = null): array
    {
        return DB::transaction(function () use ($user, $offerId, $offerVersion, $notes) {
            $offer = SalesOffer::where('id', $offerId)->lockForUpdate()->firstOrFail();

            if ((int) $offer->bank_id !== (int) $user->bank_id) {
                throw new AuthorizationException('Penawaran ini bukan milik bank sampah Anda.');
            }

            if (! in_array($offer->status, [SalesOffer::STATUS_PENDING_APPROVAL, SalesOffer::STATUS_DRAFT], true)) {
                throw new DomainConflictException(
                    "Penawaran dengan status {$offer->status} tidak dapat ditolak pada tahap persetujuan."
                );
            }

            if ($offerVersion !== null && $offerVersion !== (int) $offer->version) {
                throw new DomainConflictException(
                    "Versi penawaran tidak cocok (dikirim: v{$offerVersion}, aktif: v{$offer->version})."
                );
            }

            $approval = Approval::where('offer_id', $offer->id)
                ->where('offer_version', $offer->version)
                ->where('status', Approval::STATUS_PENDING)
                ->latest('id')
                ->first();

            if ($approval) {
                $approval->status = Approval::STATUS_REJECTED;
                $approval->decided_by = $user->id;
                $approval->decided_at = now();
                $approval->notes = $notes;
                $approval->save();
            }

            $offer->status = SalesOffer::STATUS_REJECTED;
            $offer->save();

            $this->audit->record($user->bank_id, $user->id, 'sales_offer', $offer->id, 'offer_rejected', [
                'offer_version' => $offer->version,
                'notes' => $notes,
            ]);

            return [
                'offer' => $this->getOffer($user, $offer->id),
                'approval' => $approval,
            ];
        });
    }

    public function markSent(User $user, int $offerId): SalesOffer
    {
        return DB::transaction(function () use ($user, $offerId) {
            $offer = SalesOffer::where('id', $offerId)->lockForUpdate()->firstOrFail();

            if ((int) $offer->bank_id !== (int) $user->bank_id) {
                throw new AuthorizationException('Penawaran ini bukan milik bank sampah Anda.');
            }

            if ($offer->status !== SalesOffer::STATUS_APPROVED) {
                throw new DomainConflictException(
                    "Hanya penawaran berstatus approved yang boleh ditandai terkirim manual (status saat ini: {$offer->status})."
                );
            }

            $offer->status = SalesOffer::STATUS_SENT_MANUAL;
            $offer->sent_at = now();
            $offer->save();

            $this->audit->record($user->bank_id, $user->id, 'sales_offer', $offer->id, 'offer_marked_sent_manual', [
                'offer_version' => $offer->version,
            ]);

            return $this->getOffer($user, $offer->id);
        });
    }

    private function validateOfferEligibility(StockBatch $batch, BuyerOffer $buyerOffer, float $qty): void
    {
        if ($qty <= 0) {
            throw ValidationException::withMessages([
                'quantity_kg' => ['Kuantitas harus lebih dari 0 kg.'],
            ]);
        }

        if ($qty > round((float) $batch->available_kg, 3)) {
            throw new DomainConflictException(
                "Kuantitas ({$qty} kg) melebihi stok tersedia ({$batch->available_kg} kg).",
                ['quantity_kg' => ['Kuantitas melebihi stok tersedia.']]
            );
        }

        if (! $buyerOffer->buyer->active || ! $buyerOffer->active) {
            throw new DomainConflictException('Pengepul atau penawaran beli berstatus nonaktif.');
        }

        if ((int) $buyerOffer->material_id !== (int) $batch->material_id) {
            throw ValidationException::withMessages([
                'buyer_offer_id' => ['Material penawaran pengepul tidak cocok dengan material stok batch.'],
            ]);
        }

        if (mb_strtolower(trim($buyerOffer->quality)) !== mb_strtolower(trim($batch->quality))) {
            throw ValidationException::withMessages([
                'buyer_offer_id' => ["Kualitas tidak cocok (batch: {$batch->quality}, syarat: {$buyerOffer->quality})."],
            ]);
        }

        if ($qty < (float) $buyerOffer->min_kg) {
            throw ValidationException::withMessages([
                'quantity_kg' => ["Kuantitas {$qty} kg di bawah minimum pembelian pengepul ({$buyerOffer->min_kg} kg)."],
            ]);
        }

        if ($buyerOffer->max_kg !== null && $qty > (float) $buyerOffer->max_kg) {
            throw ValidationException::withMessages([
                'quantity_kg' => ["Kuantitas {$qty} kg melebihi batas maksimum pembelian pengepul ({$buyerOffer->max_kg} kg)."],
            ]);
        }
    }

    private function buildDraftMessage(
        string $bankName,
        string $buyerName,
        string $materialName,
        string $quality,
        float $qty,
        float $pricePerKg,
        ?float $transportCost,
        ?float $net,
        bool $isSimulation
    ): string {
        $qtyFormatted = number_format($qty, 0, ',', '.');
        $priceFormatted = number_format($pricePerKg, 0, ',', '.');
        $transportText = $transportCost !== null
            ? 'Rp '.number_format($transportCost, 0, ',', '.')
            : 'Belum ditentukan';
        $netText = $net !== null
            ? 'Rp '.number_format($net, 0, ',', '.')
            : 'Belum dapat dihitung (biaya angkut kosong)';
        $simPrefix = $isSimulation ? '[SIMULASI] ' : '';

        $fallback = "{$simPrefix}Halo {$buyerName}, dari {$bankName}. Kami menawarkan stok {$materialName} ({$quality}) sebanyak {$qtyFormatted} kg dengan harga Rp {$priceFormatted}/kg. Estimasi biaya angkut: {$transportText} (estimasi nilai bersih: {$netText}). Mohon konfirmasi ketersediaan jadwal penjemputan/pengiriman. Terima kasih.";

        if (! config('sirkula.agent.draft_enabled', true) || ! $this->llmClient->isExternalProviderEnabled()) {
            return $fallback;
        }

        try {
            $res = $this->llmClient->chatWithTools([
                [
                    'role' => 'system',
                    'content' => 'Susun pesan penawaran WhatsApp profesional yang singkat dan sopan dalam Bahasa Indonesia. DILARANG mengubah angka apa pun dari data input dan DILARANG menggunakan karakter em dash.',
                ],
                [
                    'role' => 'user',
                    'content' => json_encode([
                        'bank_name' => $bankName,
                        'buyer_name' => $buyerName,
                        'material' => $materialName,
                        'quality' => $quality,
                        'quantity_kg' => $qtyFormatted,
                        'price_per_kg' => $priceFormatted,
                        'transport_cost' => $transportText,
                        'estimated_net' => $netText,
                    ]),
                ],
            ], [], ['temperature' => 0.3, 'timeout' => 10]);

            $text = trim((string) ($res['content'] ?? ''));
            if ($text === '') {
                return $fallback;
            }

            // Ensure backend numbers appear intact
            if (! str_contains($text, $qtyFormatted) || ! str_contains($text, $priceFormatted)) {
                return $fallback;
            }

            // Strip any model-added simulation tag so backend controls exact prefix
            $text = preg_replace('/^\[SIMULASI\]\s*/i', '', $text) ?? $text;

            return $simPrefix.$text;
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
