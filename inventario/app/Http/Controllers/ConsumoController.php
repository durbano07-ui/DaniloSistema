<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreConsumoRequest;
use App\Models\Consumo;
use App\Models\OrdenSalida;
use App\Models\Producto;
use App\Models\Reporte;
use App\Models\Usuario;
use App\Support\DespachoService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConsumoController extends Controller
{
    /**
     * Muestra el historial de consumos y retiros técnicos.
     */
    public function index(Request $request): View
    {
        // Por defecto se muestran las órdenes de salida del día actual
        $fecha = $request->input('fecha', now()->toDateString());
        $serie = trim((string) $request->input('serie', ''));

        $query = OrdenSalida::with(['usuario', 'consumos.producto.categoria', 'consumos.notas.usuario'])
            ->withCount('consumos')
            ->withSum('consumos', 'cantidad')
            ->latest('id_orden');

        // Al buscar por serie se revisan las órdenes de todas las fechas
        if ($serie !== '') {
            $patron = '%'.addcslashes($serie, '%_\\').'%';
            $query->whereHas('consumos', fn ($q) => $q->where('numero_serie', 'like', $patron));
        } else {
            $query->whereDate('fecha', $fecha);
        }

        // Si es Técnico, filtra sus propias órdenes; el Almacenista y Administrador pueden ver todas
        if ($request->user()?->tieneRol('Tecnico')) {
            $query->where('numero_cedula', $request->user()->numero_cedula);
        }

        $ordenes = $query->paginate(15)->withQueryString();

        return view('consumos.index', compact('ordenes', 'fecha', 'serie'));
    }

    /**
     * Muestra el formulario para registrar un nuevo retiro o consumo técnico.
     */
    public function create(Request $request): View
    {
        $productosDisponibles = Producto::with(['categoria', 'marca', 'modelo', 'almacen', 'proveedor'])
            ->where('estado', 'disponible')
            ->orderBy('nombre')
            ->get();

        $tecnicos = Usuario::whereHas('rol', function ($q) {
            $q->where('nombre', 'Tecnico');
        })->where('estado', true)->orderBy('nombre')->get();

        $initialSerie = $request->query('serie', old('numero_serie', ''));

        return view('consumos.create', compact('productosDisponibles', 'tecnicos', 'initialSerie'));
    }

    /**
     * Registra el consumo técnico y actualiza el estado del producto a 'consumido'.
     * Soporta tanto salidas individuales como pedidos de múltiples productos acumulados en tabla.
     */
    public function store(StoreConsumoRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        // Normalizar a una lista de items
        $items = [];
        if (! empty($validated['items']) && is_array($validated['items'])) {
            $items = $validated['items'];
        } elseif (! empty($validated['numero_serie'])) {
            $items[] = [
                'numero_serie' => $validated['numero_serie'],
                'cantidad' => max(1, (int) ($validated['cantidad'] ?? 1)),
            ];
        }

        if (empty($items)) {
            return back()->withErrors(['items' => 'Debes agregar al menos un equipo a la salida.'])->withInput();
        }

        // Si es Técnico se auto-asigna; si es Almacenista/Admin y especificó cédula de técnico, se asigna a ese técnico
        $cedulaResponsable = ($request->user()->tieneRol('Tecnico'))
            ? $request->user()->numero_cedula
            : ($validated['numero_cedula'] ?? $request->user()->numero_cedula);

        [, $consumosCreados] = DespachoService::registrar(
            ['tipo' => 'normal', 'fecha' => $validated['fecha'], 'motivo' => $validated['motivo']],
            $items,
            $cedulaResponsable,
            $request->user()->numero_cedula,
        );

        if (count($consumosCreados) === 1) {
            $consumo = $consumosCreados[0];
            $detalleCant = ($consumo->cantidad > 1) ? "({$consumo->cantidad} unidades)" : '';

            return redirect()->route('consumos.show', $consumo)
                ->with('status', '¡Salida registrada exitosamente! Se generó el comprobante #CNS-'.str_pad($consumo->id_consumo, 4, '0', STR_PAD_LEFT)." para {$consumo->numero_serie} {$detalleCant}.");
        }

        $totalItems = count($consumosCreados);
        $totalUnidades = array_sum(array_map(fn ($c) => $c->cantidad, $consumosCreados));

        return redirect()->route('consumos.index', ['fecha' => $validated['fecha']])
            ->with('status', "¡Salida de pedido registrada exitosamente! Se procesaron {$totalItems} equipos en la orden ({$totalUnidades} unidades despachadas).");
    }

    /**
     * Muestra la nota/comprobante de consumo técnico.
     */
    public function show(Consumo $consumo): View
    {
        $consumo->load(['producto.categoria', 'producto.almacen', 'usuario.rol', 'orden']);
        $tecnicos = $this->tecnicosActivos();

        return view('consumos.show', compact('consumo', 'tecnicos'));
    }

    /**
     * Muestra el comprobante de una orden de salida con todos sus equipos.
     */
    public function orden(Request $request, OrdenSalida $orden): View|RedirectResponse
    {
        if ($orden->esFactura()) {
            return redirect()->route('consumos.acta', $orden);
        }

        // Un Técnico solo puede ver los comprobantes de sus propias órdenes
        if ($request->user()->tieneRol('Tecnico') && $orden->numero_cedula !== $request->user()->numero_cedula) {
            abort(403);
        }

        $orden->load(['usuario', 'consumos.producto.categoria', 'consumos.producto.almacen']);
        $tecnicos = $this->tecnicosActivos();
        $consumo = $orden->consumos->first();

        return view('consumos.orden', compact('orden', 'tecnicos', 'consumo'));
    }

    /**
     * Corrige el técnico asignado a una salida: se cambia en la orden y en todos sus equipos,
     * y se deja una nota en cada equipo con el cambio realizado.
     */
    public function cambiarTecnico(Request $request, Consumo $consumo): RedirectResponse
    {
        $validated = $request->validate([
            'numero_cedula' => ['required', 'string', 'exists:usuarios,numero_cedula'],
            'motivo_cambio' => ['nullable', 'string', 'max:255'],
        ], [
            'numero_cedula.required' => 'Selecciona el técnico correcto.',
        ]);

        $orden = $consumo->orden;
        if ($orden?->esFactura()) {
            return back()->with('error', 'Las salidas con acta de entrega no tienen técnico asignado.');
        }

        $nuevo = $this->tecnicosActivos()->firstWhere('numero_cedula', $validated['numero_cedula']);
        if (! $nuevo) {
            return back()->withErrors(['numero_cedula' => 'El usuario seleccionado no es un técnico activo.']);
        }

        $anterior = $consumo->usuario;
        if ($anterior?->numero_cedula === $nuevo->numero_cedula) {
            return back()->withErrors(['numero_cedula' => 'La salida ya está asignada a ese técnico.']);
        }

        $consumos = $orden ? $orden->consumos : collect([$consumo]);
        $texto = 'Técnico cambiado de '.($anterior?->nombre ?? $consumo->numero_cedula).' a '.$nuevo->nombre
            .' por '.$request->user()->nombre.'.'
            .(filled($validated['motivo_cambio'] ?? null) ? ' Motivo: '.trim($validated['motivo_cambio']) : '');

        DB::transaction(function () use ($orden, $consumos, $nuevo, $texto, $request) {
            $orden?->update(['numero_cedula' => $nuevo->numero_cedula]);

            foreach ($consumos as $item) {
                $item->update(['numero_cedula' => $nuevo->numero_cedula]);
                $item->notas()->create([
                    'numero_cedula' => $request->user()->numero_cedula,
                    'texto' => $texto,
                ]);
            }
        });

        return back()->with('success', "La salida ahora está asignada a {$nuevo->nombre}.");
    }

    /**
     * Formulario para corregir los datos de una salida: fecha, técnico, motivo y cantidades de los lotes.
     */
    public function editarOrden(OrdenSalida $orden): View|RedirectResponse
    {
        if ($orden->esFactura()) {
            return redirect()->route('consumos.acta', $orden)
                ->with('error', 'Las salidas con acta de entrega no se editan desde aquí.');
        }

        $orden->load(['usuario', 'consumos.producto']);
        $tecnicos = $this->tecnicosActivos();

        return view('consumos.editar-orden', compact('orden', 'tecnicos'));
    }

    /**
     * Guarda la corrección de una salida. Ajusta el stock de los lotes cuya cantidad cambió
     * y deja en cada equipo una nota con lo que se modificó.
     */
    public function actualizarOrden(Request $request, OrdenSalida $orden): RedirectResponse
    {
        if ($orden->esFactura()) {
            abort(404);
        }

        $validated = $request->validate([
            'fecha' => ['required', 'date'],
            'motivo' => ['required', 'string', 'max:255'],
            'numero_cedula' => ['required', 'string', 'exists:usuarios,numero_cedula'],
            'cantidades' => ['nullable', 'array'],
            'cantidades.*' => ['required', 'integer', 'min:1'],
        ], [
            'motivo.required' => 'Escribe el motivo, la orden de trabajo o el cliente destino.',
            'numero_cedula.required' => 'Selecciona el técnico que recibe los equipos.',
            'cantidades.*.min' => 'La cantidad debe ser al menos 1. Para quitar un equipo, anúlalo desde el detalle de la salida.',
        ]);

        $nuevoTecnico = $this->tecnicosActivos()->firstWhere('numero_cedula', $validated['numero_cedula']);
        if (! $nuevoTecnico) {
            return back()->withErrors(['numero_cedula' => 'El usuario seleccionado no es un técnico activo.'])->withInput();
        }

        $orden->load(['usuario', 'consumos.producto']);
        $editor = $request->user();
        $fechaNueva = Carbon::parse($validated['fecha'])->toDateString();
        $motivoNuevo = trim($validated['motivo']);

        // Cambios generales de la orden (aplican a todos sus equipos)
        $cambiosGenerales = [];
        if (Carbon::parse($orden->fecha)->toDateString() !== $fechaNueva) {
            $cambiosGenerales[] = 'fecha '.Carbon::parse($orden->fecha)->format('d/m/Y').' → '.Carbon::parse($fechaNueva)->format('d/m/Y');
        }
        if (trim((string) $orden->motivo) !== $motivoNuevo) {
            $cambiosGenerales[] = "motivo «{$orden->motivo}» → «{$motivoNuevo}»";
        }
        if ($orden->numero_cedula !== $nuevoTecnico->numero_cedula) {
            $cambiosGenerales[] = 'técnico '.($orden->usuario?->nombre ?? $orden->numero_cedula).' → '.$nuevoTecnico->nombre;
        }

        $cambiosCantidad = 0;

        DB::transaction(function () use ($orden, $validated, $fechaNueva, $motivoNuevo, $nuevoTecnico, $cambiosGenerales, $editor, &$cambiosCantidad) {
            $orden->update([
                'fecha' => $fechaNueva,
                'motivo' => $motivoNuevo,
                'numero_cedula' => $nuevoTecnico->numero_cedula,
            ]);

            foreach ($orden->consumos as $consumo) {
                $cambios = $cambiosGenerales;
                $datos = [
                    'fecha' => $fechaNueva,
                    'motivo' => $motivoNuevo,
                    'numero_cedula' => $nuevoTecnico->numero_cedula,
                ];

                $producto = $consumo->producto
                    ? Producto::whereKey($consumo->producto->numero_serie)->lockForUpdate()->first()
                    : null;
                $nuevaCantidad = $validated['cantidades'][$consumo->id_consumo] ?? null;

                // Solo los lotes tienen cantidad editable; el stock se ajusta con la diferencia
                if ($producto?->tipo === 'lote' && $nuevaCantidad !== null && (int) $nuevaCantidad !== (int) $consumo->cantidad) {
                    $diferencia = (int) $nuevaCantidad - (int) $consumo->cantidad;

                    if ($diferencia > (int) $producto->cantidad_disponible) {
                        throw ValidationException::withMessages([
                            "cantidades.{$consumo->id_consumo}" => "Del lote {$producto->nombre} solo quedan {$producto->cantidad_disponible} disponibles en bodega (máximo ".((int) $consumo->cantidad + (int) $producto->cantidad_disponible).' en esta salida).',
                        ]);
                    }

                    $disponible = (int) $producto->cantidad_disponible - $diferencia;
                    $producto->update([
                        'cantidad_disponible' => $disponible,
                        'estado' => $disponible > 0 ? 'disponible' : 'consumido',
                    ]);

                    $unidad = $producto->esMetros() ? ' m' : '';
                    $cambios[] = "cantidad {$consumo->cantidad}{$unidad} → {$nuevaCantidad}{$unidad}";
                    $datos['cantidad'] = (int) $nuevaCantidad;
                    $cambiosCantidad++;
                }

                $consumo->update($datos);

                if ($cambios !== []) {
                    $consumo->notas()->create([
                        'numero_cedula' => $editor->numero_cedula,
                        'texto' => 'Salida editada por '.$editor->nombre.': '.implode('; ', $cambios).'.',
                    ]);
                }
            }
        });

        if ($cambiosGenerales === [] && $cambiosCantidad === 0) {
            return redirect()->route('consumos.orden', $orden)->with('success', 'No había cambios que guardar.');
        }

        return redirect()->route('consumos.orden', $orden)->with('success', 'Salida actualizada. Los cambios quedaron registrados en las notas de cada equipo.');
    }

    /**
     * @return Collection<int, Usuario>
     */
    private function tecnicosActivos()
    {
        return Usuario::whereHas('rol', fn ($q) => $q->where('nombre', 'Tecnico'))
            ->where('estado', true)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Anula o revierte un consumo en caso de error, regresando el producto a 'disponible'.
     */
    public function destroy(Consumo $consumo): RedirectResponse
    {
        $this->authorize('registrar-consumo');

        DB::transaction(function () use ($consumo) {
            $producto = $consumo->producto;
            if ($producto) {
                if ($producto->tipo === 'lote') {
                    $cantRevertir = (int) ($consumo->cantidad ?? 1);
                    $producto->update([
                        'cantidad_disponible' => $producto->cantidad_disponible + $cantRevertir,
                        'estado' => 'disponible',
                    ]);
                } elseif ($producto->estado === 'consumido') {
                    $producto->update(['estado' => 'disponible']);
                }
            }

            // Quita el equipo de los reportes generados; si un reporte queda vacío, se elimina
            $reportes = $consumo->reportes()->get();
            $consumo->reportes()->detach();
            foreach ($reportes as $reporte) {
                if (! DB::table('reportables')->where('id_reporte', $reporte->id_reporte)->exists()) {
                    $reporte->delete();
                }
            }

            $orden = $consumo->orden;
            $consumo->delete();

            // Si la orden queda sin equipos, se elimina
            if ($orden && ! $orden->consumos()->exists()) {
                $orden->delete();
            }
        });

        return redirect()->route('consumos.index', ['fecha' => Carbon::parse($consumo->fecha)->toDateString()])
            ->with('status', "Consumo anulado. El stock de {$consumo->numero_serie} ha sido restaurado en bodega.");
    }
}
