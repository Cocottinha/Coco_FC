<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('player_round_stats', function (Blueprint $table) {
    $table->id();
    $table->foreignId('player_id')->constrained()->cascadeOnDelete();
    $table->foreignId('round_id')->constrained()->cascadeOnDelete();
    $table->foreignId('match_id')->nullable()->constrained()->nullOnDelete();
    $table->json('scouts')->nullable(); // Ex: {"G": 1, "A": 1, "DS": 2}
    $table->decimal('points', 6, 2)->default(0.00);
    $table->boolean('played')->default(false);
    $table->timestamps();

    $table->unique(['player_id', 'round_id']);
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('player_round_stats');
    }
};
