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
        Schema::create('matches', function (Blueprint $table) {
    $table->id();
    $table->foreignId('round_id')->constrained()->cascadeOnDelete();
    $table->foreignId('home_club_id')->constrained('clubs');
    $table->foreignId('away_club_id')->constrained('clubs');
    $table->unsignedBigInteger('external_id')->nullable()->unique();
    $table->dateTime('kickoff_at');
    $table->unsignedTinyInteger('home_score')->nullable();
    $table->unsignedTinyInteger('away_score')->nullable();
    $table->string('status')->default('scheduled'); // scheduled, live, finished
    $table->timestamps();
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('matches');
    }
};
