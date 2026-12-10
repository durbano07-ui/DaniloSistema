{{--
    Corrección del técnico asignado a una salida (toda la orden). Recibe: $consumo, $tecnicos.
--}}
@can('gestionar-inventario')
    @if ($consumo && ! $consumo->orden?->esFactura())
        <div class="max-w-[360px] mx-auto print:hidden"
             x-data="{ abierto: {{ $errors->hasAny(['numero_cedula', 'motivo_cambio']) ? 'true' : 'false' }} }">
            <button type="button"
                    x-show="!abierto"
                    @click="abierto = true"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl border border-ink-200 bg-white text-ink-700 hover:text-ink-900 hover:bg-ink-50 text-xs font-semibold transition-colors cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                </svg>
                <span>Cambiar técnico</span>
            </button>

            <form x-show="abierto" x-cloak
                  method="POST"
                  action="{{ route('consumos.cambiar-tecnico', $consumo) }}"
                  onsubmit="return confirm('¿Asignar esta salida al técnico seleccionado? El cambio aplica a todos los equipos de la orden y quedará registrado.');"
                  class="p-4 rounded-2xl bg-white border border-ink-200 shadow-sm space-y-3">
                @csrf
                @method('PATCH')

                <div>
                    <p class="text-xs font-bold text-ink-900">Cambiar técnico de la salida</p>
                    <p class="text-[11px] text-ink-500 mt-0.5">
                        Actual: <span class="font-semibold text-ink-700">{{ $consumo->usuario?->nombre ?? $consumo->numero_cedula }}</span>.
                        Se cambia en todos los equipos de la orden.
                    </p>
                </div>

                <div>
                    <label for="nuevo_tecnico" class="block text-[11px] font-bold uppercase tracking-wider text-ink-500 mb-1">Técnico correcto</label>
                    <select id="nuevo_tecnico" name="numero_cedula" required
                            class="w-full rounded-xl bg-ink-50 border border-ink-200 px-3 py-2 text-sm text-ink-900 focus:border-brand-600 focus:ring-2 focus:ring-brand-600/20">
                        <option value="" disabled {{ old('numero_cedula') ? '' : 'selected' }}>Selecciona el técnico...</option>
                        @foreach ($tecnicos as $tecnico)
                            @continue($tecnico->numero_cedula === $consumo->numero_cedula)
                            <option value="{{ $tecnico->numero_cedula }}" {{ old('numero_cedula') === $tecnico->numero_cedula ? 'selected' : '' }}>
                                {{ $tecnico->nombre }}
                            </option>
                        @endforeach
                    </select>
                    @error('numero_cedula')
                        <p class="mt-1 text-xs text-rose-600 font-medium">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="motivo_cambio" class="block text-[11px] font-bold uppercase tracking-wider text-ink-500 mb-1">Motivo (opcional)</label>
                    <input id="motivo_cambio" type="text" name="motivo_cambio" maxlength="255"
                           value="{{ old('motivo_cambio') }}"
                           placeholder="Ej. Se registró al técnico equivocado"
                           class="w-full rounded-xl bg-ink-50 border border-ink-200 px-3 py-2 text-sm text-ink-900 placeholder-ink-400 focus:border-brand-600 focus:ring-2 focus:ring-brand-600/20" />
                    @error('motivo_cambio')
                        <p class="mt-1 text-xs text-rose-600 font-medium">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-end gap-2">
                    <button type="button" @click="abierto = false"
                            class="px-3.5 py-1.5 rounded-xl border border-ink-200 text-xs font-semibold text-ink-500 hover:bg-ink-50 cursor-pointer">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="px-4 py-1.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold shadow-sm cursor-pointer">
                        Guardar cambio
                    </button>
                </div>
            </form>
        </div>
    @endif
@endcan
