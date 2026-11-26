<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guia extends Model
{
    use HasFactory;

    protected $table = 'guias';

    protected $fillable = [
        'nombre',
        'telefono',
    ];

    /**
     * Un guía puede estar asignado a muchas salidas.
     */
    public function salidas(): HasMany
    {
        return $this->hasMany(Salida::class);
    }
}
