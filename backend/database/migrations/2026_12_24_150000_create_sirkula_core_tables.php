<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('area');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('bank_id')->nullable()->after('id')->constrained('banks')->cascadeOnDelete();
            $table->string('role', 50)->default('manager')->after('password');
            $table->index('bank_id');
        });

        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('unit', 20)->default('kg');
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materials');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bank_id');
            $table->dropColumn('role');
        });

        Schema::dropIfExists('banks');
    }
};
