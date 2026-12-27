<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained('banks')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials')->restrictOnDelete();
            $table->string('quality', 100);
            $table->decimal('available_kg', 12, 3);
            $table->decimal('reserved_kg', 12, 3)->default(0);
            $table->string('location');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['bank_id', 'material_id']);
        });

        Schema::create('buyers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained('banks')->cascadeOnDelete();
            $table->string('name');
            $table->string('area');
            $table->string('contact');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['bank_id', 'active']);
        });

        Schema::create('buyer_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('buyers')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials')->restrictOnDelete();
            $table->string('quality', 100);
            $table->decimal('price_per_kg', 16, 2);
            $table->decimal('min_kg', 12, 3)->default(0);
            $table->decimal('max_kg', 12, 3)->nullable();
            $table->decimal('transport_cost', 16, 2)->nullable();
            $table->string('source', 50)->default('manual');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['buyer_id', 'material_id', 'active']);
        });

        Schema::create('sales_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained('banks')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('buyers')->restrictOnDelete();
            $table->foreignId('batch_id')->constrained('stock_batches')->restrictOnDelete();
            $table->foreignId('buyer_offer_id')->constrained('buyer_offers')->restrictOnDelete();
            $table->decimal('quantity_kg', 12, 3);
            $table->decimal('price_per_kg', 16, 2);
            $table->decimal('transport_cost', 16, 2)->nullable();
            $table->decimal('other_costs', 16, 2)->default(0);
            $table->decimal('gross_amount', 16, 2);
            $table->decimal('net_amount', 16, 2)->nullable();
            $table->text('draft_message');
            $table->string('status', 40)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->json('snapshot_json')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['bank_id', 'status']);
            $table->index(['bank_id', 'buyer_id']);
        });

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained('sales_offers')->cascadeOnDelete();
            $table->unsignedInteger('offer_version');
            $table->string('action', 50)->default('approve_offer');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 40)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['offer_id', 'offer_version']);
            $table->index('status');
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained('banks')->cascadeOnDelete();
            $table->foreignId('offer_id')->unique()->constrained('sales_offers')->restrictOnDelete();
            $table->string('idempotency_key', 120)->nullable();
            $table->decimal('quantity_kg', 12, 3);
            $table->decimal('gross', 16, 2);
            $table->decimal('costs', 16, 2);
            $table->decimal('net', 16, 2);
            $table->string('status', 40)->default('completed');
            $table->timestamp('confirmed_at');
            $table->timestamps();

            $table->unique(['bank_id', 'idempotency_key']);
            $table->index(['bank_id', 'status']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('stock_batches')->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->string('type', 40);
            $table->decimal('quantity_kg', 12, 3);
            $table->string('reason')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['batch_id', 'type']);
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained('banks')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entity_type', 60);
            $table->unsignedBigInteger('entity_id');
            $table->string('event', 80);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['bank_id', 'entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('sales_offers');
        Schema::dropIfExists('buyer_offers');
        Schema::dropIfExists('buyers');
        Schema::dropIfExists('stock_batches');
    }
};
