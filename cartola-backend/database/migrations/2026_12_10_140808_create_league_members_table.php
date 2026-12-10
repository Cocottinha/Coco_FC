<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('league_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_id')->constrained('leagues')->cascadeOnDelete();
            $table->foreignId('fantasy_team_id')->constrained('fantasy_teams')->cascadeOnDelete();
            $table->unsignedInteger('joined_round_number')->default(1); // Guarda a partir de qual rodada o time pontua nessa liga
            $table->timestamp('joined_at')->useCurrent();
            $table->timestamps();

            $table->unique(['league_id', 'fantasy_team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('league_members');
    }
};