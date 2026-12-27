<?php

namespace App\Services;

use App\Exceptions\DomainConflictException;
use App\Models\Approval;
use App\Models\SalesOffer;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionService
{
    public function __construct(
        private readonly MatchingService $matching,
        private readonly AuditService $audit,
    ) {}

    public function listTransactions(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = Transaction::query()
            ->with(['offer.buyer', 'offer.batch.material'])
            ->where('bank_id', $user->bank_id)
            ->orderByDesc('confirmed_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->paginate($perPage);
    }

    public function confirmTransaction(User $user, int $offerId, array $data): array
    {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        return DB::transaction(function () use ($user, $offerId, $data, $idempotencyKey) {
            if ($idempotencyKey !== null) {
                $existingByKey = Transaction::with(['offer.buyer', 'offer.batch.material'])
                    ->where('bank_id', $user->bank_id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingByKey) {
                    if ((int) $existingByKey->offer_id !== $offerId) {
                        throw new DomainConflictException(
                            'Idempotency key sudah digunakan untuk penawaran lain.'
                        );
                    }

                    return [
                        'transaction' => $existingByKey,
                        'idempotent_replay' => true,
                    ];
                }
            }

            $offer = SalesOffer::with(['buyer', 'batch'])
                ->where('id', $offerId)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $offer->bank_id !== (int) $user->bank_id) {
                throw new AuthorizationException('Penawaran ini bukan milik bank sampah Anda.');
            }

            $existingForOffer = Transaction::where('offer_id', $offer->id)->first();
            if ($existingForOffer || $offer->status === SalesOffer::STATUS_COMPLETED) {
                throw new DomainConflictException(
                    'Transaksi untuk penawaran ini sudah pernah dikonfirmasi dan tidak dapat digandakan.'
                );
            }

            if (! in_array($offer->status, [SalesOffer::STATUS_SENT_MANUAL, SalesOffer::STATUS_ACCEPTED], true)) {
                throw new DomainConflictException(
                    "Konfirmasi transaksi hanya diizinkan setelah penawaran disetujui dan dicatat terkirim manual (status saat ini: {$offer->status})."
                );
            }

            $approvalQuery = Approval::where('offer_id', $offer->id)
                ->where('offer_version', $offer->version)
                ->where('status', Approval::STATUS_APPROVED);

            if (! empty($data['approval_id'])) {
                $approvalQuery->where('id', (int) $data['approval_id']);
            }

            $validApproval = $approvalQuery->first();
            if (! $validApproval) {
                throw new DomainConflictException(
                    'Referensi persetujuan tidak valid atau tidak sesuai dengan versi penawaran aktif.'
                );
            }

            $actualQty = isset($data['actual_quantity_kg'])
                ? round((float) $data['actual_quantity_kg'], 3)
                : round((float) $offer->quantity_kg, 3);

            if ($actualQty <= 0) {
                throw ValidationException::withMessages([
                    'actual_quantity_kg' => ['Kuantitas aktual transaksi harus lebih dari 0 kg.'],
                ]);
            }

            $batch = StockBatch::where('id', $offer->batch_id)->lockForUpdate()->firstOrFail();
            if (round((float) $batch->available_kg, 3) < $actualQty) {
                throw new DomainConflictException(
                    "Validasi ulang stok gagal: stok tersedia ({$batch->available_kg} kg) kurang dari kuantitas konfirmasi ({$actualQty} kg).",
                    ['actual_quantity_kg' => ['Stok tidak mencukupi saat konfirmasi.']]
                );
            }

            $transportCost = $offer->transport_cost !== null ? (float) $offer->transport_cost : 0.0;
            $calc = $this->matching->calculateNetValue(
                $actualQty,
                (float) $offer->price_per_kg,
                $transportCost,
                (float) $offer->other_costs
            );

            $batch->available_kg = round((float) $batch->available_kg - $actualQty, 3);
            $batch->save();

            $transaction = Transaction::create([
                'bank_id' => $user->bank_id,
                'offer_id' => $offer->id,
                'idempotency_key' => $idempotencyKey,
                'quantity_kg' => $actualQty,
                'gross' => $calc['gross'],
                'costs' => $calc['costs'],
                'net' => $calc['net'],
                'status' => 'completed',
                'confirmed_at' => now(),
            ]);

            StockMovement::create([
                'batch_id' => $batch->id,
                'transaction_id' => $transaction->id,
                'type' => 'sale_out',
                'quantity_kg' => -$actualQty,
                'reason' => "Konfirmasi penjualan ke {$offer->buyer->name} (Offer #{$offer->id})",
                'actor_id' => $user->id,
            ]);

            $offer->status = SalesOffer::STATUS_COMPLETED;
            $offer->save();

            $this->audit->record($user->bank_id, $user->id, 'transaction', $transaction->id, 'transaction_confirmed', [
                'offer_id' => $offer->id,
                'batch_id' => $batch->id,
                'quantity_kg' => $actualQty,
                'net' => $calc['net'],
            ]);

            return [
                'transaction' => $transaction->load(['offer.buyer', 'offer.batch.material']),
                'idempotent_replay' => false,
            ];
        });
    }
}
