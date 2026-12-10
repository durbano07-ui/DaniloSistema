<?php

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Consumo;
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

    foreach (['CT-001', 'CT-002'] as $serie) {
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
    }

    $this->actingAs($this->almacenista)->post(route('consumos.store'), [
        'items' => [
            ['numero_serie' => 'CT-001', 'cantidad' => 1],
            ['numero_serie' => 'CT-002', 'cantidad' => 1],
        ],
        'fecha' => '2026-12-08',
        'motivo' => 'Instalación cliente',
        'numero_cedula' => $this->tecnico->numero_cedula,
    ]);

    $this->consumo = Consumo::where('numero_serie', 'CT-001')->firstOrFail();
});

test('el almacenista cambia el técnico de toda la orden y queda una nota', function () {
    $this->actingAs($this->almacenista)
        ->from(route('consumos.orden', $this->consumo->id_orden))
        ->patch(route('consumos.cambiar-tecnico', $this->consumo), [
            'numero_cedula' => $this->otroTecnico->numero_cedula,
            'motivo_cambio' => 'Se registró al técnico equivocado',
        ])
        ->assertRedirect(route('consumos.orden', $this->consumo->id_orden))
        ->assertSessionHas('success', 'La salida ahora está asignada a Ana Tecnica.');

    $orden = $this->consumo->orden->fresh();
    expect($orden->numero_cedula)->toBe('0500000099')
        ->and($orden->consumos->pluck('numero_cedula')->unique()->all())->toBe(['0500000099'])
        ->and($orden->consumos)->toHaveCount(2);

    expect($this->consumo->notas()->first()->texto)
        ->toBe('Técnico cambiado de Carlos Tecnico a Ana Tecnica por '.$this->almacenista->nombre.'. Motivo: Se registró al técnico equivocado');
});

test('solo se puede asignar a un técnico activo', function () {
    $this->actingAs($this->almacenista)
        ->patch(route('consumos.cambiar-tecnico', $this->consumo), ['numero_cedula' => $this->almacenista->numero_cedula])
        ->assertSessionHasErrors('numero_cedula');

    expect($this->consumo->fresh()->numero_cedula)->toBe('0500000003');
});

test('un técnico no puede cambiar el técnico de una salida', function () {
    $this->actingAs($this->tecnico)
        ->patch(route('consumos.cambiar-tecnico', $this->consumo), ['numero_cedula' => $this->otroTecnico->numero_cedula])
        ->assertForbidden();
});

test('el comprobante muestra la opción de cambiar técnico al almacenista', function () {
    $this->actingAs($this->almacenista)
        ->get(route('consumos.orden', $this->consumo->id_orden))
        ->assertOk()
        ->assertSee('Cambiar técnico')
        ->assertSee('Ana Tecnica');

    $this->actingAs($this->almacenista)
        ->get(route('consumos.show', $this->consumo))
        ->assertOk()
        ->assertSee('Cambiar técnico');
});
