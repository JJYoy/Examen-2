# Guía de explicación — Examen 2 IF6100

Sistema de reservas para **Tours Rincón de la Vieja** (Laravel 13, PHP 8.3, SQLite, Eloquent).

Esta guía explica el código tal como está implementado, para defenderlo en una evaluación individual.

---

## 1. Qué hace el sistema

Expone un único endpoint:

```
POST /reservas
```

Recibe un cliente y una lista de salidas con la cantidad de personas. El sistema:

1. Valida los datos de entrada.
2. Verifica que el cliente y todas las salidas existan.
3. Verifica que todas las salidas tengan cupos suficientes.
4. Toma el precio por persona **vigente** de cada tour.
5. Crea la reserva y sus líneas (`items_reserva`).
6. Descuenta los cupos de cada salida.
7. Calcula y guarda el total.

Todo ocurre dentro de **una sola transacción**: si algo falla, no queda absolutamente nada registrado.

Ejemplo de petición:

```json
{
  "cliente_id": 1,
  "items": [
    { "salida_id": 10, "cantidad_personas": 2 },
    { "salida_id": 11, "cantidad_personas": 3 }
  ]
}
```

Respuesta exitosa (`201 Created`):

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

Si no hay cupos (`422 Unprocessable Content`):

```json
{ "message": "La salida 11 no tiene cupos suficientes para la cantidad solicitada." }
```

---

## 2. Las seis clases del diagrama UML

| Clase UML | Tabla | Archivo | Para qué sirve |
|---|---|---|---|
| `Cliente` | `clientes` | `app/Models/Cliente.php` | Persona que reserva. `nombre`, `correo` único. |
| `Guia` | `guias` | `app/Models/Guia.php` | Guía que puede atender salidas. `nombre`, `telefono`. |
| `Tour` | `tours` | `app/Models/Tour.php` | Producto turístico. `nombre`, `precio_por_persona`, `duracion_horas`. |
| `Salida` | `salidas` | `app/Models/Salida.php` | Fecha concreta de un tour, con cupos. |
| `Reserva` | `reservas` | `app/Models/Reserva.php` | Compra de un cliente. `fecha`, `total`. |
| `ItemReserva` | `items_reserva` | `app/Models/ItemReserva.php` | Línea de la reserva: cuántas personas van a una salida y a qué precio. |

### Por qué `ItemReserva` es una clase y no una tabla pivote

Una tabla pivote normal solo guarda `reserva_id` y `salida_id`. Aquí además necesitamos:

- `cantidad_personas`
- `precio_unitario` (copia histórica)

Esos datos pertenecen a **la relación** entre Reserva y Salida, no a ninguna de las dos por separado. En UML eso es una **clase asociación**; en Laravel se implementa como un modelo real (`ItemReserva extends Model`) con sus propias reglas, casts y comportamiento (`subtotal()`).

---

## 3. Relaciones del diagrama y su implementación

```
Cliente 1 ──────── * Reserva
Tour    1 ──────── * Salida        (composición)
Guia    1 ──────── * Salida        (0..1 guía por salida)
Reserva * ──────── * Salida        (mediante ItemReserva)
```

| Relación UML | Implementación Eloquent |
|---|---|
| Cliente tiene muchas Reservas | `Cliente::reservas()` → `hasMany(Reserva::class)` |
| Reserva pertenece a un Cliente | `Reserva::cliente()` → `belongsTo(Cliente::class)` |
| Tour tiene muchas Salidas | `Tour::salidas()` → `hasMany(Salida::class)` |
| Salida pertenece a un Tour | `Salida::tour()` → `belongsTo(Tour::class)` |
| Guía tiene muchas Salidas | `Guia::salidas()` → `hasMany(Salida::class)` |
| Salida tiene cero o un Guía | `Salida::guia()` → `belongsTo(Guia::class)` |
| Reserva tiene muchos Ítems | `Reserva::itemsReserva()` → `hasMany(ItemReserva::class)` |
| Salida tiene muchos Ítems | `Salida::itemsReserva()` → `hasMany(ItemReserva::class)` |
| Reserva ↔ Salida (muchos a muchos) | `Reserva::salidas()` y `Salida::reservas()` → `belongsToMany(..., 'items_reserva')` |
| Ítem pertenece a Reserva y Salida | `ItemReserva::reserva()` y `ItemReserva::salida()` → `belongsTo(...)` |

### Composición Tour–Salida

En el UML la salida **no existe sin el tour**. Se refleja en la migración:

```php
$table->foreignId('tour_id')->constrained('tours')->cascadeOnDelete();
```

Si se elimina un tour, la base de datos elimina sus salidas automáticamente. No se usa `nullOnDelete` porque una salida sin tour no tendría sentido ni precio.

### Guía opcional

```php
$table->foreignId('guia_id')->nullable()->constrained('guias')->nullOnDelete();
```

`nullable()` implementa el `0..1`. Si se elimina el guía, la salida sigue existiendo pero queda sin guía (`SET NULL`).

### Reserva y Salida: muchos a muchos con clase asociación

La tabla `items_reserva` tiene dos claves foráneas y una restricción única:

```php
$table->foreignId('reserva_id')->constrained('reservas')->cascadeOnDelete();
$table->foreignId('salida_id')->constrained('salidas')->restrictOnDelete();
$table->unique(['reserva_id', 'salida_id']);
```

- `cascadeOnDelete` en `reserva_id`: si se borra la reserva, se borran sus líneas.
- `restrictOnDelete` en `salida_id`: no se puede borrar una salida que ya tiene reservas.
- `unique`: una misma reserva no puede repetir la misma salida en dos líneas.

---

## 4. Cómo funcionan las migraciones

Las migraciones están en `database/migrations/`, en este orden obligatorio por las claves foráneas:

1. `..._create_clientes_table.php`
2. `..._create_guias_table.php`
3. `..._create_tours_table.php`
4. `..._create_salidas_table.php` (depende de `tours` y `guias`)
5. `..._create_reservas_table.php` (depende de `clientes`)
6. `..._create_items_reserva_table.php` (depende de `reservas` y `salidas`)

Cada migración tiene `up()` (crear) y `down()` (eliminar en orden inverso). Laravel ejecuta `up()` en orden y `down()` al revés, por eso las dependencias siempre existen.

Decisiones importantes:

- **`decimal(12, 2)`** para dinero: hasta 12 dígitos con 2 decimales. Evita errores de redondeo de `float` en la base de datos.
- **`unsignedInteger`** para cupos y cantidades: no admiten negativos (en MySQL; la validación de Laravel también lo impide).
- **`unique` en `clientes.correo`**: el UML pide correo único.
- **Timestamps**: `created_at` / `updated_at` generados por Eloquent.
- SQLite tiene las claves foráneas activas porque Laravel configura `foreign_key_constraints` en `config/database.php`.

Para ejecutarlas:

```bash
php artisan migrate
```

Para recrear todo en desarrollo:

```bash
php artisan migrate:fresh
```

---

## 5. Cómo funciona cada relación Eloquent

### `hasMany` (uno a muchos)

```php
public function reservas(): HasMany
{
    return $this->hasMany(Reserva::class);
}
```

`hasMany` significa: "busca en `reservas` las filas cuyo `cliente_id` sea el id de este cliente". La clave foránea vive en la tabla hija.

### `belongsTo` (pertenece a)

```php
public function cliente(): BelongsTo
{
    return $this->belongsTo(Cliente::class);
}
```

Se usa en el lado que **tiene la clave foránea**. `Reserva` tiene `cliente_id`, por eso `Reserva::cliente()` es `belongsTo`.

### `belongsToMany` (muchos a muchos)

```php
public function salidas(): BelongsToMany
{
    return $this->belongsToMany(Salida::class, 'items_reserva')
        ->withPivot(['cantidad_personas', 'precio_unitario'])
        ->withTimestamps();
}
```

`belongsToMany` consulta la tabla intermedia `items_reserva`. `withPivot` permite leer los atributos extra de la clase asociación:

```php
foreach ($reserva->salidas as $salida) {
    echo $salida->pivot->cantidad_personas;
    echo $salida->pivot->precio_unitario;
}
```

### Carga anticipada (`with`)

En el servicio se usa:

```php
Salida::with('tour')->whereIn('id', $idsUnicos)->get();
```

Así se traen todos los tours en una sola consulta adicional y se evita el problema N+1 al leer `$salida->tour->precio_por_persona` dentro del bucle.

---

## 6. Qué hace `ReservaController@store`

Archivo: `app/Http/Controllers/ReservaController.php`.

Responsabilidades **solo de capa HTTP**:

1. Validar la petición con `$request->validate([...])`:

```php
'cliente_id'                  => ['required', 'integer', 'exists:clientes,id'],
'items'                       => ['required', 'array', 'min:1'],
'items.*.salida_id'           => ['required', 'integer', 'distinct', 'exists:salidas,id'],
'items.*.cantidad_personas'   => ['required', 'integer', 'min:1'],
```

- `exists` comprueba la clave foránea antes de entrar al servicio.
- `distinct` impide repetir la misma salida.
- `min:1` impide cantidades cero o negativas.
- Si la validación falla, Laravel responde automáticamente `422` con los errores.

2. Buscar el cliente:

```php
$cliente = Cliente::findOrFail($datos['cliente_id']);
```

3. Delegar toda la lógica:

```php
$reserva = $servicio->reservar($cliente, $datos['items']);
```

4. Traducir el error de negocio a HTTP:

```php
catch (CuposInsuficientesException $e) {
    return response()->json(['message' => $e->getMessage()], 422);
}
```

5. Responder `201 Created` con la reserva y sus ítems.

El controlador **no** crea reservas, **no** resta cupos y **no** calcula totales. Eso vive en el servicio.

Ruta registrada en `routes/api.php`:

```php
Route::post('/reservas', [ReservaController::class, 'store'])->name('reservas.store');
```

En `bootstrap/app.php` se cargan las rutas API con `apiPrefix: ''` para que la URL sea exactamente `POST /reservas` (sin `/api`), como pide el enunciado.

---

## 7. Qué hace `ServicioReservas@reservar`

Archivo: `app/Services/ServicioReservas.php`.

Recibe un `Cliente` ya existente y un arreglo de ítems. Devuelve la `Reserva` creada.

Paso a paso:

1. **Valida que haya al menos un ítem** (defensa adicional si se llama al servicio sin pasar por el controlador).
2. **Detecta salidas repetidas** (`array_unique`).
3. **Abre la transacción** con `DB::transaction(..., 3)`.
4. **Carga las salidas con su tour** usando `whereIn`, `with('tour')` y `lockForUpdate()`.
5. **Verifica que todas existan**: si la cantidad encontrada no coincide con la solicitada, lanza `ValidationException` (HTTP 422).
6. **Verifica cupos** de cada salida contra la cantidad pedida.
7. **Toma el precio vigente** del tour y calcula el subtotal:

```php
$precioUnitario = (float) $salida->tour->precio_por_persona;
$subtotal = round($precioUnitario * $cantidad, 2);
$total += $subtotal;
```

8. **Crea la reserva** con el total.
9. **Por cada línea**:
   - Ejecuta el descuento condicional (ver sección 10).
   - Comprueba las filas afectadas; si no es exactamente `1`, lanza `CuposInsuficientesException`.
   - Crea el `ItemReserva` con la cantidad y el precio copiado.
10. **Devuelve la reserva** con sus relaciones cargadas.

Fragmento clave:

```php
$filasAfectadas = Salida::query()
    ->whereKey($linea['salida']->id)
    ->where('cupos_disponibles', '>=', $linea['cantidad'])
    ->decrement('cupos_disponibles', $linea['cantidad']);

if ($filasAfectadas !== 1) {
    throw CuposInsuficientesException::paraSalida($linea['salida']->id);
}
```

---

## 8. Cómo funciona `DB::transaction`

`DB::transaction($callback)` hace, en orden:

1. `BEGIN TRANSACTION` (empieza la transacción).
2. Ejecuta el callback.
3. Si el callback termina sin excepciones: `COMMIT` (confirma todos los cambios).
4. Si el callback lanza cualquier excepción: `ROLLBACK` (deshace **todos** los cambios hechos desde el `BEGIN`) y vuelve a lanzar la excepción.

Es equivalente a:

```php
DB::beginTransaction();
try {
    // ... trabajo ...
    DB::commit();
} catch (Throwable $e) {
    DB::rollBack();
    throw $e;
}
```

Ventajas de `DB::transaction`:

- Cierra la transacción automáticamente incluso si hay un error.
- Devuelve el valor que retorna el callback.
- El segundo argumento (`3`) indica reintentos ante errores de concurrencia del motor (por ejemplo `database is locked` en SQLite o un deadlock en MySQL).

En este proyecto, la excepción `CuposInsuficientesException` se lanza **dentro** del callback. Eso obliga a Laravel a hacer `ROLLBACK`; luego el controlador la captura y responde 422.

---

## 9. Cómo se evita registrar una reserva incompleta

Hay dos niveles de protección:

### Nivel 1: verificar todo antes de escribir

El servicio revisa existencia y cupos de **todas** las salidas antes de crear la reserva. En el caso típico de la Prueba 2, la segunda salida no tiene cupos y se lanza la excepción antes de cualquier `INSERT`.

### Nivel 2: la transacción revierte aunque el fallo ocurra a mitad de camino

Supongamos que la verificación pasa, se crea la reserva, se descuenta la primera salida y **justo después** la segunda salida ya no alcanza (otro cliente se adelantó). El código lanza la excepción dentro de la transacción. El `ROLLBACK` deshace:

- la `Reserva` creada,
- el `ItemReserva` de la primera salida,
- el descuento de cupos de la primera salida.

Resultado: la base queda exactamente como estaba. No hay reservas parciales, ni ítems huérfanos, ni cupos descontados de más.

---

## 10. Cómo se evita descontar más cupos de los disponibles

### El problema

Dos clientes consultan al mismo tiempo una salida con 2 cupos y ambos piden 2. Si el código hiciera:

```php
if ($salida->cupos_disponibles >= $cantidad) {
    $salida->cupos_disponibles -= $cantidad;
    $salida->save();
}
```

ambos leerían `2`, ambos pasarían la condición y la salida quedaría en `-2`. Eso es una **condición de carrera**.

### La solución: actualización condicional atómica

```sql
UPDATE salidas
SET cupos_disponibles = cupos_disponibles - 2
WHERE id = 10
  AND cupos_disponibles >= 2
```

La base de datos evalúa la condición y resta **en la misma operación atómica**. Si los cupos ya no alcanzan, actualiza **0 filas**. El servicio comprueba:

```php
if ($filasAfectadas !== 1) {
    throw CuposInsuficientesException::paraSalida($linea['salida']->id);
}
```

y la transacción hace rollback. Es imposible dejar cupos negativos por esta vía.

### Bloqueo de filas (`lockForUpdate`)

```php
->lockForUpdate()
```

- **MySQL / PostgreSQL (InnoDB):** genera `SELECT ... FOR UPDATE` y bloquea las filas hasta el `COMMIT`. El segundo cliente espera y luego ve los cupos actualizados.
- **SQLite:** Laravel **ignora** esta cláusula (el grammar de SQLite devuelve cadena vacía). SQLite no tiene bloqueo de filas: bloquea la base completa para escritura. La protección real es el `UPDATE` condicional.

### Qué pasa con dos escrituras simultáneas en SQLite

SQLite permite un solo escritor a la vez. Si dos transacciones intentan escribir, una obtiene el bloqueo y la otra recibe `database is locked`; Laravel la reintenta hasta 3 veces (`DB::transaction(..., 3)`) y se configuró `busy_timeout = 5000` para esperar hasta 5 segundos. Aun en el peor caso, **no se venden cupos de más**: o la operación se completa con cupos válidos o falla y se revierte.

### Resumen honesto para el profesor

- `lockForUpdate()` ayuda en MySQL/PostgreSQL, pero **no es la garantía principal**.
- La garantía principal es el **UPDATE condicional + verificación de filas afectadas + transacción**.
- En SQLite la concurrencia se serializa a nivel de base de datos; el resultado sigue siendo correcto, aunque bajo mucha carga puede haber reintentos o errores de bloqueo.

---

## 11. Cómo se calcula y almacena el total

Por cada ítem:

```
subtotal = precio_unitario (copia del precio del tour) × cantidad_personas
```

Luego:

```
total reserva = suma de todos los subtotales
```

Ejemplo con un tour de **₡10.000 por persona** y dos salidas:

| Salida | Personas | Precio unitario | Subtotal |
|---|---:|---:|---:|
| Salida 10 (10 dic) | 2 | ₡10.000 | ₡20.000 |
| Salida 11 (11 dic) | 3 | ₡10.000 | ₡30.000 |
| **Total** | **5** | | **₡50.000** |

Se guarda:

- `items_reserva.precio_unitario = 10000.00` en cada línea.
- `reservas.total = 50000.00`.

### Por qué guardar el precio si se puede calcular

Porque el precio del tour puede cambiar. La reserva debe conservar el precio que el cliente aceptó. Si mañana el tour sube a ₡15.000, la reserva vieja sigue valiendo ₡10.000 por persona. Eso es una **copia histórica** y es exactamente lo que pide el examen. Hay una prueba automatizada que lo verifica.

### Por qué también se guarda el total

Es un dato histórico de la reserva. Recalcularlo cada vez a partir de precios que pueden cambiar produciría totales distintos. Guardarlo deja la reserva inmutable ante cambios de precio.

---

## 12. Cómo funcionan las pruebas obligatorias

Archivo: `tests/Feature/ReservaTest.php`. Usa PHPUnit y `RefreshDatabase`, que crea la base SQLite en memoria (`:memory:`) y ejecuta las migraciones antes de cada prueba.

Comando:

```bash
php artisan test
```

### Prueba 1 — Reserva válida

```php
$cliente  = Cliente::create([...]);
$tour     = Tour::create(['precio_por_persona' => 10000, ...]);
$salida1  = Salida::create(['cupos_disponibles' => 5, ...]);
$salida2  = Salida::create(['cupos_disponibles' => 10, ...]);

$respuesta = $this->postJson('/reservas', [
    'cliente_id' => $cliente->id,
    'items' => [
        ['salida_id' => $salida1->id, 'cantidad_personas' => 2],
        ['salida_id' => $salida2->id, 'cantidad_personas' => 2],
    ],
]);

$respuesta->assertCreated();
```

Comprueba:

- `assertCreated()`: HTTP 201.
- `assertDatabaseCount('reservas', 1)`: se creó una reserva.
- `assertDatabaseCount('items_reserva', 2)`: se crearon dos líneas.
- `precio_unitario` de cada ítem = `10000.00`.
- `total` = `40000.00` (2 × 10.000 + 2 × 10.000).
- Cupos: la primera salida queda en 3 y la segunda en 8.

### Prueba 2 — Capacidad insuficiente

```php
$salidaConCupos = Salida::create(['cupos_disponibles' => 5, ...]);
$salidaSinCupos = Salida::create(['cupos_disponibles' => 1, ...]);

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
$this->assertSame(5, $salidaConCupos->fresh()->cupos_disponibles);
```

Comprueba que la operación falla y que **no** quedó ninguna reserva, ningún ítem y que la primera salida conserva sus 5 cupos.

### Pruebas adicionales incluidas

1. **Precio congelado:** se reserva, luego el tour sube a ₡15.000 y el ítem sigue en ₡10.000.
2. **UPDATE condicional:** con 1 cupo, intentar restar 2 devuelve 0 filas afectadas y el cupo sigue en 1.
3. **Validaciones:** cantidad 0, salida inexistente y salida repetida responden 422 y no crean registros.

---

## 13. Ejemplo completo con ₡10.000 y dos salidas

### Antes

```
tours:    id=1, precio_por_persona=10000.00
salidas:  id=10, tour_id=1, fecha=2026-12-10, cupos_disponibles=5
          id=11, tour_id=1, fecha=2026-12-11, cupos_disponibles=10
```

### Petición

```http
POST /reservas
Content-Type: application/json

{
  "cliente_id": 1,
  "items": [
    { "salida_id": 10, "cantidad_personas": 2 },
    { "salida_id": 11, "cantidad_personas": 3 }
  ]
}
```

### Después (commit)

```
reservas:      id=1, cliente_id=1, total=50000.00
items_reserva: reserva_id=1, salida_id=10, cantidad_personas=2, precio_unitario=10000.00
               reserva_id=1, salida_id=11, cantidad_personas=3, precio_unitario=10000.00
salidas:       id=10, cupos_disponibles=3
               id=11, cupos_disponibles=7
```

Si la salida 11 hubiera tenido solo 2 cupos, la respuesta sería 422 y **ninguna** de esas filas existiría: la salida 10 seguiría con 5 cupos.

---

## 14. Posibles preguntas del profesor (con respuestas)

### Sobre relaciones y claves foráneas

**¿Por qué `ItemReserva` no es solo una tabla pivote?**
Porque guarda datos propios de la relación (`cantidad_personas`, `precio_unitario`) y tiene comportamiento (`subtotal()`). Es una clase asociación del UML y se modela como un modelo Eloquent real.

**¿Dónde vive la clave foránea en una relación uno a muchos?**
En la tabla del lado "muchos". Por eso `reservas.cliente_id`, `salidas.tour_id` y `salidas.guia_id`.

**¿Por qué `Salida::tour()` es `belongsTo` y `Tour::salidas()` es `hasMany`?**
Porque `Salida` contiene `tour_id`. `belongsTo` se declara en el modelo que tiene la clave foránea; `hasMany` en el modelo "padre".

**¿Cómo se representa la composición Tour–Salida?**
Con `tour_id` obligatorio y `cascadeOnDelete()`. Una salida no puede existir sin tour y se elimina junto con él.

**¿Qué pasa si se borra un cliente con reservas?**
La clave foránea usa `restrictOnDelete()`, así que la base rechaza el borrado. Es intencional para no perder historial. Si se quisiera permitir, se usaría `cascadeOnDelete()`.

**¿Por qué `unique(['reserva_id', 'salida_id'])`?**
Para que una reserva no tenga dos líneas de la misma salida. Eso evita duplicar cupos descontados y totales. Además el controlador lo valida con `distinct`.

**¿Qué diferencia hay entre `hasMany` y `belongsToMany`?**
`hasMany` navega a una tabla hija con clave foránea. `belongsToMany` navega a través de una tabla intermedia y devuelve una colección con `pivot`.

**¿Por qué hay dos formas de llegar a los ítems (`hasMany` y `belongsToMany`)?**
`hasMany` es la forma directa de tratar la clase asociación (crear y leer líneas). `belongsToMany` expresa la multiplicidad muchos a muchos del UML y permite obtener las salidas de una reserva con sus datos de pivote. Ambas leen la misma tabla.

### Sobre transacciones y rollback

**¿Qué es una transacción?**
Una unidad atómica de trabajo: o se aplican todos los cambios o ninguno. Se implementa con `BEGIN`, `COMMIT` y `ROLLBACK`.

**¿Qué hace `DB::transaction`?**
Abre la transacción, ejecuta el callback y hace `commit` si todo sale bien. Si se lanza una excepción, hace `rollback` y propaga la excepción.

**¿Qué es un rollback?**
Deshacer todos los cambios realizados desde el inicio de la transacción, dejando la base como estaba antes.

**¿Por qué la excepción debe lanzarse dentro de la transacción?**
Porque es la señal que usa Laravel para hacer rollback. Si se capturara y se ignorara dentro del callback, la transacción haría commit de datos parciales.

**¿Qué pasa si falla la segunda salida después de descontar la primera?**
Se lanza la excepción, se hace rollback y se deshacen la reserva, el primer ítem y el descuento de la primera salida.

**¿Por qué `DB::transaction(..., 3)`?**
El tercer argumento permite reintentar la transacción completa hasta 3 veces si el motor reporta un error de concurrencia (deadlock o base bloqueada). No reintenta errores de negocio como falta de cupos.

**¿Puede quedar una reserva sin ítems?**
No en este flujo: la reserva y sus ítems se crean en la misma transacción. Si algo falla, se revierte todo. Además la validación exige al menos un ítem.

### Sobre concurrencia y cupos

**¿Cómo evitan vender más cupos de los que hay?**
Con un `UPDATE` condicional (`WHERE cupos_disponibles >= cantidad`) y verificando que haya afectado exactamente una fila. Si afecta 0, se lanza la excepción y se revierte.

**¿Por qué no basta con `if ($cupos >= $cantidad)`?**
Porque entre la lectura y la escritura otro proceso puede cambiar los cupos (condición de carrera). La condición debe evaluarse dentro del `UPDATE`, de forma atómica.

**¿Qué hace `lockForUpdate()`?**
En MySQL/PostgreSQL bloquea las filas leídas hasta el commit, obligando a los demás a esperar. En SQLite no existe bloqueo de filas y Laravel lo ignora; allí la garantía es el `UPDATE` condicional y el bloqueo de escritura de SQLite.

**¿SQLite soporta concurrencia?**
Permite múltiples lectores pero un solo escritor a la vez. Las escrituras se serializan. Puede devolver `database is locked`; por eso se configuró `busy_timeout` y se usan reintentos. Nunca se sobrevenden cupos, aunque bajo contención una operación podría fallar y revertirse.

**¿Qué pasa si dos clientes piden los últimos 2 cupos al mismo tiempo?**
En MySQL uno bloquea la fila y el otro espera; el segundo, al continuar, ya no cumple la condición y recibe 422. En SQLite las escrituras se serializan; el segundo ve los cupos actualizados y también recibe 422. En ningún caso quedan cupos negativos.

### Sobre validaciones y HTTP

**¿Dónde se valida la entrada?**
En el controlador, con `$request->validate()`. El servicio además hace comprobaciones defensivas (existencia, arreglo no vacío, salidas repetidas).

**¿Por qué validar en el controlador y no en el servicio?**
Porque la validación de formato/pertenencia es responsabilidad de la capa HTTP. El servicio se concentra en reglas de negocio. Así el servicio podría reutilizarse desde un comando o un job.

**¿Qué significa `exists:clientes,id`?**
Que el valor recibido debe existir en la columna `id` de la tabla `clientes`. Si no, Laravel responde 422 antes de ejecutar el servicio.

**¿Qué códigos HTTP se usan?**
- `201 Created`: reserva creada.
- `422 Unprocessable Content`: validación fallida o falta de cupos.
- `404 Not Found`: el cliente desapareció entre la validación y la búsqueda (`findOrFail`).
- `500`: error inesperado.

**¿Por qué la falta de cupos es 422 y no 409?**
Ambos serían defendibles. Se eligió 422 porque la solicitud es válida en formato pero no puede procesarse con el estado actual de los cupos, y es el código que Laravel usa para errores de validación de negocio. La elección está documentada y es consistente en todo el proyecto.

### Sobre el modelo de datos y dinero

**¿Por qué `decimal(12,2)` y no `float`?**
Porque `float` puede producir errores de redondeo en dinero. `decimal` almacena valores exactos con dos decimales.

**¿Por qué el precio unitario se copia al ítem?**
Para conservar el precio histórico. Si el tour cambia de precio, las reservas anteriores no deben cambiar.

**¿Por qué se guarda el total si se puede sumar?**
Porque es el total histórico acordado. Recalcularlo con precios nuevos daría otro valor.

**¿Qué es `$fillable`?**
La lista de atributos que se pueden asignar masivamente (`create`, `update`). Protege contra asignación de columnas no deseadas.

**¿Por qué se usan timestamps?**
Para auditoría básica: cuándo se creó y actualizó cada registro.

### Sobre pruebas

**¿Qué hace `RefreshDatabase`?**
Ejecuta las migraciones en una base limpia antes de cada prueba (en este proyecto, SQLite en memoria), de modo que las pruebas no dependen entre sí ni tocan la base de desarrollo.

**¿Por qué se prueba contra el endpoint y no solo contra el servicio?**
Porque así se verifica el flujo completo: ruta, validación, controlador, servicio, transacción y respuesta HTTP. Es una prueba de integración.

**¿Cómo se comprueba que no quedó nada a medias?**
Se cuentan las filas de `reservas` e `items_reserva` (deben ser 0) y se vuelve a leer la salida con `fresh()` para confirmar que sus cupos no cambiaron.

**¿Cómo probarías concurrencia real?**
Con dos procesos o conexiones simultáneas y una barrera de sincronización. Es complejo y no determinista en SQLite. En su lugar se prueba la garantía de la base: el `UPDATE` condicional no actualiza cuando no alcanzan los cupos, y el flujo HTTP revierte todo ante falta de capacidad.

---

## 15. Estructura relevante del proyecto

```
app/
├── Exceptions/CuposInsuficientesException.php
├── Http/Controllers/ReservaController.php
├── Models/
│   ├── Cliente.php
│   ├── Guia.php
│   ├── Tour.php
│   ├── Salida.php
│   ├── Reserva.php
│   └── ItemReserva.php
└── Services/ServicioReservas.php

database/migrations/
├── 2026_11_26_000001_create_clientes_table.php
├── 2026_11_26_000002_create_guias_table.php
├── 2026_11_26_000003_create_tours_table.php
├── 2026_11_26_000004_create_salidas_table.php
├── 2026_11_26_000005_create_reservas_table.php
└── 2026_11_26_000006_create_items_reserva_table.php

routes/api.php
tests/Feature/ReservaTest.php
```

---

## 16. Limitaciones y decisiones conscientes

- No hay autenticación ni panel web: el examen solo pide el endpoint de reservas.
- No hay cancelación de reservas ni devolución de cupos: no fue solicitado.
- La concurrencia se resuelve a nivel de base de datos, no con locks de aplicación.
- SQLite serializa escrituras; para producción con alta concurrencia se recomendaría MySQL/PostgreSQL, donde `lockForUpdate()` sí bloquea filas.
- El precio se maneja con dos decimales; para monedas sin decimales podría usarse entero, pero se mantiene el estándar decimal.
