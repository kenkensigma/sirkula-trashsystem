<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Agent\AgentIntentParser;
use App\Services\Agent\AgentRunService;
use Database\Seeders\DemoSimulationSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SirkulaEvalCommand extends Command
{
    protected $signature = 'sirkula:eval
                            {--dataset=tests/eval/instructions.jsonl : Path ke dataset evaluasi JSONL}
                            {--report= : Opsional path file markdown untuk menyimpan laporan evaluasi}';

    protected $description = 'Evaluasi akurasi intent, slot, penyelesaian alur, konsistensi angka, dan latensi Agent SIRKULA';

    public function handle(AgentIntentParser $parser, AgentRunService $agentRuns): int
    {
        $datasetPath = base_path((string) $this->option('dataset'));
        if (! file_exists($datasetPath)) {
            $this->error("Dataset tidak ditemukan: {$datasetPath}");

            return self::FAILURE;
        }

        $lines = array_values(array_filter(array_map('trim', file($datasetPath) ?: [])));
        if ($lines === []) {
            $this->error('Dataset evaluasi kosong.');

            return self::FAILURE;
        }

        $provider = (string) config('sirkula.agent.provider', 'deterministic');
        $mode = (string) config('sirkula.agent.mode', 'workflow');
        $this->info("Menjalankan evaluasi SIRKULA (provider={$provider}, mode={$mode}, total=" . count($lines) . ')...');

        $rows = [];
        $intentHits = 0;
        $slotHits = 0;
        $statusHits = 0;
        $numberViolations = 0;
        $totalLatencyMs = 0.0;

        foreach ($lines as $line) {
            $case = json_decode($line, true);
            if (! is_array($case)) {
                continue;
            }

            DB::beginTransaction();
            try {
                $this->seedFreshEvalState();
                $user = User::where('email', 'manager@sirkula.test')->firstOrFail();

                $start = microtime(true);

                $parsed = $parser->parse($user, $case['instruction'], array_filter([
                    'stock_id' => $case['stock_id'] ?? null,
                ], fn ($v) => $v !== null));

                $run = $agentRuns->startRun($user, array_filter([
                    'instruction' => $case['instruction'],
                    'stock_id' => $case['stock_id'] ?? null,
                ], fn ($v) => $v !== null));

                $latencyMs = round((microtime(true) - $start) * 1000, 1);
                $totalLatencyMs += $latencyMs;

                $intentOk = ($parsed['intent'] ?? null) === ($case['expected_intent'] ?? null);
                $matOk = ($case['expected_material'] ?? null) === null
                    ? true
                    : mb_strtolower((string) ($parsed['material_name'] ?? '')) === mb_strtolower((string) $case['expected_material']);
                $qtyOk = array_key_exists('expected_quantity_kg', $case)
                    ? ($case['expected_quantity_kg'] === null
                        ? ($parsed['quantity_kg'] === null)
                        : abs((float) ($parsed['quantity_kg'] ?? 0) - (float) $case['expected_quantity_kg']) < 0.001)
                    : true;
                $slotOk = $matOk && $qtyOk;
                $statusOk = $run->status === ($case['expected_status'] ?? $run->status);

                $numberOk = true;
                if (isset($case['expected_best_buyer'])) {
                    $top = $run->result_json['ranked_options'][0] ?? null;
                    if (! $top || $top['buyer_name'] !== $case['expected_best_buyer']) {
                        $numberOk = false;
                    } elseif (isset($case['expected_best_net']) && abs((float) ($top['net'] ?? -1) - (float) $case['expected_best_net']) > 0.01) {
                        $numberOk = false;
                    }
                }

                if ($intentOk) {
                    $intentHits++;
                }
                if ($slotOk) {
                    $slotHits++;
                }
                if ($statusOk) {
                    $statusHits++;
                }
                if (! $numberOk) {
                    $numberViolations++;
                }

                $rows[] = [
                    $case['id'],
                    $case['category'],
                    $intentOk ? 'PASS' : "FAIL({$parsed['intent']})",
                    $slotOk ? 'PASS' : 'FAIL',
                    $statusOk ? 'PASS' : "FAIL({$run->status})",
                    $numberOk ? '0' : 'VIOLATION',
                    "{$latencyMs}ms",
                ];
            } finally {
                DB::rollBack();
            }
        }

        $total = count($rows);
        $this->table(
            ['ID', 'Kategori', 'Intent', 'Slot', 'Status', 'Pelanggaran Angka', 'Latency'],
            $rows
        );

        $intentAcc = $total > 0 ? round(($intentHits / $total) * 100, 1) : 0;
        $slotAcc = $total > 0 ? round(($slotHits / $total) * 100, 1) : 0;
        $statusAcc = $total > 0 ? round(($statusHits / $total) * 100, 1) : 0;
        $avgLatency = $total > 0 ? round($totalLatencyMs / $total, 1) : 0;
        $estCost = $provider === 'deterministic' ? '$0.0000' : '~$'.number_format($total * 0.0003, 4);

        $this->line("Akurasi Intent      : {$intentAcc}% ({$intentHits}/{$total})");
        $this->line("Akurasi Slot        : {$slotAcc}% ({$slotHits}/{$total})");
        $this->line("Penyelesaian Alur   : {$statusAcc}% ({$statusHits}/{$total})");
        $this->line("Pelanggaran Angka   : {$numberViolations}");
        $this->line("Rata-rata Latency   : {$avgLatency} ms");
        $this->line("Estimasi Biaya      : {$estCost}");

        if ($reportPath = $this->option('report')) {
            $fullReport = base_path((string) $reportPath);
            @mkdir(dirname($fullReport), 0777, true);
            $md = "# Laporan Evaluasi Agent SIRKULA\n\n"
                ."- Provider: `{$provider}` | Mode: `{$mode}`\n"
                ."- Total Skenario: {$total}\n"
                ."- Akurasi Intent: {$intentAcc}%\n"
                ."- Akurasi Slot: {$slotAcc}%\n"
                ."- Penyelesaian Alur: {$statusAcc}%\n"
                ."- Pelanggaran Angka: {$numberViolations}\n"
                ."- Rata-rata Latency: {$avgLatency} ms\n"
                ."- Estimasi Biaya: {$estCost}\n";
            file_put_contents($fullReport, $md);
            $this->info("Laporan disimpan ke {$fullReport}");
        }

        return ($numberViolations === 0 && $intentHits === $total && $slotHits === $total && $statusHits === $total)
            ? self::SUCCESS
            : self::FAILURE;
    }

    private function seedFreshEvalState(): void
    {
        if (User::where('email', 'manager@sirkula.test')->doesntExist()) {
            (new DemoSimulationSeeder)->run();
        }

        // Ensure demo batches have initial simulation quantities inside the rolled-back transaction
        \App\Models\StockBatch::where('id', 1)->update(['available_kg' => 150.000]);
        \App\Models\StockBatch::where('id', 2)->update(['available_kg' => 80.000]);
    }
}
