<?php

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Consumo;
use App\Models\NotaConsumo;
use App\Models\OrdenSalida;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Usuario;

beforeEach(function () {
    if (! Usuario::where('numero_cedula', '0500000003')->exists()) {
        $this->seed();
    }

    $this->almacenista = Usuario::findOrFail('0500000002');
    $this->tecnico = Usuario::findOrFail('0500000003');
    $this->otroTecnico = Usuario::firstOrCreate(['numero_cedula' => '0500000099'], [
        'nombre' => 'Ana Tecnica',
        'id_rol' => Rol::where('nombre', 'Tecnico')->firstOrFail()->id_rol,
        'password' => 'password123',
    ]);

    $base = [
        'precio' => 0,
        'estado' => 'disponible',
        'condicion' => 'nuevo',
        'id_cat' => Categoria::firstOrFail()->id_cat,
        'id_almacen' => Almacen::firstOrFail()->id_almacen,
        'id_proveedor' => Proveedor::firstOrFail()->id_prov,
        'numero_cedula' => $this->almacenista->numero_cedula,
    ];

    Producto::create($base + [
        'numero_serie' => 'ED-ONT-1',
        'nombre' => 'ONT de prueba',
        'tipo' => 'unitario',
        'cantidad' => 1,
        'cantidad_disponible' => 1,
    ]);

    $this->lote = Producto::create($base + [
        'numero_serie' => 'ED-LOTE-1',
        'nombre' => 'Conectores de prueba',
        'tipo' => 'lote',
        'cantidad' => 50,
        'cantidad_disponible' => 50,
    ]);

    $this->actingAs($this->almacenista)->post(route('consumos.store'), [
        'items' => [
            ['numero_serie' => 'ED-ONT-1', 'cantidad' => 1],
            ['numero_serie' => 'ED-LOTE-1', 'cantidad' => 10],
        ],
        'fecha' => '2020-02-10',
        'motivo' => 'Instalación cliente',
        'numero_cedula' => $this->tecnico->numero_cedula,
    ]);

    $this->consumoLote = Consumo::where('numero_serie', 'ED-LOTE-1')->firstOrFail();
    $this->orden = OrdenSalida::findOrFail($this->consumoLote->id_orden);
});

function datosEdicion(object $test, array $cambios = []): array
{
    return array_replace([
        'fecha' => '2020-02-10',
        'motivo' => 'Instalación cliente',
        'numero_cedula' => $test->tecnico->numero_cedula,
        'cantidades' => [$test->consumoLote->id_consumo => 10],
    ], $cambios);
}

test('el almacenista ve el formulario de edición con los datos de la salida', function () {
    $this->actingAs($this->almacenista)
        ->get(route('consumos.orden.editar', $this->orden))
        ->assertOk()
        ->assertSee('Instalación cliente')
        ->assertSee('ED-ONT-1')
        ->assertSee('name="cantidades['.$this->consumoLote->id_consumo.']"', false);
});

test('editar fecha, motivo y técnico actualiza todos los equipos y deja nota', function () {
    $this->actingAs($this->almacenista)
        ->put(route('consumos.orden.actualizar', $this->orden), datosEdicion($this, [
            'fecha' => '2020-02-12',
            'motivo' => 'Orden de trabajo 555',
            'numero_cedula' => $this->otroTecnico->numero_cedula,
        ]))
        ->assertRedirect(route('consumos.orden', $this->orden))
        ->assertSessionHas('success');

    $this->orden->refresh();
    expect($this->orden->motivo)->toBe('Orden de trabajo 555')
        ->and($this->orden->numero_cedula)->toBe($this->otroTecnico->numero_cedula);

    foreach (Consumo::where('id_orden', $this->orden->id_orden)->get() as $consumo) {
        expect($consumo->motivo)->toBe('Orden de trabajo 555')
            ->and($consumo->numero_cedula)->toBe($this->otroTecnico->numero_cedula)
            ->and(substr((string) $consumo->fecha, 0, 10))->toBe('2020-02-12');

        expect(NotaConsumo::where('id_consumo', $consumo->id_consumo)
            ->where('texto', 'like', 'Salida editada por%')->exists())->toBeTrue();
    }
});

test('cambiar la cantidad de un lote ajusta el stock disponible', function () {
    $this->actingAs($this->almacenista)
        ->put(route('consumos.orden.actualizar', $this->orden), datosEdicion($this, [
            'cantidades' => [$this->consumoLote->id_consumo => 25],
        ]))
        ->assertSessionHasNoErrors();

    expect($this->consumoLote->fresh()->cantidad)->toBe(25)
        ->and($this->lote->fresh()->cantidad_disponible)->toBe(25);

    $this->actingAs($this->almacenista)
        ->put(route('consumos.orden.actualizar', $this->orden), datosEdicion($this, [
            'cantidades' => [$this->consumoLote->id_consumo => 5],
        ]));

    expect($this->consumoLote->fresh()->cantidad)->toBe(5)
        ->and($this->lote->fresh()->cantidad_disponible)->toBe(45);
});

test('no se puede pedir más cantidad de la que queda en bodega', function () {
    $this->actingAs($this->almacenista)
        ->put(route('consumos.orden.actualizar', $this->orden), datosEdicion($this, [
            'motivo' => 'No debería guardarse',
            'cantidades' => [$this->consumoLote->id_consumo => 61],
        ]))
        ->assertSessionHasErrors('cantidades.'.$this->consumoLote->id_consumo);

    expect($this->consumoLote->fresh()->cantidad)->toBe(10)
        ->and($this->lote->fresh()->cantidad_disponible)->toBe(40)
        ->and($this->orden->fresh()->motivo)->toBe('Instalación cliente');
});

test('un técnico no puede editar salidas', function () {
    $this->actingAs($this->tecnico)
        ->get(route('consumos.orden.editar', $this->orden))
        ->assertForbidden();

    $this->actingAs($this->tecnico)
        ->put(route('consumos.orden.actualizar', $this->orden), datosEdicion($this, ['motivo' => 'Cambio']))
        ->assertForbidden();

    expect($this->orden->fresh()->motivo)->toBe('Instalación cliente');
});

test('las salidas con factura no se editan desde aquí', function () {
    $this->orden->update(['tipo' => 'factura']);

    $this->actingAs($this->almacenista)
        ->get(route('consumos.orden.editar', $this->orden))
        ->assertRedirect(route('consumos.acta', $this->orden));

    $this->actingAs($this->almacenista)
        ->put(route('consumos.orden.actualizar', $this->orden), datosEdicion($this, ['motivo' => 'Cambio']));

    expect($this->orden->fresh()->motivo)->toBe('Instalación cliente');
});
