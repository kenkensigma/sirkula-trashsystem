<?php

namespace Tests\Feature;

use App\Models\Buyer;
use App\Models\BuyerOffer;
use App\Models\Material;
use App\Models\StockBatch;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Agent\AgentToolDispatcher;
use Database\Seeders\DemoSimulationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SirkulaAgentTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_handles_clear_instruction_ranks_c_best_pauses_for_approval_and_completes_on_approve(): void
    {
        $this->seed(DemoSimulationSeeder::class);
        $manager = User::where('email', 'manager@sirkula.test')->firstOrFail();
        $petMaterial = Material::where('name', 'PET')->firstOrFail();
        $petBatch = StockBatch::where('bank_id', $manager->bank_id)
            ->where('material_id', $petMaterial->id)
            ->firstOrFail();

        $this->actingAs($manager, 'sanctum');

        $startRes = $this->postJson('/api/v1/agent/runs', [
            'instruction' => 'Carikan pembeli untuk 150 kg PET dengan nilai bersih terbaik',
            'stock_id' => $petBatch->id,
        ]);

        $startRes->assertStatus(202)
            ->assertJsonPath('data.status', 'needs_input');

        $runId = $startRes->json('data.run_id');
        $ranked = $startRes->json('data.result_json.ranked_options');
        $this->assertSame('Pengepul C (Simulasi)', $ranked[0]['buyer_name']);
        $this->assertEquals(520000, $ranked[0]['net']);

        // Confirm ineligible D was logged
        $ineligible = $startRes->json('data.result_json.ineligible_candidates');
        $this->assertSame('Pengepul D (Simulasi)', $ineligible[0]['buyer_name']);

        // Verify real tool calls were logged
        $steps = collect($startRes->json('data.steps'))->pluck('tool_name')->all();
        $this->assertContains('get_inventory', $steps);
        $this->assertContains('search_buyers', $steps);
        $this->assertContains('get_buyer_requirements', $steps);
        $this->assertContains('calculate_net_value', $steps);

        // Select Pengepul C -> creates draft + requests approval -> awaiting_approval
        $selectRes = $this->postJson("/api/v1/agent/runs/{$runId}/input", [
            'selected_buyer_offer_id' => $ranked[0]['buyer_offer_id'],
        ]);

        $selectRes->assertOk()
            ->assertJsonPath('data.status', 'awaiting_approval');

        $offerId = $selectRes->json('data.pending_offer_id');
        $this->assertEquals(150, $petBatch->fresh()->available_kg);

        // Approve the offer -> Agent records approved offer and completes run with copy-ready message
        $this->postJson("/api/v1/sales-offers/{$offerId}/approve", [
            'offer_version' => 1,
        ])->assertOk();

        $runAfterApprove = $this->getJson("/api/v1/agent/runs/{$runId}");
        $runAfterApprove->assertOk()
            ->assertJsonPath('data.status', 'completed');
        $this->assertNotEmpty($runAfterApprove->json('data.result_json.approved_offer.draft_message'));
    }

    public function test_agent_asks_clarification_on_ambiguous_instruction_and_resumes(): void
    {
        $this->seed(DemoSimulationSeeder::class);
        $manager = User::where('email', 'manager@sirkula.test')->firstOrFail();
        $petMaterial = Material::where('name', 'PET')->firstOrFail();
        $petBatch = StockBatch::where('bank_id', $manager->bank_id)
            ->where('material_id', $petMaterial->id)
            ->firstOrFail();

        $this->actingAs($manager, 'sanctum');

        $ambiguous = $this->postJson('/api/v1/agent/runs', [
            'instruction' => 'Carikan pembeli untuk sebagian stok PET',
            'stock_id' => $petBatch->id,
        ]);

        $ambiguous->assertStatus(202)
            ->assertJsonPath('data.status', 'needs_input');

        $runId = $ambiguous->json('data.run_id');

        $resumed = $this->postJson("/api/v1/agent/runs/{$runId}/input", [
            'quantity_kg' => 100,
        ]);

        $resumed->assertOk()
            ->assertJsonPath('data.result_json.requested_quantity_kg', 100);
        $this->assertNotEmpty($resumed->json('data.result_json.ranked_options'));
    }

    public function test_agent_when_no_candidates_eligible_never_invents_buyer(): void
    {
        $this->seed(DemoSimulationSeeder::class);
        $manager = User::where('email', 'manager@sirkula.test')->firstOrFail();
        $kardusMaterial = Material::where('name', 'Kardus')->firstOrFail();
        $kardusBatch = StockBatch::where('bank_id', $manager->bank_id)
            ->where('material_id', $kardusMaterial->id)
            ->firstOrFail();

        // Deactivate all Kardus offers
        BuyerOffer::where('material_id', $kardusMaterial->id)->update(['active' => false]);

        $this->actingAs($manager, 'sanctum');

        $res = $this->postJson('/api/v1/agent/runs', [
            'instruction' => 'Jual 80 kg Kardus ke pembeli terbaik',
            'stock_id' => $kardusBatch->id,
        ]);

        $res->assertStatus(202)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonCount(0, 'data.result_json.ranked_options');
    }

    public function test_agent_reject_flow_leaves_no_transaction_or_sent_offer(): void
    {
        $this->seed(DemoSimulationSeeder::class);
        $manager = User::where('email', 'manager@sirkula.test')->firstOrFail();
        $petMaterial = Material::where('name', 'PET')->firstOrFail();
        $petBatch = StockBatch::where('bank_id', $manager->bank_id)
            ->where('material_id', $petMaterial->id)
            ->firstOrFail();
        $buyerC = Buyer::where('name', 'Pengepul C (Simulasi)')->firstOrFail();
        $offerC = BuyerOffer::where('buyer_id', $buyerC->id)->firstOrFail();

        $this->actingAs($manager, 'sanctum');

        $run = $this->postJson('/api/v1/agent/runs', [
            'instruction' => 'Carikan pembeli untuk 150 kg PET',
            'stock_id' => $petBatch->id,
            'selected_buyer_offer_id' => $offerC->id,
        ])->assertStatus(202);

        $offerId = $run->json('data.pending_offer_id');
        $runId = $run->json('data.run_id');

        $this->postJson("/api/v1/sales-offers/{$offerId}/reject", [
            'offer_version' => 1,
            'notes' => 'Tunggu harga naik',
        ])->assertOk();

        $this->assertEquals(0, Transaction::count());
        $this->assertEquals(150, $petBatch->fresh()->available_kg);
        $this->getJson("/api/v1/agent/runs/{$runId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'needs_input');
    }

    public function test_agent_tool_failure_marks_run_failed_and_never_claims_success(): void
    {
        $this->seed(DemoSimulationSeeder::class);
        $manager = User::where('email', 'manager@sirkula.test')->firstOrFail();
        $petBatch = StockBatch::where('bank_id', $manager->bank_id)->firstOrFail();

        $mockDispatcher = $this->createMock(AgentToolDispatcher::class);
        $mockDispatcher->method('dispatch')
            ->willThrowException(new RuntimeException('Simulasi kegagalan koneksi layanan inventaris.'));
        $this->app->instance(AgentToolDispatcher::class, $mockDispatcher);

        $this->actingAs($manager, 'sanctum');

        $res = $this->postJson('/api/v1/agent/runs', [
            'instruction' => 'Carikan pembeli untuk 150 kg PET',
            'stock_id' => $petBatch->id,
        ]);

        $res->assertStatus(202)
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error_message', 'Simulasi kegagalan koneksi layanan inventaris.')
            ->assertJsonPath('data.steps.0.status', 'failed');
    }
}
