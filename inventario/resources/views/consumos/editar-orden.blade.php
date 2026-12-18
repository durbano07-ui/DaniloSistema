@php
    $codigoOrden = 'ORD-'.str_pad($orden->id_orden, 4, '0', STR_PAD_LEFT);
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('consumos.orden', $orden) }}"
               class="p-2 rounded-xl text-ink-500 hover:text-ink-900 hover:bg-white border border-transparent hover:border-ink-200 transition-all"
               aria-label="Volver al comprobante">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
            </a>
            <h1 class="text-xl font-semibold text-ink-950 tracking-tight">Editar salida #{{ $codigoOrden }}</h1>
        </div>
    </x-slot>

    <form method="POST" action="{{ route('consumos.orden.actualizar', $orden) }}"
          onsubmit="return confirm('¿Guardar los cambios de esta salida? Quedarán registrados en las notas de cada equipo.');"
          class="max-w-3xl mx-auto space-y-5">
        @csrf
        @method('PUT')

        <!-- Datos de la salida -->
        <div class="bg-white border border-ink-200 rounded-2xl shadow-card p-6 sm:p-7 space-y-5">
            <h2 class="text-sm sm:text-base font-bold text-ink-900">Datos de la salida</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="fecha" class="block text-xs font-bold uppercase tracking-wider text-ink-500 mb-1.5">
                        Fecha de Retiro <span class="text-rose-500">*</span>
                    </label>
                    <input type="date" id="fecha" name="fecha" required
                           value="{{ old('fecha', \Carbon\Carbon::parse($orden->fecha)->toDateString()) }}"
                           class="w-full rounded-xl bg-ink-50 border border-ink-200 px-4 py-2.5 text-ink-900 font-mono text-sm focus:border-brand-600 focus:ring-2 focus:ring-brand-600/20" />
                    @error('fecha')
                        <p class="mt-1 text-xs text-rose-600 font-medium">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="numero_cedula" class="block text-xs font-bold uppercase tracking-wider text-ink-500 mb-1.5">
                        Técnico Receptor <span class="text-rose-500">*</span>
                    </label>
                    <select id="numero_cedula" name="numero_cedula" required
                            class="w-full rounded-xl bg-ink-50 border border-ink-200 px-4 py-2.5 text-ink-900 text-sm focus:border-brand-600 focus:ring-2 focus:ring-brand-600/20 cursor-pointer">
                        @unless ($tecnicos->contains('numero_cedula', $orden->numero_cedula))
                            {{-- El responsable actual ya no es un técnico activo: se muestra para que se vea, pero hay que elegir otro --}}
                            <option value="" disabled selected>{{ $orden->usuario?->nombre ?? $orden->numero_cedula }} (no es técnico activo)</option>
                        @endunless
                        @foreach ($tecnicos as $tec)
                            <option value="{{ $tec->numero_cedula }}" @selected(old('numero_cedula', $orden->numero_cedula) === $tec->numero_cedula)>
                                {{ $tec->nombre }} (CI: {{ $tec->numero_cedula }})
                            </option>
                        @endforeach
                    </select>
                    @error('numero_cedula')
                        <p class="mt-1 text-xs text-rose-600 font-medium">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="motivo" class="block text-xs font-bold uppercase tracking-wider text-ink-500 mb-1.5">
                    Motivo / Orden de Trabajo / Cliente Destino <span class="text-rose-500">*</span>
                </label>
                <textarea id="motivo" name="motivo" rows="3" maxlength="255" required
                          class="w-full rounded-xl bg-ink-50 border border-ink-200 px-4 py-2.5 text-ink-900 placeholder-ink-400 focus:border-brand-600 focus:ring-2 focus:ring-brand-600/20 text-sm">{{ old('motivo', $orden->motivo) }}</textarea>
                @error('motivo')
                    <p class="mt-1 text-xs text-rose-600 font-medium">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <!-- Equipos -->
        <div class="bg-white border border-ink-200 rounded-2xl shadow-card overflow-hidden">
            <div class="px-6 sm:px-7 pt-6 pb-3">
                <h2 class="text-sm sm:text-base font-bold text-ink-900">Equipos de la salida</h2>
                <p class="text-xs text-ink-500 mt-1">
                    Puedes cambiar la cantidad de los lotes; el stock en bodega se ajusta solo.
                    Para quitar un equipo, usa <span class="font-semibold">Anular</span> en el detalle de la salida.
                </p>
            </div>
            <table class="tabla-responsiva w-full text-left text-sm">
                <thead class="bg-ink-50 text-[11px] font-bold uppercase tracking-wider text-ink-500">
                    <tr>
                        <th class="py-2.5 px-6">Equipo</th>
                        <th class="py-2.5 px-6 text-right">Cantidad</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @foreach ($orden->consumos as $c)
                        @php $producto = $c->producto; @endphp
                        <tr>
                            <td class="py-3 px-6">
                                <p class="font-semibold text-ink-900">{{ $producto?->nombre ?? 'Equipo' }}</p>
                                <p class="text-[11px] font-mono text-ink-500">{{ $c->numero_serie }}</p>
                            </td>
                            <td class="py-3 px-6 text-right">
                                @if ($producto?->tipo === 'lote')
                                    <div class="inline-flex items-center gap-2">
                                        <input type="number" name="cantidades[{{ $c->id_consumo }}]" min="1"
                                               max="{{ (int) $c->cantidad + (int) $producto->cantidad_disponible }}"
                                               value="{{ old('cantidades.'.$c->id_consumo, $c->cantidad) }}"
                                               aria-label="Cantidad de {{ $c->numero_serie }}"
                                               class="w-24 rounded-xl bg-ink-50 border border-ink-200 px-3 py-1.5 text-right font-mono text-sm focus:border-brand-600 focus:ring-2 focus:ring-brand-600/20" />
                                        <span class="text-xs text-ink-500">{{ $producto->esMetros() ? 'm' : 'unid.' }}</span>
                                    </div>
                                    <p class="text-[11px] text-ink-400 mt-1">
                                        Quedan {{ $producto->cantidad_disponible }} {{ $producto->esMetros() ? 'm' : '' }} en bodega
                                    </p>
                                    @error('cantidades.'.$c->id_consumo)
                                        <p class="mt-1 text-xs text-rose-600 font-medium">{{ $message }}</p>
                                    @enderror
                                @else
                                    <span class="font-mono text-ink-900">1</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('consumos.orden', $orden) }}"
               class="px-5 py-2.5 rounded-xl border border-ink-200 bg-white text-ink-500 hover:text-ink-900 hover:bg-ink-50 text-sm font-semibold transition-colors">
                Cancelar
            </a>
            <button type="submit"
                    class="px-6 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-sm font-bold shadow-sm transition-all cursor-pointer">
                Guardar cambios
            </button>
        </div>
    </form>
</x-app-layout>
