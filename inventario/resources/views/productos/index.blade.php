<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-ink-950 tracking-tight">Gestión de Inventario</h1>
    </x-slot>

    <div class="space-y-6"
         x-data="{
             // Selección múltiple para eliminar (se conserva al cambiar de página o de filtro)
             seleccionados: [],
             seriesPagina: @js($productos->pluck('numero_serie')->values()),
             claveSeleccion: 'inventario.seleccionEliminar',
             init() {
                 try {
                     const guardados = JSON.parse(sessionStorage.getItem(this.claveSeleccion) || '[]');
                     if (Array.isArray(guardados)) this.seleccionados = guardados;
                 } catch (e) {}
                 this.$watch('seleccionados', (valor) => {
                     try {
                         sessionStorage.setItem(this.claveSeleccion, JSON.stringify(valor));
                     } catch (e) {}
                 });
             },
             get todosSeleccionados() {
                 return this.seriesPagina.length > 0 && this.seriesPagina.every(s => this.seleccionados.includes(s));
             },
             get seleccionadosOtrasPaginas() {
                 return this.seleccionados.filter(s => !this.seriesPagina.includes(s)).length;
             },
             alternarTodos() {
                 if (this.todosSeleccionados) {
                     this.seleccionados = this.seleccionados.filter(s => !this.seriesPagina.includes(s));
                 } else {
                     this.seleccionados = [...new Set([...this.seleccionados, ...this.seriesPagina])];
                 }
             },
             limpiarSeleccion() {
                 this.seleccionados = [];
             },
             confirmarEliminacionMultiple(e) {
                 const n = this.seleccionados.length;
                 const otras = this.seleccionadosOtrasPaginas;
                 const aviso = otras > 0 ? ` (${otras} de otras páginas)` : '';
                 if (!confirm(`¿Eliminar ${n} ${n === 1 ? 'equipo' : 'equipos'}${aviso} del inventario? Esta acción no se puede deshacer. Los equipos con consumos técnicos registrados no se eliminarán.`)) {
                     e.preventDefault();
                     return;
                 }
                 try {
                     sessionStorage.removeItem(this.claveSeleccion);
                 } catch (err) {}
             },

             labelModalOpen: false,
             activeLabel: { serie: '', nombre: '', categoria: '', almacen: '', tipo: 'unitario', cantidad: 1, unidad: 'unidades' },
             showLabel(serie, nombre, categoria, almacen, tipo = 'unitario', cantidad = 1, unidad = 'unidades') {
                 this.activeLabel = { serie, nombre, categoria, almacen, tipo, cantidad, unidad };
                 this.labelModalOpen = true;
                 this.unidades = { cargando: false, generando: false, lista: [], error: '' };
                 if (tipo === 'lote' && unidad !== 'metros') {
                     this.cargarUnidades();
                 }
                 this.$nextTick(() => {
                     if (window.JsBarcode && this.$refs.printLabelSvg) {
                         window.JsBarcode(this.$refs.printLabelSvg, serie, {
                             format: 'CODE128',
                             lineColor: '#0A0A0A',
                             width: 2,
                             height: 50,
                             displayValue: false,
                             margin: 12
                         });
                     }
                 });
             },
             printLabel() {
                 window.imprimirPOS(this.$refs.zonaEtiqueta);
             },

             // Códigos por unidad de un lote (se guardan en la BD y se vuelven a ver desde aquí)
             unidades: { cargando: false, generando: false, lista: [], error: '' },
             get admiteUnidades() {
                 return this.activeLabel.tipo === 'lote' && this.activeLabel.unidad !== 'metros';
             },
             get unidadesFaltantes() {
                 return Math.max(0, this.activeLabel.cantidad - this.unidades.lista.length);
             },
             urlUnidades() {
                 return '{{ url('productos') }}/' + encodeURIComponent(this.activeLabel.serie) + '/seriales';
             },
             async cargarUnidades() {
                 const serie = this.activeLabel.serie;
                 this.unidades.cargando = true;
                 try {
                     const res = await fetch(this.urlUnidades(), { headers: { 'Accept': 'application/json' } });
                     const data = await res.json();
                     if (serie !== this.activeLabel.serie) return;
                     this.unidades.lista = data.seriales || [];
                     this.dibujarUnidades();
                 } catch (e) {
                     this.unidades.error = 'No se pudieron cargar los códigos por unidad.';
                 } finally {
                     this.unidades.cargando = false;
                 }
             },
             async generarUnidades() {
                 this.unidades.generando = true;
                 this.unidades.error = '';
                 try {
                     const res = await fetch(this.urlUnidades(), {
                         method: 'POST',
                         headers: {
                             'Accept': 'application/json',
                             'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').getAttribute('content')
                         }
                     });
                     const data = await res.json();
                     if (!res.ok) {
                         this.unidades.error = data.mensaje || 'No se pudieron generar los códigos.';
                         return;
                     }
                     this.unidades.lista = data.seriales || [];
                     this.dibujarUnidades();
                 } catch (e) {
                     this.unidades.error = 'Error de conexión con el servidor.';
                 } finally {
                     this.unidades.generando = false;
                 }
             },
             dibujarUnidades() {
                 this.$nextTick(() => {
                     if (!window.JsBarcode || !this.$refs.unidadesGrid) return;
                     this.$refs.unidadesGrid.querySelectorAll('svg[data-barcode]').forEach((svg) => {
                         try {
                             window.JsBarcode(svg, svg.dataset.barcode, {
                                 format: 'CODE128', lineColor: '#0A0A0A', textColor: '#0A0A0A',
                                 width: 2, height: 40, displayValue: false, margin: 10
                             });
                         } catch (e) {}
                     });
                 });
             }
         }">

        <!-- Controls: Filters and Action Buttons -->
        <div class="flex items-start md:items-center justify-between gap-3">
            <form method="GET" action="{{ route('productos.index') }}" class="flex flex-1 min-w-0 flex-wrap items-center gap-2 sm:gap-3">
                <!-- Search Box -->
                <div class="relative flex-1 basis-full sm:basis-auto sm:flex-none">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-ink-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <input type="text"
                           name="buscar"
                           value="{{ request('buscar') }}"
                           placeholder="Buscar serie o nombre..."
                           autocomplete="off"
                           @input.debounce.500ms="$el.form.submit()"
                           @keydown.enter.prevent="$el.form.submit()"
                           x-init="if ($el.value) { $el.focus(); $el.setSelectionRange($el.value.length, $el.value.length); }"
                           class="pl-9 pr-3 py-2 rounded-xl bg-white border border-ink-200 text-ink-900 text-xs focus:ring-2 focus:ring-brand-600/20 focus:border-brand-600 shadow-xs w-full sm:w-56 placeholder-ink-400" />
                </div>

                <!-- Filtro Único por Categorías -->
                <div class="relative" x-data="{ open: false }">
                    <input type="hidden" name="categoria" id="categoria-input" value="{{ request('categoria') }}">
                    <button type="button"
                            @click="open = !open"
                            @click.outside="open = false"
                            class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-brand-200 text-xs font-semibold {{ request('categoria') ? 'text-brand-600 border-brand-200 bg-brand-50' : 'text-ink-900' }} shadow-xs hover:border-brand-600 transition-all">
                        <svg class="w-4 h-4 {{ request('categoria') ? 'text-brand-600' : 'text-ink-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                        </svg>
                        <span>
                            @if(request('categoria'))
                                Categoría: {{ $categorias->firstWhere('id_cat', request('categoria'))?->nombre ?? 'Seleccionada' }}
                            @else
                                Filtrar por Categoría
                            @endif
                        </span>
                        <svg class="w-3.5 h-3.5 text-ink-500 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <!-- Menú desplegable con las 3 categorías -->
                    <div x-show="open"
                         x-transition
                         style="display: none;"
                         class="absolute left-0 mt-2 w-48 rounded-xl bg-white border border-ink-200 shadow-xl p-1.5 z-40 space-y-0.5">
                        <button type="submit"
                                @click="document.getElementById('categoria-input').value = ''; open = false"
                                class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs font-medium {{ !request('categoria') ? 'bg-ink-50 text-brand-600 font-bold' : 'text-ink-900 hover:bg-ink-50' }} transition-colors text-left">
                            <span>Todas las Categorías</span>
                            @if(!request('categoria'))
                                <svg class="w-3.5 h-3.5 text-brand-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                            @endif
                        </button>
                        @foreach($categorias as $cat)
                            <button type="submit"
                                    @click="document.getElementById('categoria-input').value = '{{ $cat->id_cat }}'; open = false"
                                    class="w-full flex items-center justify-between px-3 py-2 rounded-xl text-xs font-medium {{ request('categoria') == $cat->id_cat ? 'bg-brand-50 text-brand-600 font-bold' : 'text-ink-900 hover:bg-ink-50' }} transition-colors text-left">
                                <span>{{ $cat->nombre }}</span>
                                @if(request('categoria') == $cat->id_cat)
                                    <svg class="w-3.5 h-3.5 text-brand-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Filtro por Estado -->
                <select name="estado"
                        onchange="this.form.submit()"
                        aria-label="Filtrar por estado"
                        class="rounded-xl bg-white border border-brand-200 text-xs font-semibold py-2 pl-3 pr-8 shadow-xs focus:ring-2 focus:ring-brand-600/20 focus:border-brand-600 cursor-pointer {{ request('estado') ? 'text-brand-600 bg-brand-50' : 'text-ink-900' }}">
                    <option value="">Todos los estados</option>
                    <option value="disponible" @selected(request('estado') === 'disponible')>En bodega</option>
                    <option value="consumido" @selected(request('estado') === 'consumido')>Salió de bodega</option>
                    <option value="averiado" @selected(request('estado') === 'averiado')>Averiado</option>
                    <option value="en_reparacion" @selected(request('estado') === 'en_reparacion')>En reparación</option>
                </select>

                @if(request('buscar') || request('categoria') || request('estado'))
                    <a href="{{ route('productos.index') }}" class="text-xs text-brand-600 font-semibold hover:underline flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                        <span>Limpiar filtros</span>
                    </a>
                @endif
            </form>

            <div class="flex items-center gap-2.5 ml-auto flex-shrink-0">
                <!-- Botón Ingresar Productos (+) -->
                <div class="relative group">
                    <a href="{{ route('productos.create') }}"
                       title="Ingresar Producto"
                       aria-label="Ingresar Producto"
                       class="inline-flex items-center justify-center w-11 h-11 rounded-xl bg-brand-600 hover:bg-brand-700 text-white shadow-sm transition-all duration-200 active:scale-95 focus:outline-none focus:ring-2 focus:ring-brand-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                        </svg>
                    </a>
                    <!-- Tooltip al pasar el cursor -->
                    <div class="absolute bottom-full left-1/2 -translate-x-1/2 mb-2 px-3 py-1 bg-ink-900 text-white text-[11px] font-medium rounded-xl whitespace-nowrap border border-ink-700 shadow-xl opacity-0 translate-y-1 group-hover:opacity-100 group-hover:translate-y-0 transition-all duration-200 pointer-events-none z-30">
                        Ingresar Producto
                        <div class="absolute top-full left-1/2 -translate-x-1/2 border-4 border-transparent border-t-ink-900"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Barra de selección múltiple -->
        <div x-show="seleccionados.length > 0" x-cloak x-transition
             class="sticky top-2 z-20 flex flex-wrap items-center justify-between gap-3 px-4 py-3 rounded-2xl bg-ink-900 text-white shadow-lg">
            <span class="text-xs font-semibold">
                <span x-text="seleccionados.length"></span>
                <span x-text="seleccionados.length === 1 ? 'equipo seleccionado' : 'equipos seleccionados'"></span>
                <span x-show="seleccionadosOtrasPaginas > 0" class="font-normal text-ink-300"
                      x-text="'· ' + seleccionadosOtrasPaginas + ' en otras páginas'"></span>
            </span>
            <div class="flex items-center gap-2">
                <button type="button" @click="limpiarSeleccion()"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-semibold text-ink-200 hover:text-white hover:bg-ink-700 transition-colors cursor-pointer">
                    Quitar selección
                </button>
                <form method="POST" action="{{ route('productos.destroy-multiple', request()->only(['buscar', 'categoria', 'estado', 'tipo'])) }}"
                      @submit="confirmarEliminacionMultiple($event)">
                    @csrf
                    @method('DELETE')
                    <template x-for="serie in seleccionados" :key="serie">
                        <input type="hidden" name="series[]" :value="serie" />
                    </template>
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm transition-colors cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                        <span>Eliminar seleccionados</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Products Table -->
        <div class="bg-white border border-ink-200 rounded-2xl shadow-card overflow-hidden">
            @if ($productos->isEmpty())
                <div class="p-12 text-center">
                    <div class="w-16 h-16 mx-auto mb-4 rounded-xl bg-brand-50 text-brand-600 flex items-center justify-center">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                        </svg>
                    </div>
                    <h3 class="text-base font-bold text-ink-900">No se encontraron productos</h3>
                    <div class="mt-6">
                        <a href="{{ route('productos.create') }}"
                           class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-brand-600 text-white text-xs font-bold hover:bg-brand-700 transition-colors shadow-sm">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Ingresar Primer Producto</span>
                        </a>
                    </div>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="tabla-responsiva w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-ink-200 bg-ink-50 text-xs font-semibold uppercase tracking-wider text-ink-500">
                                <th class="py-4 pl-6 pr-0 w-10">
                                    <input type="checkbox"
                                           :checked="todosSeleccionados"
                                           @change="alternarTodos()"
                                           aria-label="Seleccionar todos los equipos de esta página"
                                           class="rounded border-ink-300 text-brand-600 focus:ring-brand-600/30 cursor-pointer" />
                                </th>
                                <th class="py-4 px-6">Serie / Código de Barras</th>
                                <th class="py-4 px-6">Producto</th>
                                <th class="py-4 px-6">Categoría</th>
                                <th class="py-4 px-6">Marca</th>
                                <th class="py-4 px-6">Modelo</th>
                                <th class="py-4 px-6">Almacén</th>
                                <th class="py-4 px-6">Estado</th>
                                <th class="py-4 px-6 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 text-sm">
                            @foreach ($productos as $producto)
                                <tr class="hover:bg-ink-50/80 transition-colors group"
                                    :class="seleccionados.includes(@js($producto->numero_serie)) ? 'bg-brand-50/60' : ''">
                                    <td class="py-4 pl-6 pr-0 w-10" data-label="Seleccionar">
                                        <input type="checkbox"
                                               value="{{ $producto->numero_serie }}"
                                               x-model="seleccionados"
                                               aria-label="Seleccionar {{ $producto->numero_serie }}"
                                               class="rounded border-ink-300 text-brand-600 focus:ring-brand-600/30 cursor-pointer" />
                                    </td>
                                    <td class="py-4 px-6 font-mono text-brand-600 font-semibold whitespace-nowrap">
                                        {{ $producto->numero_serie }}
                                    </td>

                                    <td class="py-4 px-6">
                                        <div class="flex items-center gap-3">
                                        @if ($producto->modelo?->urlImagen())
                                            <img src="{{ $producto->modelo->urlImagen() }}" alt="" loading="lazy" class="w-10 h-10 flex-shrink-0 rounded-lg bg-white border border-ink-200 object-contain" />
                                        @endif
                                        <div>
                                        <p class="font-semibold text-ink-900 group-hover:text-brand-600 transition-colors">{{ $producto->nombre }}</p>
                                        @if(($producto->tipo ?? 'unitario') === 'lote')
                                            <span class="inline-flex items-center gap-1 mt-1 text-[11px] font-semibold text-brand-600 bg-brand-50 px-2 py-0.5 rounded-md border border-brand-200/60"
                                                  title="Lote con {{ \App\Models\Producto::formatearCantidad((int) $producto->cantidad_disponible, $producto->unidad) }} disponibles de {{ $producto->cantidad }} iniciales">
                                                <span>Lote: {{ $producto->cantidad_disponible }} {{ $producto->esMetros() ? 'm' : 'unids.' }}</span>
                                                <span class="text-[10px] text-ink-500 font-mono">/ {{ $producto->cantidad }}</span>
                                            </span>
                                        @endif
                                        </div>
                                        </div>
                                    </td>

                                    <td class="py-4 px-6 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-ink-50 text-ink-600 border border-ink-200">
                                            {{ $producto->categoria?->nombre ?? 'Sin cat' }}
                                        </span>
                                    </td>

                                    <!-- Marca -->
                                    <td class="py-4 px-6 whitespace-nowrap">
                                        @if($producto->marca)
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-xl bg-ink-50 text-ink-900 border border-ink-200 text-xs font-semibold">
                                                {{ $producto->marca->nombre }}
                                            </span>
                                        @else
                                            <span class="text-xs text-ink-400 italic">Sin marca</span>
                                        @endif
                                    </td>

                                    <!-- Modelo -->
                                    <td class="py-4 px-6 whitespace-nowrap">
                                        @if($producto->modelo)
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-xl bg-white text-ink-600 border border-ink-200 text-xs font-medium">
                                                {{ $producto->modelo->nombre }}
                                            </span>
                                        @else
                                            <span class="text-xs text-ink-400 italic">Sin modelo</span>
                                        @endif
                                    </td>

                                    <!-- Almacén -->
                                    <td class="py-4 px-6 whitespace-nowrap text-ink-600 text-xs font-medium">
                                        <div class="flex items-center gap-1.5">
                                            <svg class="w-3.5 h-3.5 text-ink-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                            </svg>
                                            <span>{{ $producto->almacen?->nombre ?? 'Sin almacén' }}</span>
                                        </div>
                                    </td>

                                    <!-- Estado: en bodega / salió, con la última salida y sus notas -->
                                    @php
                                        $ubicacion = $producto->estadoUbicacion();
                                        $ultimo = $producto->ultimoConsumo;
                                        $estilosEstado = [
                                            'bodega' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                            'parcial' => 'bg-amber-50 text-amber-800 border-amber-200',
                                            'salio' => 'bg-ink-100 text-ink-700 border-ink-300',
                                            'averiado' => 'bg-rose-50 text-rose-700 border-rose-200',
                                            'reparacion' => 'bg-amber-50 text-amber-800 border-amber-200',
                                        ];
                                    @endphp
                                    <td class="py-4 px-6 text-xs align-top"
                                        x-data="{
                                            abierto: false,
                                            notas: @js($producto->notas->map(fn ($n) => \App\Http\Controllers\NotaConsumoController::formato($n))->values()),
                                            texto: '',
                                            guardando: false,
                                            error: '',
                                            async guardar() {
                                                if (!this.texto.trim() || this.guardando) return;
                                                this.guardando = true;
                                                this.error = '';
                                                try {
                                                    const respuesta = await fetch(@js($ultimo ? route('consumos.notas.store', $ultimo) : ''), {
                                                        method: 'POST',
                                                        headers: {
                                                            'Content-Type': 'application/json',
                                                            'Accept': 'application/json',
                                                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                                                        },
                                                        body: JSON.stringify({ texto: this.texto })
                                                    });
                                                    const datos = await respuesta.json();
                                                    if (!respuesta.ok) throw new Error(datos.message || 'No se pudo guardar la nota.');
                                                    this.notas.unshift(datos);
                                                    this.texto = '';
                                                } catch (e) {
                                                    this.error = e.message;
                                                } finally {
                                                    this.guardando = false;
                                                }
                                            }
                                        }">
                                        <div class="max-w-[15rem] space-y-1 whitespace-normal text-left">
                                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap {{ $estilosEstado[$ubicacion['clave']] }}">
                                                <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                                                {{ $ubicacion['etiqueta'] }}
                                            </span>
                                            @if ($ultimo && in_array($ubicacion['clave'], ['salio', 'parcial']))
                                                <p class="text-[11px] text-ink-500 leading-snug">
                                                    {{ $ubicacion['clave'] === 'parcial' ? 'Última salida' : 'Salió' }} el {{ \Carbon\Carbon::parse($ultimo->fecha)->format('d/m/Y') }}
                                                    · {{ $ultimo->usuario?->nombre ?? $ultimo->numero_cedula }}
                                                    @if ($ultimo->id_orden)
                                                        · <a href="{{ route('consumos.orden', $ultimo->id_orden) }}" class="font-semibold text-brand-600 hover:underline">ORD-{{ str_pad($ultimo->id_orden, 4, '0', STR_PAD_LEFT) }}</a>
                                                    @endif
                                                </p>
                                            @endif

                                            @if ($ultimo)
                                                <button type="button" @click="abierto = !abierto"
                                                        class="inline-flex items-center gap-1 text-[11px] font-semibold text-ink-500 hover:text-brand-600 cursor-pointer">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h6m-6 8l-4-4V6a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2H11l-4 4z" />
                                                    </svg>
                                                    <span x-text="notas.length ? `Notas (${notas.length})` : 'Agregar nota'"></span>
                                                </button>

                                                <div x-show="abierto" x-cloak x-transition class="pt-1 space-y-2">
                                                    <ul x-show="notas.length" class="space-y-1.5 max-h-48 overflow-y-auto">
                                                        <template x-for="nota in notas" :key="nota.id">
                                                            <li class="p-2 rounded-lg bg-ink-50 border border-ink-200">
                                                                <p class="text-[11px] text-ink-900 whitespace-pre-line break-words" x-text="nota.texto"></p>
                                                                <p class="text-[10px] text-ink-400 mt-0.5" x-text="`${nota.autor} · ${nota.fecha}`"></p>
                                                            </li>
                                                        </template>
                                                    </ul>
                                                    <div class="flex items-start gap-1.5">
                                                        <textarea x-model="texto" rows="2" maxlength="1000"
                                                                  @keydown.enter.prevent.exact="guardar()"
                                                                  placeholder="Escribe qué pasó con el equipo..."
                                                                  class="flex-1 min-w-0 rounded-lg bg-white border border-ink-200 px-2 py-1 text-[11px] text-ink-900 placeholder-ink-400 focus:border-brand-600 focus:ring-2 focus:ring-brand-600/20"></textarea>
                                                        <button type="button" @click="guardar()" :disabled="guardando || !texto.trim()"
                                                                class="px-2.5 py-1 rounded-lg bg-brand-600 hover:bg-brand-700 text-white text-[11px] font-bold disabled:opacity-50 cursor-pointer">
                                                            <span x-text="guardando ? '...' : 'Guardar'"></span>
                                                        </button>
                                                    </div>
                                                    <p class="text-[10px] text-ink-400">La nota se guarda en la última salida del equipo.</p>
                                                    <p x-show="error" x-text="error" class="text-[11px] text-rose-600"></p>
                                                </div>
                                            @endif
                                        </div>
                                    </td>

                                    <td class="py-4 px-6 text-right whitespace-nowrap">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <!-- Imprimir Etiqueta -->
                                            <button type="button"
                                                    @click="showLabel('{{ $producto->numero_serie }}', '{{ addslashes($producto->nombre) }}', '{{ $producto->categoria?->nombre ?? 'General' }}', '{{ $producto->almacen?->nombre ?? 'N/A' }}', '{{ $producto->tipo ?? 'unitario' }}', {{ $producto->cantidad ?? 1 }}, '{{ $producto->unidad ?? 'unidades' }}')"
                                                    class="p-2 rounded-xl text-ink-500 hover:text-brand-600 hover:bg-ink-50 transition-colors"
                                                    title="Imprimir Etiqueta con Código de Barras">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-4v4m0-4v-4m0 4h.01M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                </svg>
                                            </button>

                                            <!-- Editar -->
                                            <a href="{{ route('productos.edit', $producto) }}"
                                               class="p-2 rounded-xl text-ink-500 hover:text-ink-900 hover:bg-ink-50 transition-colors"
                                               title="Editar producto">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                            </a>

                                            <!-- Eliminar -->
                                            <form method="POST"
                                                  action="{{ route('productos.destroy', $producto) }}"
                                                  onsubmit="return confirm('¿Estás seguro de eliminar el producto {{ $producto->nombre }} ({{ $producto->numero_serie }})?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        class="p-2 rounded-xl text-ink-500 hover:text-rose-600 hover:bg-rose-50 transition-colors"
                                                        title="Eliminar producto">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                    </svg>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($productos->hasPages())
                    <div class="p-4 border-t border-ink-200 bg-ink-50">
                        {{ $productos->links() }}
                    </div>
                @endif
            @endif
        </div>


        <!-- MODAL: Imprimir Etiqueta Adhesiva de Código de Barras -->
        <div x-show="labelModalOpen"
             x-transition.opacity
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink-900/60 backdrop-blur-sm print:p-0 print:bg-white"
             style="display: none;">
            <div @click.away="labelModalOpen = false"
                 :class="unidades.lista.length ? 'max-w-2xl' : 'max-w-sm'"
                 class="w-full max-h-[90vh] overflow-y-auto print:max-h-none print:overflow-visible rounded-2xl bg-white border border-ink-200 shadow-2xl p-6 sm:p-7 space-y-4 print:border-none print:shadow-none print:p-0 print:bg-white text-ink-900">
                <div class="flex items-center justify-between pb-3 border-b border-ink-100 print:hidden">
                    <h3 class="text-sm font-bold text-ink-900">Etiqueta de Código de Barras</h3>
                    <button type="button" @click="labelModalOpen = false" class="text-ink-500 hover:text-ink-900">&times;</button>
                </div>

                <!-- Zona que se imprime en formato POS (etiqueta + códigos por unidad) -->
                <div x-ref="zonaEtiqueta" class="space-y-4 print:space-y-2">
                <!-- Etiqueta Adhesiva (Optimizada para pantalla e impresión térmica) -->
                <div class="bg-ink-50 text-ink-900 p-4 rounded-xl border border-ink-200 text-center space-y-1 shadow-xs print:bg-white print:border-0 print:shadow-none print:p-0 print:rounded-none">
                    <div class="text-[10px] font-black uppercase tracking-widest text-ink-500 print:text-black">Inventory</div>
                    <div class="text-sm font-bold truncate text-ink-900 print:whitespace-normal print:overflow-visible print:text-black" x-text="activeLabel.nombre"></div>
                    <template x-if="activeLabel.tipo === 'lote'">
                        <div class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-brand-50 text-brand-600 border border-brand-200 my-0.5">
                            <span>LOTE:</span>
                            <span x-text="activeLabel.cantidad"></span>
                            <span x-text="activeLabel.unidad === 'metros' ? 'METROS' : 'UNIDADES'"></span>
                        </div>
                    </template>
                    <div class="flex flex-col items-center justify-center pt-1 pb-1.5 gap-1">
                        <svg x-ref="printLabelSvg" class="w-full h-auto bg-white"></svg>
                        <!-- Serial legible bajo el código de barras -->
                        <p class="font-mono text-sm font-bold tracking-wide text-ink-950 break-all leading-tight">
                            <span x-text="activeLabel.serie"></span>
                        </p>
                    </div>
                    <div class="flex items-center justify-between text-[10px] text-ink-500 font-medium px-2 pt-1 border-t border-ink-200 print:text-black print:border-black">
                        <span x-text="activeLabel.categoria"></span>
                        <span x-text="activeLabel.almacen"></span>
                    </div>
                </div>

                <!-- Códigos por unidad del lote -->
                <template x-if="admiteUnidades">
                    <div class="space-y-3">
                        <p x-show="unidades.cargando" class="text-xs text-ink-500 print:hidden">Cargando códigos por unidad…</p>

                        <div x-show="!unidades.cargando && unidades.lista.length === 0" class="p-4 rounded-xl bg-brand-50 border border-brand-200 space-y-3 print:hidden">
                            <p class="text-sm font-bold text-ink-900">
                                ¿Desea ver un código para cada equipo?
                            </p>
                            <p class="text-xs text-ink-600">
                                Se generarán <span class="font-bold" x-text="activeLabel.cantidad"></span> códigos
                                (<span class="font-mono" x-text="activeLabel.serie + '-01'"></span>, …) y quedarán guardados para volver a verlos aquí.
                            </p>
                            <button type="button"
                                    @click="generarUnidades()"
                                    :disabled="unidades.generando"
                                    class="px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold shadow-sm disabled:opacity-60 cursor-pointer">
                                <span x-text="unidades.generando ? 'Generando…' : ('Sí, generar ' + activeLabel.cantidad + ' códigos')"></span>
                            </button>
                        </div>

                        <div x-show="unidades.lista.length > 0" class="space-y-2">
                            <div class="flex items-center justify-between gap-2 print:hidden">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-ink-500">
                                    Códigos por unidad (<span x-text="unidades.lista.length"></span>)
                                </p>
                                <button type="button"
                                        x-show="unidadesFaltantes > 0"
                                        @click="generarUnidades()"
                                        :disabled="unidades.generando"
                                        class="text-[11px] font-bold text-brand-600 hover:underline cursor-pointer disabled:opacity-60"
                                        x-text="'Generar ' + unidadesFaltantes + ' faltantes'"></button>
                            </div>
                            <div x-ref="unidadesGrid" class="grid grid-cols-1 sm:grid-cols-2 print:grid-cols-1 gap-2">
                                <template x-for="codigo in unidades.lista" :key="codigo">
                                    <div class="p-2 rounded-lg border border-dashed border-ink-300 text-center break-inside-avoid print:rounded-none print:border-black print:border-x-0 print:border-t-0">
                                        <p class="text-[10px] font-semibold text-ink-700 truncate print:text-black" x-text="activeLabel.nombre"></p>
                                        <svg :data-barcode="codigo" class="w-full h-auto bg-white"></svg>
                                        <p class="font-mono text-xs font-bold text-ink-950 break-all leading-tight" x-text="codigo"></p>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <p x-show="unidades.error" x-text="unidades.error" class="text-xs text-rose-600 font-medium print:hidden"></p>
                    </div>
                </template>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 print:hidden">
                    <button type="button" @click="labelModalOpen = false" class="px-4 py-2 rounded-xl bg-ink-50 text-ink-500 text-xs font-semibold hover:bg-ink-100">
                        Cerrar
                    </button>
                    <button type="button" @click="printLabel()" class="px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold flex items-center gap-1.5 shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                        </svg>
                        <span x-text="unidades.lista.length ? 'Imprimir Etiquetas' : 'Imprimir Etiqueta'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
