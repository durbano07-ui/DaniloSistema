<?php

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Consumo;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Usuario;

beforeEach(function () {
    if (! Usuario::where('numero_cedula', '0500000003')->exists()) {
        $this->seed();
    }

    $this->almacenista = Usuario::findOrFail('0500000002');
    $this->tecnico = Usuario::findOrFail('0500000003');
});

function productoEstado(string $serie, array $extra = []): Producto
{
    return Producto::create(array_merge([
        'numero_serie' => $serie,
        'nombre' => 'Equipo estado '.$serie,
        'tipo' => 'unitario',
        'cantidad' => 1,
        'cantidad_disponible' => 1,
        'precio' => 0,
        'estado' => 'disponible',
        'condicion' => 'nuevo',
        'id_cat' => Categoria::firstOrFail()->id_cat,
        'id_almacen' => Almacen::firstOrFail()->id_almacen,
        'id_proveedor' => Proveedor::firstOrFail()->id_prov,
        'numero_cedula' => '0500000002',
    ], $extra));
}

test('un equipo sin salidas aparece en bodega', function () {
    productoEstado('EST-BOD-01');

    $this->actingAs($this->almacenista)
        ->get(route('productos.index', ['buscar' => 'EST-BOD-01']))
        ->assertOk()
        ->assertSeeInOrder(['EST-BOD-01', 'Bodega', 'En bodega'])
        ->assertDontSee('Salió el ');
});

test('un equipo despachado muestra que salió, con técnico, orden y sus notas', function () {
    productoEstado('EST-SAL-01');
    $this->actingAs($this->almacenista)->post(route('consumos.store'), [
        'numero_serie' => 'EST-SAL-01',
        'fecha' => '2026-12-07',
        'motivo' => 'Instalación',
        'numero_cedula' => $this->tecnico->numero_cedula,
    ]);
    $consumo = Consumo::where('numero_serie', 'EST-SAL-01')->firstOrFail();
    $consumo->notas()->create(['numero_cedula' => '0500000002', 'texto' => 'Instalado donde el cliente Torres']);

    $this->actingAs($this->almacenista)
        ->get(route('productos.index', ['buscar' => 'EST-SAL-01']))
        ->assertOk()
        ->assertSee('Salió de bodega')
        ->assertSee('Salió el 07/12/2026')
        ->assertSee($this->tecnico->nombre)
        ->assertSee('ORD-'.str_pad($consumo->id_orden, 4, '0', STR_PAD_LEFT))
        ->assertSee('Instalado donde el cliente Torres');
});

test('un lote con salidas parciales sigue en bodega con salida parcial', function () {
    productoEstado('EST-LOTE-01', ['tipo' => 'lote', 'cantidad' => 10, 'cantidad_disponible' => 10]);
    $this->actingAs($this->almacenista)->post(route('consumos.store'), [
        'numero_serie' => 'EST-LOTE-01',
        'cantidad' => 3,
        'fecha' => '2026-12-07',
        'motivo' => 'Instalación',
        'numero_cedula' => $this->tecnico->numero_cedula,
    ]);

    $this->actingAs($this->almacenista)
        ->get(route('productos.index', ['buscar' => 'EST-LOTE-01']))
        ->assertOk()
        ->assertSee('En bodega (salida parcial)')
        ->assertSee('Última salida el 07/12/2026');
});

test('el filtro por estado muestra solo los equipos que salieron', function () {
    productoEstado('EST-FIL-BOD');
    productoEstado('EST-FIL-SAL', ['estado' => 'consumido']);

    $this->actingAs($this->almacenista)
        ->get(route('productos.index', ['buscar' => 'EST-FIL', 'estado' => 'consumido']))
        ->assertOk()
        ->assertSee('EST-FIL-SAL')
        ->assertDontSee('EST-FIL-BOD');
});
