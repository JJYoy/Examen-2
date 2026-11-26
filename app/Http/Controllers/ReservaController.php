<?php

namespace App\Http\Controllers;

use App\Exceptions\CuposInsuficientesException;
use App\Models\Cliente;
use App\Services\ServicioReservas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReservaController extends Controller
{
    /**
     * Registra una reserva.
     *
     * El controlador solo valida la petición y delega la lógica de negocio
     * al servicio. No crea reservas ni modifica cupos directamente.
     */
    public function store(Request $request, ServicioReservas $servicio): JsonResponse
    {
        $datos = $request->validate([
            'cliente_id' => ['required', 'integer', 'exists:clientes,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.salida_id' => ['required', 'integer', 'distinct', 'exists:salidas,id'],
            'items.*.cantidad_personas' => ['required', 'integer', 'min:1'],
        ], [
            'cliente_id.required' => 'Debe indicar el cliente.',
            'cliente_id.exists' => 'El cliente indicado no existe.',
            'items.required' => 'Debe incluir al menos una salida.',
            'items.min' => 'Debe incluir al menos una salida.',
            'items.*.salida_id.exists' => 'Una de las salidas indicadas no existe.',
            'items.*.salida_id.distinct' => 'No se puede repetir una salida en la misma reserva.',
            'items.*.cantidad_personas.min' => 'La cantidad de personas debe ser al menos 1.',
        ]);

        $cliente = Cliente::findOrFail($datos['cliente_id']);

        try {
            $reserva = $servicio->reservar($cliente, $datos['items']);
        } catch (CuposInsuficientesException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'message' => 'Reserva registrada correctamente.',
            'reserva' => [
                'id' => $reserva->id,
                'cliente_id' => $reserva->cliente_id,
                'fecha' => $reserva->fecha->toDateTimeString(),
                'total' => $reserva->total,
                'items' => $reserva->itemsReserva->map(fn ($item) => [
                    'salida_id' => $item->salida_id,
                    'cantidad_personas' => $item->cantidad_personas,
                    'precio_unitario' => $item->precio_unitario,
                    'subtotal' => $item->subtotal(),
                ])->all(),
            ],
        ], 201);
    }
}
