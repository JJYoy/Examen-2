<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items_reserva', function (Blueprint $table) {
            $table->id();

            $table->foreignId('reserva_id')->constrained('reservas')->cascadeOnDelete();
            $table->foreignId('salida_id')->constrained('salidas')->restrictOnDelete();

            $table->unsignedInteger('cantidad_personas');

            // Copia histórica del precio del tour al momento de reservar.
            $table->decimal('precio_unitario', 12, 2);

            $table->timestamps();

            // Una reserva no puede repetir la misma salida en dos líneas.
            $table->unique(['reserva_id', 'salida_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items_reserva');
    }
};
