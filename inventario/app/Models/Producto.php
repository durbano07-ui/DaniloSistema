<?php

namespace App\Models;

use App\Observers\ProductoObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy(ProductoObserver::class)]
class Producto extends Model
{
    protected $table = 'productos';

    protected $primaryKey = 'numero_serie';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'numero_serie', 'nombre', 'precio', 'url_img', 'estado', 'condicion',
        'numero_cedula', 'id_proveedor', 'id_cat', 'id_marca', 'id_modelo', 'id_almacen',
        'tipo', 'cantidad', 'cantidad_disponible', 'unidad',
    ];

    public function esMetros(): bool
    {
        return $this->tipo === 'lote' && $this->unidad === 'metros';
    }

    /**
     * Estado de ubicación para el inventario: si sigue en bodega, si salió o si está fuera de servicio.
     *
     * @return array{clave: string, etiqueta: string}
     */
    public function estadoUbicacion(): array
    {
        if ($this->estado === 'averiado') {
            return ['clave' => 'averiado', 'etiqueta' => 'Averiado'];
        }

        if ($this->estado === 'en_reparacion') {
            return ['clave' => 'reparacion', 'etiqueta' => 'En reparación'];
        }

        if ($this->tipo === 'lote') {
            if ($this->estado === 'consumido' || (int) $this->cantidad_disponible <= 0) {
                return ['clave' => 'salio', 'etiqueta' => 'Salió todo el lote'];
            }

            if ((int) $this->cantidad_disponible < (int) $this->cantidad) {
                return ['clave' => 'parcial', 'etiqueta' => 'En bodega (salida parcial)'];
            }

            return ['clave' => 'bodega', 'etiqueta' => 'En bodega'];
        }

        return $this->estado === 'consumido'
            ? ['clave' => 'salio', 'etiqueta' => 'Salió de bodega']
            : ['clave' => 'bodega', 'etiqueta' => 'En bodega'];
    }

    /**
     * Cantidad con su unidad de medida: "25 m", "1 unidad", "3 unidades".
     */
    public static function formatearCantidad(int $cantidad, ?string $unidad = 'unidades'): string
    {
        if ($unidad === 'metros') {
            return "{$cantidad} m";
        }

        return $cantidad.' '.($cantidad === 1 ? 'unidad' : 'unidades');
    }

    public function marca()
    {
        return $this->belongsTo(Marca::class, 'id_marca', 'id_marca');
    }

    public function modelo()
    {
        return $this->belongsTo(Modelo::class, 'id_modelo', 'id_modelo');
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'numero_cedula', 'numero_cedula');
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'id_proveedor', 'id_prov');
    }

    public function categoria()
    {
        return $this->belongsTo(Categoria::class, 'id_cat', 'id_cat');
    }

    public function almacen()
    {
        return $this->belongsTo(Almacen::class, 'id_almacen', 'id_almacen');
    }

    public function consumos()
    {
        return $this->hasMany(Consumo::class, 'numero_serie', 'numero_serie');
    }

    /**
     * Última salida registrada del producto.
     */
    public function ultimoConsumo(): HasOne
    {
        return $this->hasOne(Consumo::class, 'numero_serie', 'numero_serie')->latestOfMany('id_consumo');
    }

    /**
     * Notas de seguimiento de todas las salidas del producto.
     */
    public function notas(): HasManyThrough
    {
        return $this->hasManyThrough(NotaConsumo::class, Consumo::class, 'numero_serie', 'id_consumo', 'numero_serie', 'id_consumo')
            ->latest('notas_consumo.id_nota');
    }

    /**
     * Seriales generados para cada unidad cuando el producto es un lote.
     */
    public function seriales()
    {
        return $this->hasMany(SerialUnidad::class, 'numero_serie', 'numero_serie')->orderBy('id_serial');
    }

    public function reportes()
    {
        return $this->morphToMany(Reporte::class, 'reportable', 'reportables', 'reportable_id', 'id_reporte');
    }
}
