<?php

namespace App\Services\Agent;

use App\Models\Material;
use App\Models\StockBatch;
use App\Models\User;
use Throwable;

class AgentIntentParser
{
    public function __construct(
        private readonly AgentLlmClient $llmClient,
    ) {}

    /**
     * Parse free-form Indonesian instruction into structured slots with LLM + deterministic fallback.
     */
    public function parse(User $user, string $instruction, array $explicitOverrides = []): array
    {
        $materials = Material::where('active', true)->get(['id', 'name', 'unit']);
        $batches = StockBatch::with('material:id,name')
            ->where('bank_id', $user->bank_id)
            ->get(['id', 'material_id', 'quality', 'available_kg', 'location']);

        $llmError = null;
        $parsed = null;

        if (config('sirkula.agent.intent_enabled', true) && $this->llmClient->isExternalProviderEnabled()) {
            try {
                $parsed = $this->parseWithLlm($instruction, $materials->toArray(), $batches->toArray());
            } catch (Throwable $e) {
                $llmError = $this->llmClient->sanitizeError($e->getMessage());
            }
        }

        if ($parsed === null) {
            $parsed = $this->parseDeterministic($instruction, $materials, $batches);
            $parsed['parser_source'] = 'deterministic';
        } else {
            $parsed['parser_source'] = 'llm';
        }

        if ($llmError !== null) {
            $parsed['llm_error'] = $llmError;
        }

        return $this->applyExplicitOverrides($parsed, $explicitOverrides, $materials, $batches);
    }

    private function parseWithLlm(string $instruction, array $materials, array $batches): array
    {
        $context = [
            'materials' => $materials,
            'stock_batches' => array_map(fn (array $b) => [
                'id' => $b['id'],
                'material_id' => $b['material_id'],
                'material_name' => $b['material']['name'] ?? null,
                'quality' => $b['quality'],
                'available_kg' => (float) $b['available_kg'],
                'location' => $b['location'],
            ], $batches),
        ];

        $systemPrompt = implode("\n", [
            'Anda adalah parser intent SIRKULA untuk bank sampah.',
            'Ekstrak instruksi pengguna Indonesia (termasuk bahasa santai/typo/angka terbilang) ke JSON ketat.',
            'Field wajib JSON:',
            '- intent: "add_stock_and_find_buyers" | "add_stock" | "find_buyers" | "unsupported"',
            '- material_id: integer atau null (cocokkan dengan materials)',
            '- material_name: string atau null (mis. "PET" untuk botol plastik/PET bening, "Kardus" untuk kardus/karton)',
            '- quality: string atau null (mis. "bersih" untuk bening/bersih, "kering", "kotor", "campuran")',
            '- quantity_kg: number atau null (ubah kata bilangan mis. "seratus" -> 100)',
            '- location: string atau null (lokasi gudang jika disebut)',
            '- area: string atau null (area pengepul jika disebut)',
            '- objective: "highest_net" | "highest_price_per_kg"',
            '- auto_draft: boolean (true jika pengguna meminta langsung dibuatkan draft penawaran)',
            '- unsupported_constraint: boolean (true jika instruksi meminta syarat yang tidak didukung sistem seperti "belum dihubungi", "bayar DP dulu", "prediksi harga besok")',
            '- ambiguous: boolean',
            '- question: string atau null (pertanyaan klarifikasi singkat jika ambiguous=true)',
            '- confidence: number antara 0 dan 1',
        ]);

        $raw = $this->llmClient->chatJson([
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => json_encode([
                'instruction' => $instruction,
                'context' => $context,
            ])],
        ], ['timeout' => 10, 'temperature' => 0.1]);

        return [
            'intent' => (string) ($raw['intent'] ?? 'find_buyers'),
            'material_id' => isset($raw['material_id']) ? (int) $raw['material_id'] : null,
            'material_name' => $raw['material_name'] ?? null,
            'quality' => $raw['quality'] ?? null,
            'quantity_kg' => isset($raw['quantity_kg']) && is_numeric($raw['quantity_kg']) ? (float) $raw['quantity_kg'] : null,
            'location' => $raw['location'] ?? null,
            'area' => $raw['area'] ?? null,
            'objective' => ($raw['objective'] ?? 'highest_net') === 'highest_price_per_kg' ? 'highest_price_per_kg' : 'highest_net',
            'auto_draft' => (bool) ($raw['auto_draft'] ?? false),
            'unsupported_constraint' => (bool) ($raw['unsupported_constraint'] ?? false),
            'ambiguous' => (bool) ($raw['ambiguous'] ?? false),
            'question' => $raw['question'] ?? null,
            'confidence' => isset($raw['confidence']) ? (float) $raw['confidence'] : 0.8,
        ];
    }

    private function parseDeterministic(string $instruction, $materials, $batches): array
    {
        $lower = mb_strtolower(trim($instruction));

        // Detect unsupported constraints
        foreach (['belum dihubungi', 'yang belum pernah', 'prediksi harga', 'ramal', 'gps', 'lacak truk', 'transfer otomatis', 'bayar otomatis'] as $phrase) {
            if (str_contains($lower, $phrase)) {
                return [
                    'intent' => 'unsupported',
                    'material_id' => null,
                    'material_name' => null,
                    'quality' => null,
                    'quantity_kg' => null,
                    'location' => null,
                    'area' => null,
                    'objective' => 'highest_net',
                    'auto_draft' => false,
                    'unsupported_constraint' => true,
                    'ambiguous' => true,
                    'question' => "Permintaan memuat syarat '{$phrase}' yang belum tersedia di sistem. Sebutkan material, jumlah kg, atau area yang ingin dicari.",
                    'confidence' => 0.85,
                ];
            }
        }

        // Detect add_stock intent
        $isAddStock = false;
        foreach (['tambah stok', 'tambahkan stok', 'catat stok', 'input stok', 'masukkan stok', 'add stok', 'add stock', 'stok baru', 'ada stok baru', 'terima setoran'] as $kw) {
            if (str_contains($lower, $kw)) {
                $isAddStock = true;
                break;
            }
        }

        $wantsDraft = false;
        foreach (['draft', 'buatin draft', 'bikinin draft', 'buatkan draft', 'siapkan penawaran', 'langsung cariin', 'langsung carikan'] as $kw) {
            if (str_contains($lower, $kw)) {
                $wantsDraft = true;
                break;
            }
        }

        $intent = $isAddStock
            ? ($wantsDraft || str_contains($lower, 'cari') || str_contains($lower, 'pengepul') || str_contains($lower, 'pembeli')
                ? 'add_stock_and_find_buyers'
                : 'add_stock')
            : 'find_buyers';

        // Match material (including synonyms & common typos)
        $matchedMaterial = null;
        $synonyms = [
            'pet' => ['pet', 'botol plastik', 'botol bening', 'plastik bening', 'botol pet'],
            'kardus' => ['kardus', 'karton', 'dus', 'krdus'],
        ];

        foreach ($materials as $m) {
            $mNameLower = mb_strtolower($m->name);
            if (str_contains($lower, $mNameLower)) {
                $matchedMaterial = $m;
                break;
            }
            foreach ($synonyms[$mNameLower] ?? [] as $syn) {
                if (str_contains($lower, $syn)) {
                    $matchedMaterial = $m;
                    break 2;
                }
            }
        }

        // Quality extraction
        $quality = null;
        if (str_contains($lower, 'bersih') || str_contains($lower, 'bening')) {
            $quality = 'bersih';
        } elseif (str_contains($lower, 'kering')) {
            $quality = 'kering';
        } elseif (str_contains($lower, 'kotor')) {
            $quality = 'kotor';
        } elseif (str_contains($lower, 'campuran') || str_contains($lower, 'campur')) {
            $quality = 'campuran';
        }

        // Quantity extraction (numeric or Indonesian number words)
        $quantityKg = $this->extractQuantity($lower);

        // Location extraction ("di Gudang A", "lokasi Gudang B")
        $location = null;
        if (preg_match('/(?:di|lokasi)\s+(gudang\s+[a-z0-9_-]+|[a-z]+\s+[a-z0-9_-]+)/i', $instruction, $locMatch)) {
            $candidateLoc = trim($locMatch[1]);
            if (! str_contains(mb_strtolower($candidateLoc), 'area') && ! str_contains(mb_strtolower($candidateLoc), 'denpasar')) {
                $location = $candidateLoc;
            }
        }

        // Area extraction ("area Denpasar Selatan", "wilayah Gianyar")
        $area = null;
        if (preg_match('/(?:area|wilayah|daerah)\s+([a-zA-Z\s]+?)(?=\s+(?:dengan|nilai|harga|untuk|lalu|dan|$))/i', $instruction, $areaMatch)) {
            $area = trim($areaMatch[1]);
        } elseif (str_contains($lower, 'denpasar selatan')) {
            $area = 'Denpasar Selatan';
        }

        // Objective
        $objective = str_contains($lower, 'harga per kg tertinggi') || str_contains($lower, 'harga tertinggi per kg')
            ? 'highest_price_per_kg'
            : 'highest_net';

        // Ambiguity checks
        $ambiguous = false;
        $question = null;

        if ($isAddStock) {
            if (! $matchedMaterial) {
                $ambiguous = true;
                $question = 'Material apa yang ingin ditambahkan ke inventaris (mis. PET atau Kardus)?';
            } elseif ($quantityKg === null || $quantityKg <= 0) {
                $ambiguous = true;
                $question = "Berapa kg {$matchedMaterial->name} yang ingin ditambahkan ke inventaris?";
            }
        } else {
            foreach (['sebagian', 'beberapa', 'sedikit', 'setengah'] as $ambigWord) {
                if (str_contains($lower, $ambigWord) && $quantityKg === null) {
                    $ambiguous = true;
                    $question = 'Berapa kg tepatnya yang ingin dijual?';
                    break;
                }
            }
        }

        return [
            'intent' => $intent,
            'material_id' => $matchedMaterial?->id,
            'material_name' => $matchedMaterial?->name,
            'quality' => $quality,
            'quantity_kg' => $quantityKg,
            'location' => $location,
            'area' => $area,
            'objective' => $objective,
            'auto_draft' => $wantsDraft || $intent === 'add_stock_and_find_buyers',
            'unsupported_constraint' => false,
            'ambiguous' => $ambiguous,
            'question' => $question,
            'confidence' => $ambiguous ? 0.6 : 0.85,
        ];
    }

    private function applyExplicitOverrides(array $parsed, array $overrides, $materials, $batches): array
    {
        if (! empty($overrides['stock_id'])) {
            $batch = $batches->firstWhere('id', (int) $overrides['stock_id']);
            if ($batch) {
                $parsed['stock_id'] = $batch->id;
                $parsed['material_id'] = $batch->material_id;
                $parsed['material_name'] = $batch->material?->name ?? $parsed['material_name'];
                $parsed['quality'] = $batch->quality;
            }
        }

        if (isset($overrides['quantity_kg']) && is_numeric($overrides['quantity_kg'])) {
            $parsed['quantity_kg'] = (float) $overrides['quantity_kg'];
            $parsed['ambiguous'] = false;
            $parsed['question'] = null;
        }

        if (! empty($overrides['area'])) {
            $parsed['area'] = trim((string) $overrides['area']);
        }

        if (! empty($overrides['location'])) {
            $parsed['location'] = trim((string) $overrides['location']);
        }

        // Resolve material_id from material_name if LLM returned name only
        if (empty($parsed['material_id']) && ! empty($parsed['material_name'])) {
            $nameLower = mb_strtolower((string) $parsed['material_name']);
            $found = $materials->first(fn ($m) => mb_strtolower($m->name) === $nameLower);
            if ($found) {
                $parsed['material_id'] = $found->id;
            }
        }

        return $parsed;
    }

    private function extractQuantity(string $lower): ?float
    {
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(?:kg|kilo|kilogram)\b/i', $lower, $m)) {
            return (float) str_replace(',', '.', $m[1]);
        }

        // Word-number patterns like "seratus kilo", "lima puluh kg", "dua ratus kilo"
        $wordMap = [
            'seratus lima puluh' => 150.0,
            'seratus' => 100.0,
            'dua ratus' => 200.0,
            'lima puluh' => 50.0,
            'delapan puluh' => 80.0,
            'tujuh puluh lima' => 75.0,
            'seribu' => 1000.0,
        ];

        foreach ($wordMap as $phrase => $val) {
            if (preg_match('/\b'.preg_quote($phrase, '/').'\s*(?:kg|kilo|kilogram)?\b/i', $lower)) {
                if (str_contains($lower, $phrase.' kg') || str_contains($lower, $phrase.' kilo') || str_contains($lower, $phrase.' kilogram')) {
                    return $val;
                }
            }
        }

        return null;
    }
}
