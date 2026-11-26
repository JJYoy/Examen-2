<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reserva extends Model
{
    use HasFactory;

    protected $table = 'reservas';

    protected $fillable = [
        'cliente_id',
        'fecha',
        'total',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'datetime',
            'total' => 'decimal:2',
        ];
    }

    /**
     * Cada reserva pertenece a un cliente.
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * Líneas (ítems) que componen la reserva.
     */
    public function itemsReserva(): HasMany
    {
        return $this->hasMany(ItemReserva::class);
    }

    /**
     * Relación muchos a muchos con Salida, materializada en items_reserva.
     */
    public function salidas(): BelongsToMany
    {
        return $this->belongsToMany(Salida::class, 'items_reserva')
            ->withPivot(['cantidad_personas', 'precio_unitario'])
            ->withTimestamps();
    }
}
