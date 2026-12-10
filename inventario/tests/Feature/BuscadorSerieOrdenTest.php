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
});

function despacharEquiposDePrueba(Usuario $almacenista, array $series): void
{
    foreach ($series as $serie) {
        Producto::create([
            'numero_serie' => $serie,
            'nombre' => 'Router Ruijie RG-EW3000GX',
            'tipo' => 'unitario',
            'cantidad' => 1,
            'cantidad_disponible' => 1,
            'precio' => 0,
            'estado' => 'disponible',
            'condicion' => 'nuevo',
            'id_cat' => Categoria::firstOrFail()->id_cat,
            'id_almacen' => Almacen::firstOrFail()->id_almacen,
            'id_proveedor' => Proveedor::firstOrFail()->id_prov,
            'numero_cedula' => $almacenista->numero_cedula,
        ]);
    }

    test()->actingAs($almacenista)->post(route('consumos.store'), [
        'items' => collect($series)->map(fn ($serie) => ['numero_serie' => $serie, 'cantidad' => 1])->all(),
        'fecha' => '2020-01-15',
        'motivo' => 'Instalación',
        'numero_cedula' => '0500000003',
    ]);
}

test('el detalle de una orden con varios equipos incluye el buscador por serie', function () {
    despacharEquiposDePrueba($this->almacenista, ['G1V051V839689', 'G1V051V106123']);

    $this->actingAs($this->almacenista)
        ->get(route('consumos.index', ['fecha' => '2020-01-15']))
        ->assertOk()
        ->assertSee('Buscar por serie o escanear...')
        ->assertSee('coincide(', false)
        ->assertSee('G1V051V106123');
});

test('una orden de un solo equipo no muestra el buscador', function () {
    despacharEquiposDePrueba($this->almacenista, ['G1V051V000001']);

    $this->actingAs($this->almacenista)
        ->get(route('consumos.index', ['fecha' => '2020-01-15']))
        ->assertOk()
        ->assertDontSee('Buscar por serie o escanear...');
});
