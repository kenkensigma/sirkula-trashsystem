<?php

namespace App\Services\Agent;

use App\Models\BuyerOffer;
use App\Models\SalesOffer;
use App\Models\StockBatch;
use App\Models\User;
use Throwable;

class DashboardInsightService
{
    public function __construct(
        private readonly AgentLlmClient $llmClient,
    ) {}

    public function getInsights(User $user): array
    {
        $bankId = (int) $user->bank_id;
        $insights = [];

        $staleThreshold = now()->subDays(30);
        $staleOffers = BuyerOffer::with(['buyer', 'material'])
            ->whereHas('buyer', fn ($q) => $q->where('bank_id', $bankId))
            ->where('active', true)
            ->where('updated_at', '<', $staleThreshold)
            ->get();

        foreach ($staleOffers as $offer) {
            $insights[] = [
                'type' => 'stale_buyer_offer',
                'severity' => 'warning',
                'entity_type' => 'buyer_offer',
                'entity_id' => $offer->id,
                'message' => "Harga {$offer->material->name} dari {$offer->buyer->name} belum diperbarui lebih dari 30 hari.",
            ];
        }

        $missingTransport = BuyerOffer::with(['buyer', 'material'])
            ->whereHas('buyer', fn ($q) => $q->where('bank_id', $bankId))
            ->where('active', true)
            ->whereNull('transport_cost')
            ->get();

        foreach ($missingTransport as $offer) {
            $insights[] = [
                'type' => 'incomplete_transport_cost',
                'severity' => 'info',
                'entity_type' => 'buyer_offer',
                'entity_id' => $offer->id,
                'message' => "Biaya angkut {$offer->buyer->name} untuk {$offer->material->name} masih kosong; nilai bersih belum bisa dihitung penuh.",
            ];
        }

        $activeBatchIdsWithOffers = SalesOffer::where('bank_id', $bankId)
            ->whereIn('status', [SalesOffer::STATUS_DRAFT, SalesOffer::STATUS_PENDING_APPROVAL, SalesOffer::STATUS_APPROVED, SalesOffer::STATUS_SENT_MANUAL])
            ->pluck('batch_id')
            ->all();

        $unmatchedBatches = StockBatch::with('material')
            ->where('bank_id', $bankId)
            ->where('available_kg', '>', 0)
            ->whereNotIn('id', $activeBatchIdsWithOffers)
            ->get();

        foreach ($unmatchedBatches as $batch) {
            $insights[] = [
                'type' => 'unmatched_stock',
                'severity' => 'action',
                'entity_type' => 'stock_batch',
                'entity_id' => $batch->id,
                'message' => "Stok {$batch->material->name} ({$batch->quality}) {$batch->available_kg} kg di {$batch->location} belum memiliki penawaran aktif.",
            ];
        }

        $summary = count($insights) > 0
            ? count($insights).' hal operasional terdeteksi untuk ditinjau.'
            : 'Semua stok aktif dan data pengepul dalam kondisi terpantau.';

        if ($insights !== [] && $this->llmClient->isExternalProviderEnabled()) {
            try {
                $res = $this->llmClient->chatWithTools([
                    [
                        'role' => 'system',
                        'content' => 'Buat 1 kalimat ringkasan rekomendasi operasional bank sampah dari temuan JSON ini tanpa menambah angka atau klaim baru.',
                    ],
                    ['role' => 'user', 'content' => json_encode($insights)],
                ], [], ['temperature' => 0.2, 'timeout' => 8]);

                $text = trim((string) ($res['content'] ?? ''));
                if ($text !== '') {
                    $summary = $text;
                }
            } catch (Throwable) {
                // Keep deterministic summary
            }
        }

        return [
            'summary' => $summary,
            'insights' => $insights,
            'simulation' => (bool) config('sirkula.simulation_mode', true),
        ];
    }
}
