<?php

namespace App\Services;

use App\Models\Buyer;
use App\Models\BuyerOffer;
use App\Models\Material;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

class BuyerService
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function listBuyers(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = Buyer::query()
            ->with(['offers.material'])
            ->where('bank_id', $user->bank_id)
            ->orderBy('name');

        if (isset($filters['active'])) {
            $query->where('active', filter_var($filters['active'], FILTER_VALIDATE_BOOL));
        }

        if (! empty($filters['area'])) {
            $query->where('area', $filters['area']);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->paginate($perPage);
    }

    public function getBuyer(User $user, int $buyerId): Buyer
    {
        $buyer = Buyer::with('offers.material')->findOrFail($buyerId);

        if ((int) $buyer->bank_id !== (int) $user->bank_id) {
            throw new AuthorizationException('Pengepul ini bukan milik bank sampah Anda.');
        }

        return $buyer;
    }

    public function createBuyer(User $user, array $data): Buyer
    {
        $buyer = Buyer::create([
            'bank_id' => $user->bank_id,
            'name' => trim((string) $data['name']),
            'area' => trim((string) $data['area']),
            'contact' => trim((string) $data['contact']),
            'active' => $data['active'] ?? true,
        ]);

        $this->audit->record($user->bank_id, $user->id, 'buyer', $buyer->id, 'buyer_created', [
            'name' => $buyer->name,
        ]);

        return $buyer->load('offers.material');
    }

    public function updateBuyer(User $user, int $buyerId, array $data): Buyer
    {
        $buyer = $this->getBuyer($user, $buyerId);

        $buyer->fill(array_intersect_key($data, array_flip(['name', 'area', 'contact', 'active'])));
        $buyer->save();

        $this->audit->record($user->bank_id, $user->id, 'buyer', $buyer->id, 'buyer_updated', $buyer->getChanges());

        return $buyer->load('offers.material');
    }

    public function listBuyerOffers(User $user, int $buyerId, array $filters = []): LengthAwarePaginator
    {
        $buyer = $this->getBuyer($user, $buyerId);

        $query = BuyerOffer::query()
            ->with('material')
            ->where('buyer_id', $buyer->id)
            ->orderByDesc('updated_at');

        if (! empty($filters['material_id'])) {
            $query->where('material_id', (int) $filters['material_id']);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->paginate($perPage);
    }

    public function createBuyerOffer(User $user, int $buyerId, array $data): BuyerOffer
    {
        $buyer = $this->getBuyer($user, $buyerId);
        Material::where('id', $data['material_id'])->where('active', true)->firstOrFail();

        $this->validateMinMax($data['min_kg'] ?? 0, $data['max_kg'] ?? null);

        $offer = BuyerOffer::create([
            'buyer_id' => $buyer->id,
            'material_id' => (int) $data['material_id'],
            'quality' => trim((string) $data['quality']),
            'price_per_kg' => round((float) $data['price_per_kg'], 2),
            'min_kg' => round((float) ($data['min_kg'] ?? 0), 3),
            'max_kg' => isset($data['max_kg']) && $data['max_kg'] !== '' ? round((float) $data['max_kg'], 3) : null,
            'transport_cost' => array_key_exists('transport_cost', $data) && $data['transport_cost'] !== null && $data['transport_cost'] !== ''
                ? round((float) $data['transport_cost'], 2)
                : null,
            'source' => $data['source'] ?? 'manual',
            'active' => $data['active'] ?? true,
        ]);

        $this->audit->record($user->bank_id, $user->id, 'buyer_offer', $offer->id, 'buyer_offer_created', [
            'buyer_id' => $buyer->id,
            'price_per_kg' => $offer->price_per_kg,
        ]);

        return $offer->load(['material', 'buyer']);
    }

    public function updateBuyerOffer(User $user, int $offerId, array $data): BuyerOffer
    {
        $offer = BuyerOffer::with('buyer')->findOrFail($offerId);

        if ((int) $offer->buyer->bank_id !== (int) $user->bank_id) {
            throw new AuthorizationException('Penawaran beli ini bukan milik bank sampah Anda.');
        }

        $minKg = array_key_exists('min_kg', $data) ? $data['min_kg'] : $offer->min_kg;
        $maxKg = array_key_exists('max_kg', $data) ? $data['max_kg'] : $offer->max_kg;
        $this->validateMinMax($minKg, $maxKg);

        $updatable = [];
        foreach (['quality', 'source'] as $strField) {
            if (array_key_exists($strField, $data)) {
                $updatable[$strField] = trim((string) $data[$strField]);
            }
        }
        if (array_key_exists('price_per_kg', $data)) {
            $updatable['price_per_kg'] = round((float) $data['price_per_kg'], 2);
        }
        if (array_key_exists('min_kg', $data)) {
            $updatable['min_kg'] = round((float) $data['min_kg'], 3);
        }
        if (array_key_exists('max_kg', $data)) {
            $updatable['max_kg'] = $data['max_kg'] !== null && $data['max_kg'] !== '' ? round((float) $data['max_kg'], 3) : null;
        }
        if (array_key_exists('transport_cost', $data)) {
            $updatable['transport_cost'] = $data['transport_cost'] !== null && $data['transport_cost'] !== ''
                ? round((float) $data['transport_cost'], 2)
                : null;
        }
        if (array_key_exists('active', $data)) {
            $updatable['active'] = (bool) $data['active'];
        }

        $offer->fill($updatable);
        $offer->save();

        $this->audit->record($user->bank_id, $user->id, 'buyer_offer', $offer->id, 'buyer_offer_updated', $updatable);

        return $offer->load(['material', 'buyer']);
    }

    private function validateMinMax(mixed $minKg, mixed $maxKg): void
    {
        $min = (float) ($minKg ?? 0);
        if ($min < 0) {
            throw ValidationException::withMessages([
                'min_kg' => ['Minimum pembelian tidak boleh negatif.'],
            ]);
        }
        if ($maxKg !== null && $maxKg !== '' && (float) $maxKg < $min) {
            throw ValidationException::withMessages([
                'max_kg' => ['Maksimum pembelian harus lebih besar atau sama dengan minimum pembelian.'],
            ]);
        }
    }
}
