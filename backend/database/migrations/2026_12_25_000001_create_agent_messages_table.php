<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('agent_runs')->cascadeOnDelete();
            $table->string('role', 30); // user | assistant | system
            $table->text('content');
            $table->json('meta_json')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('run_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_messages');
    }
};
