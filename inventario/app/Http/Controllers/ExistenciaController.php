<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Producto;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Existencias en bodega por categoría: cuánto se tiene de cada cosa.
 */
class ExistenciaController extends Controller
{
    public function index(): View
    {
        $disponibles = Producto::with(['marca', 'modelo'])
            ->where('estado', 'disponible')
            ->get()
            ->groupBy('id_cat');

        $categorias = Categoria::orderBy('nombre')->get()
            ->map(function (Categoria $categoria) use ($disponibles) {
                $productos = $disponibles->get($categoria->id_cat, collect());

                return [
                    'id' => $categoria->id_cat,
                    'nombre' => $categoria->nombre,
                    ...$this->totales($productos),
                    'detalle' => $productos
                        ->groupBy(fn (Producto $p) => ($p->marca?->nombre ?? 'Sin marca').'|'.($p->modelo?->nombre ?? 'Sin modelo'))
                        ->map(function (Collection $grupo, string $clave) {
                            [$marca, $modelo] = explode('|', $clave, 2);

                            return ['marca' => $marca, 'modelo' => $modelo, ...$this->totales($grupo)];
                        })
                        ->sortByDesc('unidades')
                        ->values()
                        ->all(),
                ];
            })
            ->sortBy([['unidades', 'desc'], ['metros', 'desc'], ['nombre', 'asc']])
            ->values();

        $resumen = [
            'unidades' => $categorias->sum('unidades'),
            'metros' => $categorias->sum('metros'),
            'con_stock' => $categorias->filter(fn ($c) => $c['unidades'] > 0 || $c['metros'] > 0)->count(),
            'sin_stock' => $categorias->filter(fn ($c) => $c['unidades'] === 0 && $c['metros'] === 0)->count(),
        ];

        return view('existencias.index', compact('categorias', 'resumen'));
    }

    /**
     * Unidades en bodega (equipos + unidades de lotes) y metros de los lotes medidos en metros.
     *
     * @param  Collection<int, Producto>  $productos
     * @return array{unidades: int, metros: int, equipos: int, lotes: int}
     */
    private function totales(Collection $productos): array
    {
        [$enMetros, $enUnidades] = $productos->partition(fn (Producto $p) => $p->esMetros());

        return [
            'unidades' => (int) $enUnidades->sum(fn (Producto $p) => $p->tipo === 'lote' ? (int) $p->cantidad_disponible : 1),
            'metros' => (int) $enMetros->sum('cantidad_disponible'),
            'equipos' => $enUnidades->where('tipo', '!=', 'lote')->count(),
            'lotes' => $productos->where('tipo', 'lote')->count(),
        ];
    }
}
