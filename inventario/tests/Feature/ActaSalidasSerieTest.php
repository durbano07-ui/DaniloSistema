<?php

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Usuario;
use App\Support\ReporteExport;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    if (! Usuario::where('numero_cedula', '0500000003')->exists()) {
        $this->seed();
    }

    $this->almacenista = Usuario::findOrFail('0500000002');

    Producto::create([
        'numero_serie' => 'ACTA-SN-0001',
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
        'numero_cedula' => $this->almacenista->numero_cedula,
    ]);

    $this->actingAs($this->almacenista)->post(route('consumos.store'), [
        'numero_serie' => 'ACTA-SN-0001',
        'fecha' => '2026-12-07',
        'motivo' => 'Instalación',
        'numero_cedula' => '0500000003',
    ]);

    $this->rango = ['desde' => '2026-12-07', 'hasta' => '2026-12-07'];
});

test('el visor del acta de entrega muestra la columna Serie con el serial del equipo', function () {
    $this->actingAs($this->almacenista)
        ->get(route('reportes.salidas.excel', $this->rango))
        ->assertOk()
        ->assertSeeInOrder(['Descripción', 'Serie', 'Cant.'])
        ->assertSeeInOrder(['Router Ruijie RG-EW3000GX', 'ACTA-SN-0001']);
});

test('el excel del acta de entrega incluye la serie junto a la descripción', function () {
    $respuesta = $this->actingAs($this->almacenista)
        ->get(route('reportes.salidas.excel.descargar', $this->rango))
        ->assertOk();

    $archivo = tempnam(sys_get_temp_dir(), 'acta').'.xlsx';
    file_put_contents($archivo, $respuesta->streamedContent());
    $hoja = IOFactory::load($archivo)->getActiveSheet();
    unlink($archivo);

    $fila = collect(range(6, $hoja->getHighestRow()))
        ->first(fn ($n) => $hoja->getCell("D{$n}")->getValue() === 'ACTA-SN-0001');

    expect($hoja->getCell('C5')->getValue())->toBe('Descripción')
        ->and($hoja->getCell('D5')->getValue())->toBe('Serie')
        ->and($hoja->getCell('E5')->getValue())->toBe('Cant.')
        ->and($fila)->not->toBeNull()
        ->and($hoja->getCell("C{$fila}")->getValue())->toBe('Router Ruijie RG-EW3000GX');
});

test('el pdf del acta de entrega se genera con la columna Serie', function () {
    $this->actingAs($this->almacenista)
        ->get(route('reportes.salidas.pdf.archivo', $this->rango))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect(view('reportes.acta-salidas-pdf', [
        'filas' => ReporteExport::actaSalidas('2026-12-07', '2026-12-07'),
        'encabezado' => ReporteExport::ENCABEZADO_ACTA_SALIDAS,
    ])->render())->toContain('<th style="width: 9%;">Serie</th>')->toContain('ACTA-SN-0001');
});
