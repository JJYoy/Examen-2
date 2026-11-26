<?php

namespace App\Services;

use App\Exceptions\CuposInsuficientesException;
use App\Models\Cliente;
use App\Models\Reserva;
use App\Models\Salida;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Contiene la lógica de negocio de una reserva.
 *
 * El controlador solo valida la entrada y delega aquí. Toda la operación
 * (crear reserva, crear ítems y descontar cupos) ocurre en una única
 * transacción atómica.
 */
class ServicioReservas
{
    /**
     * @param  array<int, array{salida_id: int|string, cantidad_personas: int|string}>  $items
     *
     * @throws ValidationException
     * @throws CuposInsuficientesException
     */
    public function reservar(Cliente $cliente, array $items): Reserva
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'La reserva debe incluir al menos una salida.',
            ]);
        }

        // El tercer argumento indica que, ante un error de concurrencia del
        // motor (por ejemplo "database is locked" en SQLite), Laravel puede
        // reintentar la transacción hasta 3 veces.
        return DB::transaction(function () use ($cliente, $items) {
            $ids = array_map(fn (array $item) => (int) $item['salida_id'], $items);
            $idsUnicos = array_values(array_unique($ids));

            if (count($idsUnicos) !== count($ids)) {
                throw ValidationException::withMessages([
                    'items' => 'No se puede repetir una misma salida en la reserva.',
                ]);
            }

            // lockForUpdate() bloquea las filas en MySQL/PostgreSQL.
            // En SQLite Laravel lo omite: SQLite bloquea a nivel de base de
            // datos y la verdadera protección es el UPDATE condicional de abajo.
            $salidas = Salida::query()
                ->with('tour')
                ->whereIn('id', $idsUnicos)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($salidas->count() !== count($idsUnicos)) {
                throw ValidationException::withMessages([
                    'items' => 'Una o más salidas indicadas no existen.',
                ]);
            }

            $lineas = [];
            $total = 0.0;

            foreach ($items as $item) {
                $salida = $salidas->get((int) $item['salida_id']);
                $cantidad = (int) $item['cantidad_personas'];

                // 1) Verificación temprana con los datos leídos.
                if ($salida->cupos_disponibles < $cantidad) {
                    throw CuposInsuficientesException::paraSalida($salida->id);
                }

                // 2) Copia histórica del precio vigente del tour.
                $precioUnitario = (float) $salida->tour->precio_por_persona;
                $subtotal = round($precioUnitario * $cantidad, 2);

                $total += $subtotal;

                $lineas[] = [
                    'salida' => $salida,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precioUnitario,
                ];
            }

            $reserva = $cliente->reservas()->create([
                'fecha' => now(),
                'total' => round($total, 2),
            ]);

            foreach ($lineas as $linea) {
                // 3) Descuento condicional y atómico: la base de datos solo
                // resta si todavía alcanzan los cupos. Devuelve 1 si actualizó.
                $filasAfectadas = Salida::query()
                    ->whereKey($linea['salida']->id)
                    ->where('cupos_disponibles', '>=', $linea['cantidad'])
                    ->decrement('cupos_disponibles', $linea['cantidad']);

                if ($filasAfectadas !== 1) {
                    // Otro proceso tomó los cupos entre la lectura y el UPDATE.
                    // Al lanzar la excepción, DB::transaction revierte todo.
                    throw CuposInsuficientesException::paraSalida($linea['salida']->id);
                }

                $reserva->itemsReserva()->create([
                    'salida_id' => $linea['salida']->id,
                    'cantidad_personas' => $linea['cantidad'],
                    'precio_unitario' => $linea['precio_unitario'],
                ]);
            }

            return $reserva->load('itemsReserva.salida.tour', 'cliente');
        }, 3);
    }
}
