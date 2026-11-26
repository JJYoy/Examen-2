<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salidas', function (Blueprint $table) {
            $table->id();

            // Composición Tour-Salida: si se elimina el tour, sus salidas también.
            $table->foreignId('tour_id')->constrained('tours')->cascadeOnDelete();

            // Una salida puede no tener guía asignado.
            $table->foreignId('guia_id')->nullable()->constrained('guias')->nullOnDelete();

            $table->date('fecha');
            $table->unsignedInteger('cupos_disponibles')->default(0);
            $table->timestamps();

            $table->index(['tour_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salidas');
    }
};
