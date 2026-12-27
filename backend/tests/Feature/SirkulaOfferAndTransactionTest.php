<?php

namespace Tests\Feature;

use App\Models\Buyer;
use App\Models\BuyerOffer;
use App\Models\Material;
use App\Models\StockBatch;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\DemoSimulationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SirkulaOfferAndTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_offer_lifecycle_with_idempotency_and_no_premature_stock_deduction(): void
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

        // 1. Create draft -> stock must remain 150
        $draftRes = $this->postJson('/api/v1/sales-offers', [
            'stock_id' => $petBatch->id,
            'buyer_offer_id' => $offerC->id,
            'quantity_kg' => 150,
        ])->assertCreated();

        $salesOfferId = $draftRes->json('data.id');
        $this->assertEquals(150, $petBatch->fresh()->available_kg);

        // 2. Request approval & approve -> stock still 150, cannot confirm yet!
        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/request-approval", [
            'offer_version' => 1,
        ])->assertOk();

        $approveRes = $this->postJson("/api/v1/sales-offers/{$salesOfferId}/approve", [
            'offer_version' => 1,
        ])->assertOk();

        $approvalId = $approveRes->json('data.approval.id');
        $this->assertEquals(150, $petBatch->fresh()->available_kg);

        // Approval is not buyer acceptance
        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/confirm", [
            'approval_id' => $approvalId,
            'idempotency_key' => 'tx-early',
        ])->assertStatus(409);

        // 3. Mark sent manual
        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/mark-sent")
            ->assertOk()
            ->assertJsonPath('data.status', 'sent_manual');

        // 4. Confirm with idempotency key -> deducts 150 kg -> available 0 kg
        $confirm1 = $this->postJson("/api/v1/sales-offers/{$salesOfferId}/confirm", [
            'actual_quantity_kg' => 150,
            'approval_id' => $approvalId,
            'idempotency_key' => 'tx-confirm-001',
        ]);
        $confirm1->assertCreated()
            ->assertJsonPath('data.net', 520000);

        $this->assertEquals(0, $petBatch->fresh()->available_kg);

        // Replay with same idempotency key -> returns existing transaction without deducting again
        $confirmReplay = $this->postJson("/api/v1/sales-offers/{$salesOfferId}/confirm", [
            'actual_quantity_kg' => 150,
            'approval_id' => $approvalId,
            'idempotency_key' => 'tx-confirm-001',
        ]);
        $confirmReplay->assertOk()
            ->assertJsonPath('meta.idempotent_replay', true);

        // Second confirm with different key -> 409 conflict
        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/confirm", [
            'actual_quantity_kg' => 150,
            'approval_id' => $approvalId,
            'idempotency_key' => 'tx-confirm-002',
        ])->assertStatus(409);

        $this->assertEquals(1, Transaction::where('offer_id', $salesOfferId)->count());
    }

    public function test_editing_offer_after_approval_increments_version_and_invalidates_old_approval(): void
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

        $salesOfferId = $this->postJson('/api/v1/sales-offers', [
            'stock_id' => $petBatch->id,
            'buyer_offer_id' => $offerC->id,
            'quantity_kg' => 150,
        ])->json('data.id');

        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/request-approval", ['offer_version' => 1])->assertOk();
        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/approve", ['offer_version' => 1])->assertOk();

        // Edit quantity after approval -> resets to draft, version becomes 2
        $editRes = $this->patchJson("/api/v1/sales-offers/{$salesOfferId}", [
            'quantity_kg' => 120,
        ]);
        $editRes->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.status', 'draft');

        // Request approval for v2, trying to approve v1 fails with 409
        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/request-approval", ['offer_version' => 2])->assertOk();
        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/approve", ['offer_version' => 1])->assertStatus(409);

        // Approving v2 succeeds
        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/approve", ['offer_version' => 2])->assertOk();
    }

    public function test_stock_change_between_approval_and_confirm_blocks_confirm_on_revalidation(): void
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

        $salesOfferId = $this->postJson('/api/v1/sales-offers', [
            'stock_id' => $petBatch->id,
            'buyer_offer_id' => $offerC->id,
            'quantity_kg' => 150,
        ])->json('data.id');

        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/request-approval", ['offer_version' => 1])->assertOk();
        $approvalId = $this->postJson("/api/v1/sales-offers/{$salesOfferId}/approve", ['offer_version' => 1])->json('data.approval.id');
        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/mark-sent")->assertOk();

        // Meanwhile stock is adjusted down by -50 kg (100 kg left)
        $this->postJson("/api/v1/stocks/{$petBatch->id}/adjustments", [
            'delta_kg' => -50,
            'reason' => 'Susut sortir ulang',
        ])->assertOk();

        // Confirm for 150 kg fails re-validation with 409 and leaves stock at 100 kg
        $this->postJson("/api/v1/sales-offers/{$salesOfferId}/confirm", [
            'actual_quantity_kg' => 150,
            'approval_id' => $approvalId,
            'idempotency_key' => 'tx-insufficient',
        ])->assertStatus(409);

        $this->assertEquals(100, $petBatch->fresh()->available_kg);
    }
}
