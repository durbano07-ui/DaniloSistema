<?php

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\OrdenSalida;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Usuario;

beforeEach(function () {
    if (! Usuario::where('numero_cedula', '0500000003')->exists()) {
        $this->seed();
    }

    $this->almacenista = Usuario::findOrFail('0500000002');
    $this->tecnico = Usuario::findOrFail('0500000003');

    $despachar = function (string $serie, string $fecha): OrdenSalida {
        Producto::create([
            'numero_serie' => $serie,
            'nombre' => 'ONT de prueba',
            'tipo' => 'unitario',
            'cantidad' => 1,
            'cantidad_disponible' => 1,
            'precio' => 0,
            'estado' => 'disponible',
            'condicion' => 'nuevo',
            'id_cat' => Categoria::firstOrFail()->id_cat,
            'id_almacen' => Almacen::firstOrFail()->id_almacen,
            'id_proveedor' => Proveedor::firstOrFail()->id_prov,
            'numero_cedula' => $this->almacenista->numero_cedula,
        ]);

        $this->actingAs($this->almacenista)->post(route('consumos.store'), [
            'items' => [['numero_serie' => $serie, 'cantidad' => 1]],
            'fecha' => $fecha,
            'motivo' => 'Prueba buscador',
            'numero_cedula' => $this->tecnico->numero_cedula,
        ]);

        return OrdenSalida::latest('id_orden')->firstOrFail();
    };

    $this->ordenVieja = $despachar('BUSQ-ZX-7781', '2019-03-04');
    $this->ordenOtra = $despachar('BUSQ-QW-1234', '2019-05-06');
});

function codigoOrden(OrdenSalida $orden): string
{
    return '#ORD-'.str_pad($orden->id_orden, 4, '0', STR_PAD_LEFT);
}

test('buscar por serial encuentra la salida aunque sea de otra fecha', function () {
    $this->actingAs($this->almacenista)
        ->get(route('consumos.index', ['serie' => 'zx-77']))
        ->assertOk()
        ->assertSee(codigoOrden($this->ordenVieja))
        ->assertDontSee(codigoOrden($this->ordenOtra))
        ->assertSee('04/03/2019');
});

test('sin búsqueda se sigue filtrando por fecha', function () {
    $this->actingAs($this->almacenista)
        ->get(route('consumos.index', ['fecha' => '2019-05-06']))
        ->assertOk()
        ->assertSee(codigoOrden($this->ordenOtra))
        ->assertDontSee(codigoOrden($this->ordenVieja));
});

test('si ningún equipo coincide se muestra un aviso', function () {
    $this->actingAs($this->almacenista)
        ->get(route('consumos.index', ['serie' => 'NO-EXISTE-999']))
        ->assertOk()
        ->assertSee('Ninguna salida tiene un equipo con el serial');
});

test('el técnico solo encuentra sus propias salidas', function () {
    $this->ordenVieja->update(['numero_cedula' => $this->almacenista->numero_cedula]);

    $this->actingAs($this->tecnico)
        ->get(route('consumos.index', ['serie' => 'BUSQ-']))
        ->assertOk()
        ->assertSee(codigoOrden($this->ordenOtra))
        ->assertDontSee(codigoOrden($this->ordenVieja));
});
