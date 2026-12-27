<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Buyer;
use App\Models\Material;
use App\Models\StockBatch;
use App\Models\User;
use Database\Seeders\DemoSimulationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SirkulaAuthAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_login_read_profile_dashboard_and_logout(): void
    {
        $this->seed(DemoSimulationSeeder::class);

        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@sirkula.test',
            'password' => 'password',
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('data.user.email', 'manager@sirkula.test')
            ->assertJsonPath('data.user.bank.name', 'Bank Sampah Sirkula Demo');

        $token = $loginRes->json('data.token');

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.bank.area', 'Denpasar Selatan');

        $this->withToken($token)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.total_available_kg', 230)
            ->assertJsonPath('data.summary.active_buyers_count', 4)
            ->assertJsonPath('data.simulation', true);

        $this->withToken($token)->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('data.logged_out', true);
    }

    public function test_bank_a_user_cannot_read_or_modify_bank_b_data(): void
    {
        $this->seed(DemoSimulationSeeder::class);
        $managerA = User::where('email', 'manager@sirkula.test')->firstOrFail();

        $bankB = Bank::create(['name' => 'Bank Sampah Lain', 'area' => 'Gianyar']);
        $managerB = User::create([
            'bank_id' => $bankB->id,
            'name' => 'Pengelola B',
            'email' => 'bankb@sirkula.test',
            'password' => Hash::make('password'),
            'role' => 'manager',
        ]);

        $material = Material::firstOrFail();
        $batchB = StockBatch::create([
            'bank_id' => $bankB->id,
            'material_id' => $material->id,
            'quality' => 'bersih',
            'available_kg' => 100,
            'location' => 'Gudang B',
        ]);
        $buyerB = Buyer::create([
            'bank_id' => $bankB->id,
            'name' => 'Pengepul Bank B',
            'area' => 'Gianyar',
            'contact' => '08111',
            'active' => true,
        ]);

        $this->actingAs($managerA, 'sanctum');

        $this->getJson("/api/v1/stocks/{$batchB->id}")->assertForbidden();
        $this->patchJson("/api/v1/stocks/{$batchB->id}", ['location' => 'Hack'])->assertForbidden();
        $this->postJson("/api/v1/stocks/{$batchB->id}/adjustments", [
            'delta_kg' => -10,
            'reason' => 'Unauthorized',
        ])->assertForbidden();
        $this->getJson("/api/v1/buyers/{$buyerB->id}")->assertForbidden();
        $this->postJson('/api/v1/matches', ['stock_id' => $batchB->id])->assertForbidden();

        // Manager B can read their own batch
        $this->actingAs($managerB, 'sanctum');
        $this->getJson("/api/v1/stocks/{$batchB->id}")->assertOk();
    }

    public function test_negative_or_zero_stock_creation_and_over_deduction_adjustment_are_rejected(): void
    {
        $this->seed(DemoSimulationSeeder::class);
        $manager = User::where('email', 'manager@sirkula.test')->firstOrFail();
        $material = Material::firstOrFail();
        $batch = StockBatch::where('bank_id', $manager->bank_id)->firstOrFail();

        $this->actingAs($manager, 'sanctum');

        $this->postJson('/api/v1/stocks', [
            'material_id' => $material->id,
            'quality' => 'bersih',
            'available_kg' => 0,
            'location' => 'Gudang A',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/stocks', [
            'material_id' => $material->id,
            'quality' => 'bersih',
            'available_kg' => -5,
            'location' => 'Gudang A',
        ])->assertUnprocessable();

        $this->postJson("/api/v1/stocks/{$batch->id}/adjustments", [
            'delta_kg' => -999,
            'reason' => 'Over deduction test',
        ])->assertStatus(409);
    }
}
