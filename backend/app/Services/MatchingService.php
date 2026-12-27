<?php

namespace App\Services;

use App\Exceptions\DomainConflictException;
use App\Models\BuyerOffer;
use App\Models\StockBatch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class MatchingService
{
    public function calculateNetValue(
        float $quantityKg,
        float $pricePerKg,
        ?float $transportCost,
        float $otherCosts = 0.0
    ): array {
        if ($quantityKg <= 0) {
            throw ValidationException::withMessages([
                'quantity_kg' => ['Kuantitas harus lebih dari 0 kg.'],
            ]);
        }

        $gross = round($quantityKg * $pricePerKg, 2);

        if ($transportCost === null) {
            return [
                'quantity_kg' => round($quantityKg, 3),
                'price_per_kg' => round($pricePerKg, 2),
                'gross' => $gross,
                'transport_cost' => null,
                'other_costs' => round($otherCosts, 2),
                'costs' => null,
                'net' => null,
                'data_complete' => false,
                'net_status' => 'incomplete',
                'assumptions' => ['Biaya angkut belum diisi; nilai bersih belum dapat dipastikan.'],
            ];
        }

        $costs = round($transportCost + $otherCosts, 2);
        $net = round($gross - $costs, 2);

        return [
            'quantity_kg' => round($quantityKg, 3),
            'price_per_kg' => round($pricePerKg, 2),
            'gross' => $gross,
            'transport_cost' => round($transportCost, 2),
            'other_costs' => round($otherCosts, 2),
            'costs' => $costs,
            'net' => $net,
            'data_complete' => true,
            'net_status' => 'complete',
            'assumptions' => ['Biaya angkut ditanggung penjual sesuai data penawaran.'],
        ];
    }

    public function findMatches(
        User $user,
        int $stockId,
        ?float $quantityKg = null,
        string $objective = 'highest_net',
        ?string $area = null
    ): array {
        $batch = StockBatch::with('material')->findOrFail($stockId);

        if ((int) $batch->bank_id !== (int) $user->bank_id) {
            throw new AuthorizationException('Stok ini bukan milik bank sampah Anda.');
        }

        if ((float) $batch->available_kg <= 0) {
            throw new DomainConflictException(
                'Stok batch ini kosong (0 kg), tidak dapat dicocokkan.',
                ['stock_id' => ['Stok tersedia adalah 0 kg.']]
            );
        }

        $qty = $quantityKg !== null ? round($quantityKg, 3) : round((float) $batch->available_kg, 3);

        if ($qty <= 0) {
            throw ValidationException::withMessages([
                'quantity_kg' => ['Kuantitas yang diminta harus lebih dari 0 kg.'],
            ]);
        }

        if ($qty > round((float) $batch->available_kg, 3)) {
            throw ValidationException::withMessages([
                'quantity_kg' => ["Kuantitas ({$qty} kg) melebihi stok tersedia ({$batch->available_kg} kg)."],
            ]);
        }

        $offers = BuyerOffer::query()
            ->with(['buyer', 'material'])
            ->where('material_id', $batch->material_id)
            ->whereHas('buyer', fn ($q) => $q->where('bank_id', $user->bank_id))
            ->get();

        $options = [];
        $hasSimulation = config('sirkula.simulation_mode', true);

        foreach ($offers as $offer) {
            if ($offer->source === 'simulation') {
                $hasSimulation = true;
            }

            $reasons = [];

            if (! $offer->buyer->active) {
                $reasons[] = 'Pengepul berstatus nonaktif';
            }

            if (! $offer->active) {
                $reasons[] = 'Penawaran beli berstatus nonaktif';
            }

            if (mb_strtolower(trim($offer->quality)) !== mb_strtolower(trim($batch->quality))) {
                $reasons[] = "Kualitas tidak cocok (stok: {$batch->quality}, syarat pengepul: {$offer->quality})";
            }

            if ($area !== null && trim($area) !== '' && mb_strtolower(trim($offer->buyer->area)) !== mb_strtolower(trim($area))) {
                $reasons[] = "Area tidak sesuai (filter: {$area}, area pengepul: {$offer->buyer->area})";
            }

            if ($qty < (float) $offer->min_kg) {
                $reasons[] = "Volume {$qty} kg di bawah minimum pembelian ({$offer->min_kg} kg)";
            }

            if ($offer->max_kg !== null && $qty > (float) $offer->max_kg) {
                $reasons[] = "Volume {$qty} kg melebihi batas maksimum pembelian ({$offer->max_kg} kg)";
            }

            $calc = $this->calculateNetValue(
                $qty,
                (float) $offer->price_per_kg,
                $offer->transport_cost !== null ? (float) $offer->transport_cost : null,
                0.0
            );

            $options[] = [
                'buyer_id' => $offer->buyer_id,
                'buyer_name' => $offer->buyer->name,
                'buyer_area' => $offer->buyer->area,
                'buyer_contact' => $offer->buyer->contact,
                'buyer_offer_id' => $offer->id,
                'material' => $batch->material->name,
                'quality' => $offer->quality,
                'quantity_kg' => $qty,
                'price_per_kg' => (float) $offer->price_per_kg,
                'min_kg' => (float) $offer->min_kg,
                'max_kg' => $offer->max_kg !== null ? (float) $offer->max_kg : null,
                'transport_cost' => $calc['transport_cost'],
                'gross' => $calc['gross'],
                'net' => $calc['net'],
                'data_complete' => $calc['data_complete'],
                'net_status' => $calc['net_status'],
                'assumptions' => $calc['assumptions'],
                'eligible' => $reasons === [],
                'ineligible_reasons' => $reasons,
                'source' => $offer->source,
                'updated_at' => $offer->updated_at?->toIso8601String(),
            ];
        }

        usort($options, function (array $a, array $b) use ($objective): int {
            if ($a['eligible'] !== $b['eligible']) {
                return $a['eligible'] ? -1 : 1;
            }
            if ($a['data_complete'] !== $b['data_complete']) {
                return $a['data_complete'] ? -1 : 1;
            }
            if ($objective === 'highest_price_per_kg') {
                return ($b['price_per_kg'] <=> $a['price_per_kg']);
            }
            $netA = $a['net'] ?? $a['gross'];
            $netB = $b['net'] ?? $b['gross'];

            return $netB <=> $netA;
        });

        $eligibleCompleteCount = count(array_filter(
            $options,
            fn (array $o) => $o['eligible'] && $o['data_complete']
        ));

        return [
            'stock' => [
                'id' => $batch->id,
                'material_id' => $batch->material_id,
                'material' => $batch->material->name,
                'quality' => $batch->quality,
                'available_kg' => (float) $batch->available_kg,
                'location' => $batch->location,
                'updated_at' => $batch->updated_at?->toIso8601String(),
            ],
            'requested_quantity_kg' => $qty,
            'objective' => $objective,
            'has_complete_recommendation' => $eligibleCompleteCount > 0,
            'options' => $options,
            'currency' => config('sirkula.currency', 'IDR'),
            'simulation' => $hasSimulation,
        ];
    }
}
