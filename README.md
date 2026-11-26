# Tours Rincón de la Vieja — Sistema de Reservas

Proyecto académico del curso **IF6100 Análisis y Diseño de Sistemas** (Universidad de Costa Rica).

API mínima en Laravel para registrar reservas de tours con salidas, cupos limitados y precio histórico por persona.

- **Framework:** Laravel 13
- **PHP:** 8.3+
- **Base de datos:** SQLite
- **ORM:** Eloquent
- **Pruebas:** PHPUnit 12 (integrado en el proyecto)
- **Endpoint:** `POST /reservas`

La explicación completa del diseño, las relaciones, las transacciones y las posibles preguntas del profesor está en:

**[docs/GUIA_EXPLICACION_EXAMEN.md](docs/GUIA_EXPLICACION_EXAMEN.md)**

---

## Requisitos

- PHP 8.3 o superior con las extensiones `pdo_sqlite` y `sqlite3`.
- Composer 2.
- Git (opcional, para clonar).

Verificar:

```bash
php -v
composer -V
php -m | findstr sqlite   # Windows
php -m | grep sqlite      # Linux / macOS
```

---

## Instalación desde cero

```bash
git clone https://github.com/JJYoy/Examen-2.git
cd Examen-2
git checkout examen2-c35763

composer install

# Crear el archivo de entorno
copy .env.example .env        # Windows (cmd/PowerShell)
cp .env.example .env          # Linux / macOS

php artisan key:generate

# Crear la base SQLite local (ignorada por git)
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"

php artisan migrate
```

> `DB_CONNECTION=sqlite` ya viene configurado en `.env.example`. Si `DB_DATABASE` está comentado, Laravel usa `database/database.sqlite`.

---

## Ejecutar las pruebas

```bash
php artisan test
```

Las pruebas usan SQLite **en memoria** (`:memory:`) y `RefreshDatabase`, por lo que no tocan la base de desarrollo.

Resultado esperado: **5 pruebas aprobadas**.

---

## Ejecutar el servidor

```bash
php artisan serve
```

La API queda en `http://127.0.0.1:8000`.

---

## Uso del endpoint

### `POST /reservas`

Cabecera: `Content-Type: application/json`

```json
{
  "cliente_id": 1,
  "items": [
    { "salida_id": 10, "cantidad_personas": 2 },
    { "salida_id": 11, "cantidad_personas": 3 }
  ]
}
```

Ejemplo con `curl`:

```bash
curl -X POST http://127.0.0.1:8000/reservas \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d "{\"cliente_id\":1,\"items\":[{\"salida_id\":10,\"cantidad_personas\":2},{\"salida_id\":11,\"cantidad_personas\":3}]}"
```

Respuesta `201 Created`:

```json
{
  "message": "Reserva registrada correctamente.",
  "reserva": {
    "id": 1,
    "cliente_id": 1,
    "fecha": "2026-11-26 15:30:00",
    "total": "50000.00",
    "items": [
      { "salida_id": 10, "cantidad_personas": 2, "precio_unitario": "10000.00" },
      { "salida_id": 11, "cantidad_personas": 3, "precio_unitario": "10000.00" }
    ]
  }
}
```

Errores:

| Código | Situación |
|---|---|
| `422` | Datos inválidos o alguna salida sin cupos suficientes |
| `404` | El cliente no existe al momento de procesar |
| `500` | Error inesperado del servidor |

La URL es exactamente `/reservas`, **no** `/api/reservas`: en `bootstrap/app.php` las rutas API se cargan con `apiPrefix: ''` porque así lo exige el enunciado.

---

## Reglas de negocio implementadas

1. Un cliente puede tener muchas reservas.
2. Un tour tiene muchas salidas; la salida pertenece al tour (composición, borrado en cascada).
3. Una salida puede tener cero o un guía.
4. Una reserva incluye una o varias salidas mediante `ItemReserva`.
5. Cada ítem guarda la cantidad de personas y el **precio vigente del tour** al momento de reservar.
6. El total es la suma de `precio_unitario × cantidad_personas`.
7. Los cupos se descuentan de forma atómica.
8. Si una salida no tiene cupos, no se registra nada (rollback completo).
9. El descuento usa `UPDATE ... WHERE cupos_disponibles >= cantidad` y verifica las filas afectadas para evitar sobreventa.

---

## Estructura del proyecto

```
app/
├── Exceptions/
│   └── CuposInsuficientesException.php
├── Http/Controllers/
│   └── ReservaController.php
├── Models/
│   ├── Cliente.php
│   ├── Guia.php
│   ├── Tour.php
│   ├── Salida.php
│   ├── Reserva.php
│   └── ItemReserva.php
└── Services/
    └── ServicioReservas.php

database/migrations/
├── 2026_11_26_000001_create_clientes_table.php
├── 2026_11_26_000002_create_guias_table.php
├── 2026_11_26_000003_create_tours_table.php
├── 2026_11_26_000004_create_salidas_table.php
├── 2026_11_26_000005_create_reservas_table.php
└── 2026_11_26_000006_create_items_reserva_table.php

routes/api.php
tests/Feature/ReservaTest.php
docs/GUIA_EXPLICACION_EXAMEN.md
```

---

## Decisiones técnicas resumidas

- **Controlador delgado:** valida y delega; no contiene lógica de negocio.
- **Servicio de reservas:** concentra la transacción, el cálculo del total y el descuento de cupos.
- **Clase asociación real:** `ItemReserva` es un modelo Eloquent con atributos y comportamiento, no una tabla pivote simple.
- **Precio histórico:** `items_reserva.precio_unitario` congela el precio del tour.
- **Atomicidad:** `DB::transaction(..., 3)` garantiza todo-o-nada y permite reintentos ante bloqueos.
- **Anti-sobreventa:** `UPDATE` condicional + verificación de filas afectadas + rollback.
- **SQLite:** no soporta `SELECT ... FOR UPDATE`; Laravel ignora `lockForUpdate()`. La protección real es el `UPDATE` condicional y el bloqueo de escritura de SQLite.
- **Sin paquetes extra:** solo Laravel, PHPUnit y las dependencias estándar del framework.

---

## Notas para la entrega

- La rama de trabajo es `examen2-c35763`.
- El archivo `.env` y `database/*.sqlite` no se versionan.
- No se agregó al profesor como colaborador.
