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
        Schema::create('rounds', function (Blueprint $table) {
    $table->id();
    $table->unsignedInteger('number')->unique();
    $table->string('name'); // Ex: "Rodada 1"
    $table->dateTime('market_opens_at')->nullable();
    $table->dateTime('market_closes_at'); // Data limite para escalar
    $table->string('status')->default('aberta');
    $table->timestamps();
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rounds');
    }
};
