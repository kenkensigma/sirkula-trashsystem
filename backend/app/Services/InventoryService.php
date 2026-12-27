<?php

namespace App\Services;

use App\Exceptions\DomainConflictException;
use App\Models\Material;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function listBatches(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = StockBatch::query()
            ->with('material')
            ->where('bank_id', $user->bank_id)
            ->orderByDesc('updated_at');

        if (! empty($filters['material_id'])) {
            $query->where('material_id', (int) $filters['material_id']);
        }

        if (! empty($filters['quality'])) {
            $query->where('quality', $filters['quality']);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->paginate($perPage);
    }

    public function getBatch(User $user, int $batchId): StockBatch
    {
        $batch = StockBatch::with(['material', 'movements' => fn ($q) => $q->latest('id')->limit(20)])
            ->findOrFail($batchId);

        if ((int) $batch->bank_id !== (int) $user->bank_id) {
            throw new AuthorizationException('Stok ini bukan milik bank sampah Anda.');
        }

        return $batch;
    }

    public function createBatch(User $user, array $data): StockBatch
    {
        Material::where('id', $data['material_id'])->where('active', true)->firstOrFail();

        $availableKg = round((float) $data['available_kg'], 3);
        if ($availableKg <= 0) {
            throw ValidationException::withMessages([
                'available_kg' => ['Berat stok awal harus lebih dari 0 kg.'],
            ]);
        }

        return DB::transaction(function () use ($user, $data, $availableKg) {
            $batch = StockBatch::create([
                'bank_id' => $user->bank_id,
                'material_id' => (int) $data['material_id'],
                'quality' => trim((string) $data['quality']),
                'available_kg' => $availableKg,
                'reserved_kg' => 0,
                'location' => trim((string) $data['location']),
                'notes' => $data['notes'] ?? null,
            ]);

            StockMovement::create([
                'batch_id' => $batch->id,
                'type' => 'initial',
                'quantity_kg' => $availableKg,
                'reason' => 'Pencatatan stok awal batch',
                'actor_id' => $user->id,
            ]);

            $this->audit->record($user->bank_id, $user->id, 'stock_batch', $batch->id, 'stock_created', [
                'available_kg' => $availableKg,
                'material_id' => $batch->material_id,
            ]);

            return $batch->load('material');
        });
    }

    public function updateBatch(User $user, int $batchId, array $data): StockBatch
    {
        $batch = $this->getBatch($user, $batchId);

        $updatable = array_intersect_key($data, array_flip(['quality', 'location', 'notes']));
        if (isset($updatable['quality'])) {
            $updatable['quality'] = trim((string) $updatable['quality']);
        }
        if (isset($updatable['location'])) {
            $updatable['location'] = trim((string) $updatable['location']);
        }

        $batch->fill($updatable);
        $batch->save();

        $this->audit->record($user->bank_id, $user->id, 'stock_batch', $batch->id, 'stock_updated', $updatable);

        return $batch->load('material');
    }

    public function adjustBatch(User $user, int $batchId, float $deltaKg, string $reason): StockBatch
    {
        if (round($deltaKg, 3) === 0.0) {
            throw ValidationException::withMessages([
                'delta_kg' => ['Perubahan berat tidak boleh nol.'],
            ]);
        }

        return DB::transaction(function () use ($user, $batchId, $deltaKg, $reason) {
            $batch = StockBatch::where('id', $batchId)->lockForUpdate()->firstOrFail();

            if ((int) $batch->bank_id !== (int) $user->bank_id) {
                throw new AuthorizationException('Stok ini bukan milik bank sampah Anda.');
            }

            $newAvailable = round((float) $batch->available_kg + $deltaKg, 3);
            if ($newAvailable < 0) {
                throw new DomainConflictException(
                    'Koreksi ditolak karena akan membuat stok tersedia menjadi negatif.',
                    ['delta_kg' => ['Stok tersedia tidak mencukupi untuk pengurangan ini.']]
                );
            }

            $batch->available_kg = $newAvailable;
            $batch->save();

            StockMovement::create([
                'batch_id' => $batch->id,
                'type' => 'adjustment',
                'quantity_kg' => round($deltaKg, 3),
                'reason' => trim($reason),
                'actor_id' => $user->id,
            ]);

            $this->audit->record($user->bank_id, $user->id, 'stock_batch', $batch->id, 'stock_adjusted', [
                'delta_kg' => round($deltaKg, 3),
                'new_available_kg' => $newAvailable,
                'reason' => trim($reason),
            ]);

            return $batch->load('material');
        });
    }
}
