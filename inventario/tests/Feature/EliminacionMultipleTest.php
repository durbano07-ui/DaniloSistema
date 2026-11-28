<?php

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Usuario;

beforeEach(function () {
    if (! Usuario::where('numero_cedula', '0500000003')->exists()) {
        $this->seed();
    }

    $this->almacenista = Usuario::findOrFail('0500000002');
    $this->tecnico = Usuario::findOrFail('0500000003');
    $this->categoria = Categoria::firstOrFail();
});

function crearEquipoParaEliminar(string $serie): Producto
{
    return Producto::create([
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
        'numero_cedula' => '0500000002',
    ]);
}

test('elimina varios equipos a la vez y descuenta el stock', function () {
    crearEquipoParaEliminar('DEL-001');
    crearEquipoParaEliminar('DEL-002');
    crearEquipoParaEliminar('DEL-003');
    $stockAntes = $this->categoria->fresh()->stock;

    $this->actingAs($this->almacenista)
        ->delete(route('productos.destroy-multiple'), ['series' => ['DEL-001', 'DEL-002']])
        ->assertRedirect(route('productos.index'))
        ->assertSessionHas('status', 'Se eliminaron 2 equipos del inventario.');

    expect(Producto::whereIn('numero_serie', ['DEL-001', 'DEL-002'])->exists())->toBeFalse()
        ->and(Producto::whereKey('DEL-003')->exists())->toBeTrue()
        ->and($this->categoria->fresh()->stock)->toBe($stockAntes - 2);
});

test('no elimina los equipos con consumos registrados y avisa cuáles son', function () {
    crearEquipoParaEliminar('DEL-LIBRE');
    crearEquipoParaEliminar('DEL-USADO');

    $this->actingAs($this->almacenista)->post(route('consumos.store'), [
        'numero_serie' => 'DEL-USADO',
        'fecha' => '2026-11-27',
        'motivo' => 'Instalación cliente',
        'numero_cedula' => $this->tecnico->numero_cedula,
    ]);

    $this->actingAs($this->almacenista)
        ->delete(route('productos.destroy-multiple'), ['series' => ['DEL-LIBRE', 'DEL-USADO']])
        ->assertSessionHas('status', 'Se eliminó 1 equipo del inventario.')
        ->assertSessionHas('error', 'No se eliminaron 1 equipo(s) porque tienen consumos técnicos registrados: DEL-USADO.');

    expect(Producto::whereKey('DEL-LIBRE')->exists())->toBeFalse()
        ->and(Producto::whereKey('DEL-USADO')->exists())->toBeTrue();
});

test('exige seleccionar al menos un equipo', function () {
    $this->actingAs($this->almacenista)
        ->delete(route('productos.destroy-multiple'), ['series' => []])
        ->assertSessionHasErrors('series');
});

test('un técnico no puede eliminar equipos', function () {
    crearEquipoParaEliminar('DEL-TEC');

    $this->actingAs($this->tecnico)
        ->delete(route('productos.destroy-multiple'), ['series' => ['DEL-TEC']])
        ->assertForbidden();

    expect(Producto::whereKey('DEL-TEC')->exists())->toBeTrue();
});

test('la tabla del inventario muestra la selección múltiple', function () {
    crearEquipoParaEliminar('DEL-VISTA');

    $this->actingAs($this->almacenista)
        ->get(route('productos.index', ['buscar' => 'DEL-VISTA']))
        ->assertOk()
        ->assertSee('Eliminar seleccionados')
        ->assertSee('aria-label="Seleccionar DEL-VISTA"', false);
});
