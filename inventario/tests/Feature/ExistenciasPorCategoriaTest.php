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
    $this->categoria = Categoria::create(['nombre' => 'ZZ Routers de prueba']);
    $this->vacia = Categoria::create(['nombre' => 'ZZ Categoría vacía']);

    $base = [
        'nombre' => 'Router de prueba',
        'tipo' => 'unitario',
        'cantidad' => 1,
        'cantidad_disponible' => 1,
        'precio' => 0,
        'estado' => 'disponible',
        'condicion' => 'nuevo',
        'id_cat' => $this->categoria->id_cat,
        'id_almacen' => Almacen::firstOrFail()->id_almacen,
        'id_proveedor' => Proveedor::firstOrFail()->id_prov,
        'numero_cedula' => '0500000002',
    ];

    Producto::create($base + ['numero_serie' => 'EXC-001']);
    Producto::create($base + ['numero_serie' => 'EXC-002']);
    Producto::create(['numero_serie' => 'EXC-SALIO', 'estado' => 'consumido'] + $base);
    Producto::create(['numero_serie' => 'EXC-LOTE', 'tipo' => 'lote', 'cantidad' => 10, 'cantidad_disponible' => 4] + $base);
    Producto::create(['numero_serie' => 'EXC-CABLE', 'tipo' => 'lote', 'unidad' => 'metros', 'cantidad' => 300, 'cantidad_disponible' => 120] + $base);
});

test('cuenta lo que hay en bodega de cada categoría', function () {
    $categorias = $this->actingAs($this->almacenista)
        ->get(route('existencias.index'))
        ->assertOk()
        ->viewData('categorias')
        ->keyBy('id');

    // 2 equipos + 4 unidades del lote; el equipo que salió no cuenta; el cable va en metros
    expect($categorias[$this->categoria->id_cat])
        ->toMatchArray(['unidades' => 6, 'metros' => 120, 'equipos' => 2, 'lotes' => 2])
        ->and($categorias[$this->vacia->id_cat])
        ->toMatchArray(['unidades' => 0, 'metros' => 0]);
});

test('la página muestra las categorías con su stock y las vacías como sin stock', function () {
    $this->actingAs($this->almacenista)
        ->get(route('existencias.index'))
        ->assertOk()
        ->assertSee('Existencias por Categoría')
        ->assertSeeInOrder(['ZZ Routers de prueba', '6', 'unidades', '120'])
        ->assertSeeInOrder(['ZZ Categoría vacía', 'Sin stock']);
});

test('el menú lateral tiene la pestaña Existencias', function () {
    $this->actingAs($this->almacenista)
        ->get(route('productos.index'))
        ->assertSeeInOrder(['Inventario', 'Existencias', 'Salida de Equipos']);
});

test('un técnico no puede ver las existencias', function () {
    $this->actingAs(Usuario::findOrFail('0500000003'))
        ->get(route('existencias.index'))
        ->assertForbidden();
});
