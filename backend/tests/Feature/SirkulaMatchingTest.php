<?php

namespace Tests\Feature;

use App\Models\Buyer;
use App\Models\BuyerOffer;
use App\Models\Material;
use App\Models\StockBatch;
use App\Models\User;
use Database\Seeders\DemoSimulationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SirkulaMatchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_simulation_matching_ranks_pengepul_c_best_with_520000_net_and_excludes_d(): void
    {
        $this->seed(DemoSimulationSeeder::class);
        $manager = User::where('email', 'manager@sirkula.test')->firstOrFail();
        $petMaterial = Material::where('name', 'PET')->firstOrFail();
        $petBatch = StockBatch::where('bank_id', $manager->bank_id)
            ->where('material_id', $petMaterial->id)
            ->firstOrFail();

        $this->actingAs($manager, 'sanctum');

        $res = $this->postJson('/api/v1/matches', [
            'stock_id' => $petBatch->id,
            'quantity_kg' => 150,
            'objective' => 'highest_net',
        ]);

        $res->assertOk()
            ->assertJsonPath('data.currency', 'IDR')
            ->assertJsonPath('data.simulation', true);

        $options = $res->json('data.options');
        $eligible = array_values(array_filter($options, fn ($o) => $o['eligible']));
        $ineligible = array_values(array_filter($options, fn ($o) => ! $o['eligible']));

        $this->assertCount(3, $eligible);
        $this->assertSame('Pengepul C (Simulasi)', $eligible[0]['buyer_name']);
        $this->assertEquals(570000, $eligible[0]['gross']);
        $this->assertEquals(50000, $eligible[0]['transport_cost']);
        $this->assertEquals(520000, $eligible[0]['net']);
        $this->assertTrue($eligible[0]['data_complete']);

        $this->assertSame('Pengepul A (Simulasi)', $eligible[1]['buyer_name']);
        $this->assertEquals(500000, $eligible[1]['net']);

        $this->assertSame('Pengepul B (Simulasi)', $eligible[2]['buyer_name']);
        $this->assertEquals(395000, $eligible[2]['net']);

        $this->assertCount(1, $ineligible);
        $this->assertSame('Pengepul D (Simulasi)', $ineligible[0]['buyer_name']);
        $this->assertNotEmpty($ineligible[0]['ineligible_reasons']);
    }

    public function test_mismatch_quality_inactive_buyer_area_filter_and_incomplete_cost_handling(): void
    {
        $this->seed(DemoSimulationSeeder::class);
        $manager = User::where('email', 'manager@sirkula.test')->firstOrFail();
        $petMaterial = Material::where('name', 'PET')->firstOrFail();
        $petBatch = StockBatch::where('bank_id', $manager->bank_id)
            ->where('material_id', $petMaterial->id)
            ->firstOrFail();

        // Quality mismatch buyer
        $bQuality = Buyer::create([
            'bank_id' => $manager->bank_id,
            'name' => 'Pengepul Kualitas Kotor',
            'area' => 'Denpasar Selatan',
            'contact' => '0812-1',
            'active' => true,
        ]);
        BuyerOffer::create([
            'buyer_id' => $bQuality->id,
            'material_id' => $petMaterial->id,
            'quality' => 'kotor',
            'price_per_kg' => 5000,
            'min_kg' => 10,
            'transport_cost' => 10000,
            'active' => true,
        ]);

        // Inactive buyer
        $bInactive = Buyer::create([
            'bank_id' => $manager->bank_id,
            'name' => 'Pengepul Nonaktif',
            'area' => 'Denpasar Selatan',
            'contact' => '0812-2',
            'active' => false,
        ]);
        BuyerOffer::create([
            'buyer_id' => $bInactive->id,
            'material_id' => $petMaterial->id,
            'quality' => 'bersih',
            'price_per_kg' => 6000,
            'min_kg' => 10,
            'transport_cost' => 10000,
            'active' => true,
        ]);

        // Null transport_cost -> incomplete, NOT zero!
        $bIncomplete = Buyer::create([
            'bank_id' => $manager->bank_id,
            'name' => 'Pengepul Biaya Kosong',
            'area' => 'Denpasar Selatan',
            'contact' => '0812-3',
            'active' => true,
        ]);
        BuyerOffer::create([
            'buyer_id' => $bIncomplete->id,
            'material_id' => $petMaterial->id,
            'quality' => 'bersih',
            'price_per_kg' => 4800,
            'min_kg' => 10,
            'transport_cost' => null,
            'active' => true,
        ]);

        $this->actingAs($manager, 'sanctum');

        $res = $this->postJson('/api/v1/matches', [
            'stock_id' => $petBatch->id,
            'quantity_kg' => 150,
            'area' => 'Denpasar Selatan',
        ]);

        $res->assertOk();
        $options = collect($res->json('data.options'));

        $incomplete = $options->firstWhere('buyer_name', 'Pengepul Biaya Kosong');
        $this->assertTrue($incomplete['eligible']);
        $this->assertFalse($incomplete['data_complete']);
        $this->assertSame('incomplete', $incomplete['net_status']);
        $this->assertNull($incomplete['net']);
        $this->assertNull($incomplete['transport_cost']);

        $qualityMismatch = $options->firstWhere('buyer_name', 'Pengepul Kualitas Kotor');
        $this->assertFalse($qualityMismatch['eligible']);

        $inactive = $options->firstWhere('buyer_name', 'Pengepul Nonaktif');
        $this->assertFalse($inactive['eligible']);

        // Quantity exceeding available stock is rejected
        $this->postJson('/api/v1/matches', [
            'stock_id' => $petBatch->id,
            'quantity_kg' => 999,
        ])->assertUnprocessable();

        // Area filter mismatch
        $areaRes = $this->postJson('/api/v1/matches', [
            'stock_id' => $petBatch->id,
            'quantity_kg' => 150,
            'area' => 'Gianyar',
        ]);
        $areaRes->assertOk();
        $this->assertCount(0, array_filter($areaRes->json('data.options'), fn ($o) => $o['eligible']));
    }
}
