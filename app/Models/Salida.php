<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Salida extends Model
{
    use HasFactory;

    protected $table = 'salidas';

    protected $fillable = [
        'tour_id',
        'guia_id',
        'fecha',
        'cupos_disponibles',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'cupos_disponibles' => 'integer',
        ];
    }

    /**
     * Cada salida pertenece a un tour (lado "muchos" de la composición).
     */
    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    /**
     * Una salida puede tener cero o un guía.
     */
    public function guia(): BelongsTo
    {
        return $this->belongsTo(Guia::class);
    }

    /**
     * Líneas de reserva asociadas a esta salida (clase asociación).
     */
    public function itemsReserva(): HasMany
    {
        return $this->hasMany(ItemReserva::class);
    }

    /**
     * Relación muchos a muchos con Reserva, materializada en items_reserva.
     */
    public function reservas(): BelongsToMany
    {
        return $this->belongsToMany(Reserva::class, 'items_reserva')
            ->withPivot(['cantidad_personas', 'precio_unitario'])
            ->withTimestamps();
    }
}
