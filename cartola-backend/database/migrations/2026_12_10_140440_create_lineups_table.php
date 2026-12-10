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
        Schema::create('lineups', function (Blueprint $table) {
    $table->id();
    $table->foreignId('fantasy_team_id')->constrained()->cascadeOnDelete();
    $table->foreignId('round_id')->constrained()->cascadeOnDelete();
    $table->string('formation', 10)->default('4-3-3');
    $table->foreignId('captain_player_id')->nullable()->constrained('players')->nullOnDelete();
    $table->decimal('total_cost', 8, 2)->default(0.00);
    $table->decimal('total_points', 8, 2)->default(0.00);
    $table->timestamps();

    $table->unique(['fantasy_team_id', 'round_id']);
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lineups');
    }
};
