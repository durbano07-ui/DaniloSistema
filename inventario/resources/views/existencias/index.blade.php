<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-ink-950 tracking-tight">Existencias por Categoría</h1>
    </x-slot>

    <div class="space-y-6"
         x-data="{
             buscar: '',
             abiertas: [],
             soloConStock: false,
             lista: @js($categorias->map(fn ($c) => ['nombre' => $c['nombre'], 'conStock' => $c['unidades'] > 0 || $c['metros'] > 0])->values()),
             get hayResultados() {
                 return this.lista.some(c => this.visible(c.nombre, c.conStock));
             },
             visible(nombre, conStock) {
                 if (this.soloConStock && !conStock) return false;
                 const q = this.buscar.trim().toLowerCase();
                 return !q || nombre.toLowerCase().includes(q);
             },
             alternar(id) {
                 this.abiertas = this.abiertas.includes(id) ? this.abiertas.filter(a => a !== id) : [...this.abiertas, id];
             }
         }">

        <!-- Resumen -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="p-4 rounded-2xl bg-white border border-ink-200 shadow-card">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-ink-500">Unidades en bodega</p>
                <p class="mt-1 text-2xl font-semibold text-ink-950 tabular-nums">{{ number_format($resumen['unidades']) }}</p>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-ink-200 shadow-card">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-ink-500">Metros en bodega</p>
                <p class="mt-1 text-2xl font-semibold text-ink-950 tabular-nums">{{ number_format($resumen['metros']) }} <span class="text-sm font-medium text-ink-500">m</span></p>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-ink-200 shadow-card">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-ink-500">Categorías con stock</p>
                <p class="mt-1 text-2xl font-semibold text-emerald-700 tabular-nums">{{ $resumen['con_stock'] }}</p>
            </div>
            <div class="p-4 rounded-2xl bg-white border border-ink-200 shadow-card">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-ink-500">Categorías sin stock</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums {{ $resumen['sin_stock'] > 0 ? 'text-rose-600' : 'text-ink-950' }}">{{ $resumen['sin_stock'] }}</p>
            </div>
        </div>

        <!-- Filtros -->
        <div class="flex flex-wrap items-center gap-3">
            <div class="relative flex-1 min-w-[12rem] sm:flex-none">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-ink-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
                <input type="text" x-model="buscar" placeholder="Buscar categoría..." autocomplete="off"
                       class="pl-9 pr-3 py-2 rounded-xl bg-white border border-ink-200 text-ink-900 text-xs focus:ring-2 focus:ring-brand-600/20 focus:border-brand-600 shadow-xs w-full sm:w-64 placeholder-ink-400" />
            </div>
            <label class="inline-flex items-center gap-2 text-xs font-semibold text-ink-700 cursor-pointer">
                <input type="checkbox" x-model="soloConStock" class="rounded border-ink-300 text-brand-600 focus:ring-brand-600/30" />
                Solo categorías con stock
            </label>
        </div>

        <!-- Tabla por categoría -->
        <div class="bg-white border border-ink-200 rounded-2xl shadow-card overflow-hidden">
            @if ($categorias->isEmpty())
                <div class="p-12 text-center text-sm text-ink-500">Todavía no hay categorías registradas.</div>
            @else
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-ink-200 bg-ink-50 text-xs font-semibold uppercase tracking-wider text-ink-500">
                            <th class="py-3.5 px-4 sm:px-6">Categoría</th>
                            <th class="py-3.5 px-4 sm:px-6 text-right">En bodega</th>
                            <th class="py-3.5 px-4 sm:px-6 text-right hidden sm:table-cell">Composición</th>
                            <th class="py-3.5 px-4 sm:px-6 text-right"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    @foreach ($categorias as $cat)
                        @php $conStock = $cat['unidades'] > 0 || $cat['metros'] > 0; @endphp
                        <tbody class="border-b border-ink-100 last:border-b-0"
                               x-show="visible(@js($cat['nombre']), @js($conStock))">
                            <tr class="hover:bg-ink-50/80 transition-colors">
                                <td class="py-3.5 px-4 sm:px-6">
                                    <button type="button"
                                            @click="alternar({{ $cat['id'] }})"
                                            @disabled(! $conStock)
                                            class="flex items-center gap-2 text-sm font-semibold text-ink-900 text-left {{ $conStock ? 'hover:text-brand-600 cursor-pointer' : 'cursor-default' }}">
                                        <svg class="w-4 h-4 flex-shrink-0 text-ink-400 transition-transform {{ $conStock ? '' : 'invisible' }}"
                                             :class="abiertas.includes({{ $cat['id'] }}) ? 'rotate-90' : ''"
                                             fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                        </svg>
                                        <span>{{ $cat['nombre'] }}</span>
                                    </button>
                                </td>
                                <td class="py-3.5 px-4 sm:px-6 text-right whitespace-nowrap">
                                    @if ($conStock)
                                        @if ($cat['unidades'] > 0)
                                            <span class="text-base font-semibold text-ink-950 tabular-nums">{{ number_format($cat['unidades']) }}</span>
                                            <span class="text-xs text-ink-500">{{ $cat['unidades'] === 1 ? 'unidad' : 'unidades' }}</span>
                                        @endif
                                        @if ($cat['metros'] > 0)
                                            <span class="block text-sm font-semibold text-ink-950 tabular-nums">{{ number_format($cat['metros']) }} <span class="text-xs font-normal text-ink-500">m</span></span>
                                        @endif
                                    @else
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">Sin stock</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 sm:px-6 text-right text-xs text-ink-500 whitespace-nowrap hidden sm:table-cell">
                                    @if ($conStock)
                                        {{ $cat['equipos'] }} {{ $cat['equipos'] === 1 ? 'equipo' : 'equipos' }}
                                        @if ($cat['lotes'] > 0)
                                            · {{ $cat['lotes'] }} {{ $cat['lotes'] === 1 ? 'lote' : 'lotes' }}
                                        @endif
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 sm:px-6 text-right whitespace-nowrap">
                                    @if ($conStock)
                                        <a href="{{ route('productos.index', ['categoria' => $cat['id'], 'estado' => 'disponible']) }}"
                                           class="text-xs font-semibold text-brand-600 hover:underline">Ver equipos</a>
                                    @endif
                                </td>
                            </tr>

                            @if ($conStock)
                                <!-- Detalle por marca y modelo -->
                                <tr x-show="abiertas.includes({{ $cat['id'] }})" x-cloak>
                                    <td colspan="4" class="px-4 sm:px-6 pb-4 pt-0">
                                        <div class="rounded-xl border border-ink-200 bg-ink-50/60 divide-y divide-ink-200">
                                            @foreach ($cat['detalle'] as $fila)
                                                <div class="flex items-center justify-between gap-4 px-4 py-2 text-xs">
                                                    <span class="text-ink-700">
                                                        <span class="font-semibold text-ink-900">{{ $fila['marca'] }}</span>
                                                        · {{ $fila['modelo'] }}
                                                    </span>
                                                    <span class="font-semibold text-ink-950 tabular-nums whitespace-nowrap">
                                                        @if ($fila['unidades'] > 0)
                                                            {{ number_format($fila['unidades']) }} {{ $fila['unidades'] === 1 ? 'unidad' : 'unidades' }}
                                                        @endif
                                                        @if ($fila['metros'] > 0)
                                                            {{ $fila['unidades'] > 0 ? '·' : '' }} {{ number_format($fila['metros']) }} m
                                                        @endif
                                                    </span>
                                                </div>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    @endforeach
                </table>
                <p x-show="!hayResultados" x-cloak class="px-6 py-8 text-center text-xs text-ink-400">
                    Ninguna categoría coincide con la búsqueda.
                </p>
            @endif
        </div>
    </div>
</x-app-layout>
