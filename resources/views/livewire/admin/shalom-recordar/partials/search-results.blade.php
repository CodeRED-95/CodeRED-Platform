{{-- Resultados de buscar un DNI u OS, separados por fecha: cada uno con los 2
     registros anteriores y los 2 posteriores. Recibe $groups, $cell (relleno de
     las celdas) y $withSource (columnas de instalación y lote). --}}
@php($day = false)
@foreach ($groups as $group)
    <tbody class="divide-y divide-white/5" wire:key="group-{{ $group['matches'][0] }}">
        @if ($group['day'] !== $day)
            @php($day = $group['day'])
            <tr><th colspan="{{ $withSource ? 5 : 3 }}" scope="rowgroup" class="{{ $cell }} text-left font-semibold text-[color:var(--color-brand-light)]">{{ $day ? ucfirst(\Illuminate\Support\Carbon::parse($day)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')) : 'Sin fecha' }}</th></tr>
        @else
            <tr aria-hidden="true"><td colspan="{{ $withSource ? 5 : 3 }}" class="{{ $cell }}"></td></tr>
        @endif
        @foreach ($group['records'] as $record)
            @php($isMatch = in_array($record->id, $group['matches'], true))
            <tr wire:key="group-{{ $group['matches'][0] }}-{{ $record->id }}" @class(['bg-white/5 font-medium' => $isMatch, 'text-[color:var(--color-text-secondary)]' => ! $isMatch])>
                <td class="{{ $cell }}">{{ $record->recorded_at?->timezone('America/Lima')->format('d/m/Y H:i:s') ?? '—' }}</td>
                @if ($withSource)
                    <td class="{{ $cell }} font-mono text-xs">{{ $record->installation_uuid }}</td>
                @endif
                <td class="{{ $cell }}">{{ $record->field }}</td>
                <td class="{{ $cell }}">
                    <div class="flex flex-wrap items-center gap-3">
                        <span>@include('livewire.admin.shalom-recordar.partials.value')</span>
                        @if ($isMatch)
                            <x-ui.badge tone="brand">Resultado</x-ui.badge>
                        @endif
                    </div>
                </td>
                @if ($withSource)
                    <td class="{{ $cell }} font-mono text-xs">{{ $record->sync_batch_id ?? $record->sync_cursor ?? '—' }}</td>
                @endif
            </tr>
        @endforeach
    </tbody>
@endforeach
