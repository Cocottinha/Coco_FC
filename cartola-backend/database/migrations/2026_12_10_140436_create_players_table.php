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
        Schema::create('players', function (Blueprint $table) {
    $table->id();
    $table->foreignId('club_id')->constrained()->cascadeOnDelete();
    $table->unsignedBigInteger('external_id')->nullable()->unique();
    $table->string('name');
    $table->string('position'); // GOL, LAT, ZAG, MEI, ATA, TEC
    $table->decimal('price', 8, 2)->default(5.00);
    $table->decimal('average_points', 6, 2)->default(0.00);
    $table->string('status')->default('nulo'); // provavel, duvida, suspenso, contundido, nulo
    $table->boolean('is_available_market')->default(false); // Controle do Admin para exibir no mercado
    $table->timestamps();

    $table->index(['position', 'is_available_market']);
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('players');
    }
};
