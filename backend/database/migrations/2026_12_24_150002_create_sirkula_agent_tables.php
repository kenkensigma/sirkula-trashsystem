<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained('banks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('stock_id')->nullable()->constrained('stock_batches')->nullOnDelete();
            $table->text('instruction');
            $table->string('status', 40)->default('queued');
            $table->text('pending_question')->nullable();
            $table->foreignId('pending_offer_id')->nullable()->constrained('sales_offers')->nullOnDelete();
            $table->json('result_json')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('steps_count')->default(0);
            $table->unsignedInteger('max_steps')->default(10);
            $table->timestamps();

            $table->index(['bank_id', 'status']);
        });

        Schema::create('agent_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('agent_runs')->cascadeOnDelete();
            $table->unsignedInteger('step_number');
            $table->string('tool_name', 80);
            $table->json('input_json')->nullable();
            $table->json('output_summary')->nullable();
            $table->string('status', 40);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('run_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_steps');
        Schema::dropIfExists('agent_runs');
    }
};
