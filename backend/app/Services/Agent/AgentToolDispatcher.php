<?php

namespace App\Services\Agent;

use App\Exceptions\DomainConflictException;
use App\Models\Approval;
use App\Models\BuyerOffer;
use App\Models\SalesOffer;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\MatchingService;
use App\Services\SalesOfferService;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

class AgentToolDispatcher
{
    public const READ_TOOLS = [
        'get_inventory',
        'search_buyers',
        'get_buyer_requirements',
        'calculate_net_value',
    ];

    public const ALL_TOOLS = [
        'add_stock_batch',
        'get_inventory',
        'search_buyers',
        'get_buyer_requirements',
        'calculate_net_value',
        'create_offer_draft',
        'request_approval',
        'record_approved_offer',
    ];

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly MatchingService $matching,
        private readonly SalesOfferService $salesOffers,
    ) {}

    public function getReadToolDefinitions(): array
    {
        return array_values(array_filter(
            $this->getToolDefinitions(),
            fn (array $t) => in_array($t['name'], self::READ_TOOLS, true)
        ));
    }

    public function getToolDefinitions(): array
    {
        return [
            [
                'name' => 'add_stock_batch',
                'description' => 'Catat batch stok material baru ke inventaris bank sampah sesuai permintaan eksplisit pengguna.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'material_id' => ['type' => 'integer', 'description' => 'ID material aktif'],
                        'quality' => ['type' => 'string', 'description' => 'Kualitas material (mis. bersih, kering)'],
                        'available_kg' => ['type' => 'number', 'description' => 'Berat stok dalam kg (> 0)'],
                        'location' => ['type' => 'string', 'description' => 'Lokasi penyimpanan (mis. Gudang A)'],
                        'notes' => ['type' => 'string', 'description' => 'Catatan opsional'],
                    ],
                    'required' => ['material_id', 'quality', 'available_kg', 'location'],
                ],
            ],
            [
                'name' => 'get_inventory',
                'description' => 'Ambil detail stok batch (material, kualitas, berat tersedia, lokasi, waktu update).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'stock_id' => ['type' => 'integer', 'description' => 'ID batch stok'],
                    ],
                    'required' => ['stock_id'],
                ],
            ],
            [
                'name' => 'search_buyers',
                'description' => 'Cari kandidat pengepul aktif yang cocok berdasarkan material, kualitas, kuantitas, dan area opsional, beserta alasan kandidat yang tidak memenuhi syarat.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'material_id' => ['type' => 'integer'],
                        'quality' => ['type' => 'string'],
                        'quantity_kg' => ['type' => 'number'],
                        'area' => ['type' => 'string'],
                    ],
                    'required' => ['material_id', 'quality', 'quantity_kg'],
                ],
            ],
            [
                'name' => 'get_buyer_requirements',
                'description' => 'Ambil syarat beli pengepul (minimum, maksimum, kualitas, harga/kg, biaya angkut, timestamp update).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'buyer_offer_id' => ['type' => 'integer'],
                    ],
                    'required' => ['buyer_offer_id'],
                ],
            ],
            [
                'name' => 'calculate_net_value',
                'description' => 'Hitung gross, total biaya, dan nilai bersih secara deterministik.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'quantity_kg' => ['type' => 'number'],
                        'price_per_kg' => ['type' => 'number'],
                        'costs' => ['type' => ['number', 'null']],
                    ],
                    'required' => ['quantity_kg', 'price_per_kg', 'costs'],
                ],
            ],
            [
                'name' => 'create_offer_draft',
                'description' => 'Buat draft penawaran penjualan (tidak mengurangi stok dan belum dikirim).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'stock_id' => ['type' => 'integer'],
                        'buyer_offer_id' => ['type' => 'integer'],
                        'quantity_kg' => ['type' => 'number'],
                    ],
                    'required' => ['stock_id', 'buyer_offer_id', 'quantity_kg'],
                ],
            ],
            [
                'name' => 'request_approval',
                'description' => 'Ajukan permintaan persetujuan eksplisit dari pengelola untuk draft penawaran.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'offer_id' => ['type' => 'integer'],
                        'version' => ['type' => 'integer'],
                    ],
                    'required' => ['offer_id', 'version'],
                ],
            ],
            [
                'name' => 'record_approved_offer',
                'description' => 'Catat penawaran yang sudah disetujui untuk versi aktif dan kembalikan pesan siap salin.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'approval_id' => ['type' => 'integer'],
                    ],
                    'required' => ['approval_id'],
                ],
            ],
        ];
    }

    public function dispatch(User $user, string $toolName, array $input): array
    {
        return match ($toolName) {
            'add_stock_batch' => $this->addStockBatch($user, $input),
            'get_inventory' => $this->getInventory($user, $input),
            'search_buyers' => $this->searchBuyers($user, $input),
            'get_buyer_requirements' => $this->getBuyerRequirements($user, $input),
            'calculate_net_value' => $this->calculateNetValue($input),
            'create_offer_draft' => $this->createOfferDraft($user, $input),
            'request_approval' => $this->requestApproval($user, $input),
            'record_approved_offer' => $this->recordApprovedOffer($user, $input),
            default => throw new InvalidArgumentException("Tool '{$toolName}' tidak terdaftar."),
        };
    }

    private function addStockBatch(User $user, array $input): array
    {
        $batch = $this->inventory->createBatch($user, [
            'material_id' => (int) ($input['material_id'] ?? 0),
            'quality' => (string) ($input['quality'] ?? 'bersih'),
            'available_kg' => (float) ($input['available_kg'] ?? 0),
            'location' => (string) ($input['location'] ?? 'Gudang Utama'),
            'notes' => $input['notes'] ?? 'Ditambahkan melalui instruksi AI Agent',
        ]);

        return [
            'stock_id' => $batch->id,
            'material_id' => $batch->material_id,
            'material' => $batch->material->name,
            'quality' => $batch->quality,
            'available_kg' => (float) $batch->available_kg,
            'location' => $batch->location,
            'updated_at' => $batch->updated_at?->toIso8601String(),
        ];
    }

    private function getInventory(User $user, array $input): array
    {
        $stockId = (int) ($input['stock_id'] ?? 0);
        if ($stockId <= 0) {
            throw new InvalidArgumentException('Parameter stock_id wajib diisi.');
        }

        $batch = $this->inventory->getBatch($user, $stockId);

        return [
            'stock_id' => $batch->id,
            'material_id' => $batch->material_id,
            'material' => $batch->material->name,
            'quality' => $batch->quality,
            'available_kg' => (float) $batch->available_kg,
            'location' => $batch->location,
            'updated_at' => $batch->updated_at?->toIso8601String(),
        ];
    }

    private function searchBuyers(User $user, array $input): array
    {
        $materialId = (int) ($input['material_id'] ?? 0);
        $quality = trim((string) ($input['quality'] ?? ''));
        $quantityKg = (float) ($input['quantity_kg'] ?? 0);
        $area = isset($input['area']) && trim((string) $input['area']) !== '' ? trim((string) $input['area']) : null;

        if ($materialId <= 0 || $quality === '' || $quantityKg <= 0) {
            throw new InvalidArgumentException('Parameter material_id, quality, dan quantity_kg wajib valid.');
        }

        $offers = BuyerOffer::query()
            ->with(['buyer', 'material'])
            ->where('material_id', $materialId)
            ->whereHas('buyer', fn ($q) => $q->where('bank_id', $user->bank_id))
            ->get();

        $eligible = [];
        $ineligible = [];

        foreach ($offers as $offer) {
            $reasons = [];

            if (! $offer->buyer->active) {
                $reasons[] = 'Pengepul berstatus nonaktif';
            }
            if (! $offer->active) {
                $reasons[] = 'Penawaran beli berstatus nonaktif';
            }
            if (mb_strtolower(trim($offer->quality)) !== mb_strtolower($quality)) {
                $reasons[] = "Kualitas tidak cocok (stok: {$quality}, syarat: {$offer->quality})";
            }
            if ($area !== null && mb_strtolower(trim($offer->buyer->area)) !== mb_strtolower($area)) {
                $reasons[] = "Area tidak sesuai ({$offer->buyer->area})";
            }
            if ($quantityKg < (float) $offer->min_kg) {
                $reasons[] = "Volume {$quantityKg} kg di bawah minimum pembelian ({$offer->min_kg} kg)";
            }
            if ($offer->max_kg !== null && $quantityKg > (float) $offer->max_kg) {
                $reasons[] = "Volume {$quantityKg} kg melebihi maksimum pembelian ({$offer->max_kg} kg)";
            }

            $entry = [
                'buyer_offer_id' => $offer->id,
                'buyer_id' => $offer->buyer_id,
                'buyer_name' => $offer->buyer->name,
                'area' => $offer->buyer->area,
                'quality' => $offer->quality,
                'min_kg' => (float) $offer->min_kg,
                'max_kg' => $offer->max_kg !== null ? (float) $offer->max_kg : null,
                'source' => $offer->source,
                'eligible' => $reasons === [],
                'ineligible_reasons' => $reasons,
            ];

            if ($reasons === []) {
                $eligible[] = $entry;
            } else {
                $ineligible[] = $entry;
            }
        }

        return [
            'eligible_count' => count($eligible),
            'ineligible_count' => count($ineligible),
            'eligible_candidates' => $eligible,
            'ineligible_candidates' => $ineligible,
        ];
    }

    private function getBuyerRequirements(User $user, array $input): array
    {
        $buyerOfferId = (int) ($input['buyer_offer_id'] ?? 0);
        if ($buyerOfferId <= 0) {
            throw new InvalidArgumentException('Parameter buyer_offer_id wajib diisi.');
        }

        $offer = BuyerOffer::with(['buyer', 'material'])->findOrFail($buyerOfferId);
        if ((int) $offer->buyer->bank_id !== (int) $user->bank_id) {
            throw new AuthorizationException('Penawaran pengepul bukan milik bank sampah Anda.');
        }

        return [
            'buyer_offer_id' => $offer->id,
            'buyer_id' => $offer->buyer_id,
            'buyer_name' => $offer->buyer->name,
            'area' => $offer->buyer->area,
            'material' => $offer->material->name,
            'quality' => $offer->quality,
            'price_per_kg' => (float) $offer->price_per_kg,
            'min_kg' => (float) $offer->min_kg,
            'max_kg' => $offer->max_kg !== null ? (float) $offer->max_kg : null,
            'transport_cost' => $offer->transport_cost !== null ? (float) $offer->transport_cost : null,
            'source' => $offer->source,
            'active' => $offer->active,
            'updated_at' => $offer->updated_at?->toIso8601String(),
        ];
    }

    private function calculateNetValue(array $input): array
    {
        $quantityKg = (float) ($input['quantity_kg'] ?? 0);
        $pricePerKg = (float) ($input['price_per_kg'] ?? 0);
        $costs = array_key_exists('costs', $input) && $input['costs'] !== null ? (float) $input['costs'] : null;

        return $this->matching->calculateNetValue($quantityKg, $pricePerKg, $costs);
    }

    private function createOfferDraft(User $user, array $input): array
    {
        $stockId = (int) ($input['stock_id'] ?? 0);
        $buyerOfferId = (int) ($input['buyer_offer_id'] ?? 0);
        $quantityKg = (float) ($input['quantity_kg'] ?? 0);

        $offer = $this->salesOffers->createDraft($user, $stockId, $buyerOfferId, $quantityKg);

        return [
            'offer_id' => $offer->id,
            'version' => $offer->version,
            'status' => $offer->status,
            'buyer_name' => $offer->buyer->name,
            'quantity_kg' => (float) $offer->quantity_kg,
            'price_per_kg' => (float) $offer->price_per_kg,
            'transport_cost' => $offer->transport_cost !== null ? (float) $offer->transport_cost : null,
            'gross_amount' => (float) $offer->gross_amount,
            'net_amount' => $offer->net_amount !== null ? (float) $offer->net_amount : null,
            'draft_message' => $offer->draft_message,
            'stock_deducted' => false,
        ];
    }

    private function requestApproval(User $user, array $input): array
    {
        $offerId = (int) ($input['offer_id'] ?? 0);
        $version = isset($input['version']) ? (int) $input['version'] : null;

        $result = $this->salesOffers->requestApproval($user, $offerId, $version);

        return [
            'offer_id' => $result['offer']->id,
            'version' => $result['offer']->version,
            'status' => $result['offer']->status,
            'approval_id' => $result['approval']->id,
            'approval_status' => $result['approval']->status,
        ];
    }

    private function recordApprovedOffer(User $user, array $input): array
    {
        $approvalId = (int) ($input['approval_id'] ?? 0);
        if ($approvalId <= 0) {
            throw new InvalidArgumentException('Parameter approval_id wajib diisi.');
        }

        $approval = Approval::with('offer.buyer')->findOrFail($approvalId);
        $offer = $approval->offer;

        if ((int) $offer->bank_id !== (int) $user->bank_id) {
            throw new AuthorizationException('Persetujuan ini bukan milik bank sampah Anda.');
        }

        if ($approval->status !== Approval::STATUS_APPROVED) {
            throw new DomainConflictException('Approval belum berstatus disetujui.');
        }

        if ((int) $approval->offer_version !== (int) $offer->version) {
            throw new DomainConflictException('Approval bukan untuk versi penawaran aktif saat ini.');
        }

        if (! in_array($offer->status, [SalesOffer::STATUS_APPROVED, SalesOffer::STATUS_SENT_MANUAL, SalesOffer::STATUS_COMPLETED], true)) {
            throw new DomainConflictException("Status penawaran ({$offer->status}) tidak valid untuk dicatat.");
        }

        return [
            'offer_id' => $offer->id,
            'version' => $offer->version,
            'status' => $offer->status,
            'buyer_name' => $offer->buyer->name,
            'buyer_contact' => $offer->buyer->contact,
            'draft_message' => $offer->draft_message,
            'manual_send_required' => true,
        ];
    }
}
