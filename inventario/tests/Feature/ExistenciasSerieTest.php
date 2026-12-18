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

    $base = [
        'nombre' => 'LHG 5 Existencias',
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
    ];

    Producto::create($base + ['numero_serie' => 'EXI-SN-0001']);
    Producto::create($base + ['numero_serie' => 'EXI-SN-0002']);
    Producto::create(['numero_serie' => 'EXI-LOTE-01', 'tipo' => 'lote', 'cantidad' => 20, 'cantidad_disponible' => 7] + $base);
    Producto::create(['numero_serie' => 'EXI-SALIO-01', 'estado' => 'consumido'] + $base);
});

test('las existencias tienen una fila por equipo con su serie y su stock', function () {
    $filas = ReporteExport::existenciasActuales()->keyBy(1);

    expect(ReporteExport::COLUMNAS_EXISTENCIAS[1])->toBe('Serie')
        ->and($filas['EXI-SN-0001'][ReporteExport::INDICE_STOCK_EXISTENCIAS])->toBe(1)
        ->and($filas['EXI-SN-0002'][ReporteExport::INDICE_STOCK_EXISTENCIAS])->toBe(1)
        ->and($filas['EXI-LOTE-01'][ReporteExport::INDICE_STOCK_EXISTENCIAS])->toBe(7)
        ->and($filas->has('EXI-SALIO-01'))->toBeFalse();
});

test('el visor de existencias muestra la columna Serie', function () {
    $this->actingAs($this->almacenista)
        ->get(route('reportes.existencias.excel'))
        ->assertOk()
        ->assertSeeInOrder(['Descripción / Equipo', 'Serie', 'Categoría'])
        ->assertSee('EXI-SN-0001')
        ->assertSee('EXI-LOTE-01');
});

test('el excel de existencias incluye la serie y el total correcto', function () {
    $respuesta = $this->actingAs($this->almacenista)
        ->get(route('reportes.existencias.excel.descargar'))
        ->assertOk();

    $archivo = tempnam(sys_get_temp_dir(), 'exi').'.xlsx';
    file_put_contents($archivo, $respuesta->streamedContent());
    $hoja = IOFactory::load($archivo)->getActiveSheet();
    unlink($archivo);

    $ultima = $hoja->getHighestRow();
    $series = collect(range(5, $ultima - 1))->map(fn ($n) => $hoja->getCell("B{$n}")->getValue());

    expect($hoja->getCell('B4')->getValue())->toBe('Serie')
        ->and($hoja->getCell('G4')->getValue())->toBe('Stock en Bodega')
        ->and($series)->toContain('EXI-SN-0001', 'EXI-LOTE-01')
        ->and($hoja->getCell("A{$ultima}")->getValue())->toBe('Total en stock')
        ->and((int) $hoja->getCell("G{$ultima}")->getValue())->toBe(ReporteExport::existenciasActuales()->sum(ReporteExport::INDICE_STOCK_EXISTENCIAS));
});

test('el pdf de existencias se genera con la columna Serie', function () {
    $this->actingAs($this->almacenista)
        ->get(route('reportes.existencias.pdf.archivo'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});
