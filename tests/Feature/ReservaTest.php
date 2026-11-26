<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Reserva;
use App\Models\Salida;
use App\Models\Tour;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * PRUEBA 1 (obligatoria): reserva válida con dos salidas.
     */
    public function test_registra_una_reserva_valida_con_dos_salidas(): void
    {
        $cliente = $this->crearCliente();
        $tour = $this->crearTour(10000);
        $salidaUno = $this->crearSalida($tour, '2026-12-10', 5);
        $salidaDos = $this->crearSalida($tour, '2026-12-11', 10);

        $respuesta = $this->postJson('/reservas', [
            'cliente_id' => $cliente->id,
            'items' => [
                ['salida_id' => $salidaUno->id, 'cantidad_personas' => 2],
                ['salida_id' => $salidaDos->id, 'cantidad_personas' => 2],
            ],
        ]);

        $respuesta->assertCreated();

        $this->assertDatabaseCount('reservas', 1);
        $this->assertDatabaseCount('items_reserva', 2);

        $reserva = Reserva::with('itemsReserva')->firstOrFail();

        // 2 personas x ₡10.000 + 2 personas x ₡10.000 = ₡40.000
        $this->assertEquals('40000.00', $reserva->total);
        $this->assertCount(2, $reserva->itemsReserva);

        foreach ($reserva->itemsReserva as $item) {
            $this->assertEquals('10000.00', $item->precio_unitario);
            $this->assertEquals(20000, $item->subtotal());
        }

        $this->assertSame(3, $salidaUno->fresh()->cupos_disponibles);
        $this->assertSame(8, $salidaDos->fresh()->cupos_disponibles);
    }

    /**
     * PRUEBA 2 (obligatoria): una salida sin cupos revierte toda la reserva.
     */
    public function test_no_registra_nada_si_una_salida_no_tiene_cupos_suficientes(): void
    {
        $cliente = $this->crearCliente();
        $tour = $this->crearTour(10000);
        $salidaConCupos = $this->crearSalida($tour, '2026-12-10', 5);
        $salidaSinCupos = $this->crearSalida($tour, '2026-12-11', 1);

        $respuesta = $this->postJson('/reservas', [
            'cliente_id' => $cliente->id,
            'items' => [
                ['salida_id' => $salidaConCupos->id, 'cantidad_personas' => 2],
                ['salida_id' => $salidaSinCupos->id, 'cantidad_personas' => 2],
            ],
        ]);

        $respuesta->assertStatus(422);

        $this->assertDatabaseCount('reservas', 0);
        $this->assertDatabaseCount('items_reserva', 0);

        // La primera salida no debe haber sido modificada.
        $this->assertSame(5, $salidaConCupos->fresh()->cupos_disponibles);
        $this->assertSame(1, $salidaSinCupos->fresh()->cupos_disponibles);
    }

    /**
     * El precio del ítem es una copia histórica: si el tour sube de precio
     * después, la reserva anterior conserva el precio original.
     */
    public function test_el_precio_unitario_queda_congelado_en_la_reserva(): void
    {
        $cliente = $this->crearCliente();
        $tour = $this->crearTour(10000);
        $salida = $this->crearSalida($tour, '2026-12-10', 5);

        $this->postJson('/reservas', [
            'cliente_id' => $cliente->id,
            'items' => [
                ['salida_id' => $salida->id, 'cantidad_personas' => 2],
            ],
        ])->assertCreated();

        $tour->update(['precio_por_persona' => 15000]);

        $item = Reserva::firstOrFail()->itemsReserva()->firstOrFail();

        $this->assertEquals('10000.00', $item->precio_unitario);
        $this->assertEquals('20000.00', Reserva::firstOrFail()->total);
    }

    /**
     * El UPDATE condicional es la última defensa contra la sobreventa:
     * si los cupos ya no alcanzan, no actualiza ninguna fila.
     */
    public function test_el_descuento_condicional_no_actualiza_si_no_alcanzan_los_cupos(): void
    {
        $tour = $this->crearTour(10000);
        $salida = $this->crearSalida($tour, '2026-12-10', 1);

        $filasAfectadas = Salida::query()
            ->whereKey($salida->id)
            ->where('cupos_disponibles', '>=', 2)
            ->decrement('cupos_disponibles', 2);

        $this->assertSame(0, $filasAfectadas);
        $this->assertSame(1, $salida->fresh()->cupos_disponibles);
    }

    public function test_rechaza_datos_invalidos_sin_crear_registros(): void
    {
        $cliente = $this->crearCliente();
        $tour = $this->crearTour(10000);
        $salida = $this->crearSalida($tour, '2026-12-10', 5);

        // Cantidad cero.
        $this->postJson('/reservas', [
            'cliente_id' => $cliente->id,
            'items' => [
                ['salida_id' => $salida->id, 'cantidad_personas' => 0],
            ],
        ])->assertStatus(422);

        // Salida inexistente.
        $this->postJson('/reservas', [
            'cliente_id' => $cliente->id,
            'items' => [
                ['salida_id' => 999999, 'cantidad_personas' => 1],
            ],
        ])->assertStatus(422);

        // Salida repetida.
        $this->postJson('/reservas', [
            'cliente_id' => $cliente->id,
            'items' => [
                ['salida_id' => $salida->id, 'cantidad_personas' => 1],
                ['salida_id' => $salida->id, 'cantidad_personas' => 1],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseCount('reservas', 0);
        $this->assertDatabaseCount('items_reserva', 0);
        $this->assertSame(5, $salida->fresh()->cupos_disponibles);
    }

    private function crearCliente(): Cliente
    {
        return Cliente::create([
            'nombre' => 'Ana Rodríguez',
            'correo' => 'ana@example.com',
        ]);
    }

    private function crearTour(float $precio): Tour
    {
        return Tour::create([
            'nombre' => 'Tour Rincón de la Vieja',
            'precio_por_persona' => $precio,
            'duracion_horas' => 4,
        ]);
    }

    private function crearSalida(Tour $tour, string $fecha, int $cupos): Salida
    {
        return Salida::create([
            'tour_id' => $tour->id,
            'guia_id' => null,
            'fecha' => $fecha,
            'cupos_disponibles' => $cupos,
        ]);
    }
}
