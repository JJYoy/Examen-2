<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Clase asociación entre Reserva y Salida.
 *
 * No es una simple tabla pivote: además de unir ambas entidades guarda
 * la cantidad de personas y la copia histórica del precio unitario.
 */
class ItemReserva extends Model
{
    use HasFactory;

    protected $table = 'items_reserva';

    protected $fillable = [
        'reserva_id',
        'salida_id',
        'cantidad_personas',
        'precio_unitario',
    ];

    protected function casts(): array
    {
        return [
            'cantidad_personas' => 'integer',
            'precio_unitario' => 'decimal:2',
        ];
    }

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class);
    }

    public function salida(): BelongsTo
    {
        return $this->belongsTo(Salida::class);
    }

    /**
     * Subtotal de la línea: precio congelado por cantidad de personas.
     */
    public function subtotal(): float
    {
        return round((float) $this->precio_unitario * $this->cantidad_personas, 2);
    }
}
