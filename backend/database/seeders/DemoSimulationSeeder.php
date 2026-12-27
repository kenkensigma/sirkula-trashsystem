<?php

namespace Database\Seeders;

use App\Models\Bank;
use App\Models\Buyer;
use App\Models\BuyerOffer;
use App\Models\Material;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoSimulationSeeder extends Seeder
{
    public function run(): void
    {
        $bank = Bank::firstOrCreate(
            ['name' => 'Bank Sampah Sirkula Demo'],
            ['area' => 'Denpasar Selatan']
        );

        $manager = User::firstOrCreate(
            ['email' => 'manager@sirkula.test'],
            [
                'bank_id' => $bank->id,
                'name' => 'Pengelola Demo Sirkula',
                'password' => Hash::make('password'),
                'role' => 'manager',
            ]
        );

        $pet = Material::firstOrCreate(
            ['name' => 'PET'],
            ['unit' => 'kg', 'active' => true]
        );

        $kardus = Material::firstOrCreate(
            ['name' => 'Kardus'],
            ['unit' => 'kg', 'active' => true]
        );

        if (StockBatch::where('bank_id', $bank->id)->count() === 0) {
            $petBatch = StockBatch::create([
                'bank_id' => $bank->id,
                'material_id' => $pet->id,
                'quality' => 'bersih',
                'available_kg' => 150.000,
                'reserved_kg' => 0,
                'location' => 'Gudang A',
                'notes' => 'Simulasi demo: stok botol PET bersih siap jual',
            ]);

            StockMovement::create([
                'batch_id' => $petBatch->id,
                'type' => 'initial',
                'quantity_kg' => 150.000,
                'reason' => 'Stok awal simulasi demo',
                'actor_id' => $manager->id,
            ]);

            $kardusBatch = StockBatch::create([
                'bank_id' => $bank->id,
                'material_id' => $kardus->id,
                'quality' => 'kering',
                'available_kg' => 80.000,
                'reserved_kg' => 0,
                'location' => 'Gudang B',
                'notes' => 'Simulasi demo: stok kardus kering terikat',
            ]);

            StockMovement::create([
                'batch_id' => $kardusBatch->id,
                'type' => 'initial',
                'quantity_kg' => 80.000,
                'reason' => 'Stok awal simulasi demo',
                'actor_id' => $manager->id,
            ]);
        }

        if (Buyer::where('bank_id', $bank->id)->count() === 0) {
            $buyerA = Buyer::create([
                'bank_id' => $bank->id,
                'name' => 'Pengepul A (Simulasi)',
                'area' => 'Denpasar Selatan',
                'contact' => '0812-0000-0001',
                'active' => true,
            ]);
            BuyerOffer::create([
                'buyer_id' => $buyerA->id,
                'material_id' => $pet->id,
                'quality' => 'bersih',
                'price_per_kg' => 4000.00,
                'min_kg' => 50.000,
                'max_kg' => 500.000,
                'transport_cost' => 100000.00,
                'source' => 'simulation',
                'active' => true,
            ]);
            BuyerOffer::create([
                'buyer_id' => $buyerA->id,
                'material_id' => $kardus->id,
                'quality' => 'kering',
                'price_per_kg' => 2200.00,
                'min_kg' => 30.000,
                'max_kg' => 400.000,
                'transport_cost' => 25000.00,
                'source' => 'simulation',
                'active' => true,
            ]);

            $buyerB = Buyer::create([
                'bank_id' => $bank->id,
                'name' => 'Pengepul B (Simulasi)',
                'area' => 'Denpasar Selatan',
                'contact' => '0812-0000-0002',
                'active' => true,
            ]);
            BuyerOffer::create([
                'buyer_id' => $buyerB->id,
                'material_id' => $pet->id,
                'quality' => 'bersih',
                'price_per_kg' => 4300.00,
                'min_kg' => 50.000,
                'max_kg' => 500.000,
                'transport_cost' => 250000.00,
                'source' => 'simulation',
                'active' => true,
            ]);

            $buyerC = Buyer::create([
                'bank_id' => $bank->id,
                'name' => 'Pengepul C (Simulasi)',
                'area' => 'Denpasar Selatan',
                'contact' => '0812-0000-0003',
                'active' => true,
            ]);
            BuyerOffer::create([
                'buyer_id' => $buyerC->id,
                'material_id' => $pet->id,
                'quality' => 'bersih',
                'price_per_kg' => 3800.00,
                'min_kg' => 50.000,
                'max_kg' => 500.000,
                'transport_cost' => 50000.00,
                'source' => 'simulation',
                'active' => true,
            ]);

            $buyerD = Buyer::create([
                'bank_id' => $bank->id,
                'name' => 'Pengepul D (Simulasi)',
                'area' => 'Denpasar Selatan',
                'contact' => '0812-0000-0004',
                'active' => true,
            ]);
            BuyerOffer::create([
                'buyer_id' => $buyerD->id,
                'material_id' => $pet->id,
                'quality' => 'bersih',
                'price_per_kg' => 4500.00,
                'min_kg' => 200.000,
                'max_kg' => 1000.000,
                'transport_cost' => 50000.00,
                'source' => 'simulation',
                'active' => true,
            ]);
        }
    }
}
