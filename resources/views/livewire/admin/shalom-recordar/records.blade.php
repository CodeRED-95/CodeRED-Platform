<div class="space-y-8">
    <x-ui.page-header title="Registros sincronizados" subtitle="Claves de paquetes y demás datos enviados por las extensiones de Shalom." />

    <x-ui.card>
        <div class="grid gap-3 md:grid-cols-3">
            <x-ui.search-box wire:model.live.debounce.400ms="search" label="Buscar" placeholder="Orden o documento" />
            <x-ui.dropdown-select id="shalom-records-type" wire:model.live="type" label="Mostrar" :value="$type" :options="$types" />
            <x-ui.input type="date" wire:model.live="date" label="Fecha" id="shalom-records-date" />
        </div>
        @if ($filtered)
            <div class="mt-4"><x-ui.button variant="outline" size="sm" wire:click="clearFilters">Limpiar filtros</x-ui.button></div>
        @endif
    </x-ui.card>

    <x-ui.table id="shalom-synced-records">
        <thead><tr><th class="px-5 py-4">Fecha y hora</th><th class="px-5 py-4">Tipo</th><th class="px-5 py-4">Orden</th><th class="px-5 py-4">Destinatario</th><th class="px-5 py-4">Valor</th><th class="px-5 py-4">Sincronizado por</th></tr></thead>
        <tbody class="divide-y divide-white/5">
        @forelse ($records as $record)
            <tr wire:key="record-{{ $record->id }}">
                <td class="px-5 py-4 whitespace-nowrap">{{ $record->recorded_at?->timezone('America/Lima')->format('d/m/Y H:i:s') ?? '—' }}</td>
                <td class="px-5 py-4">{{ $record->isClave() ? 'Clave' : $record->field }}</td>
                <td class="px-5 py-4 font-mono">{{ $record->orderNumber() ?? '—' }}</td>
                <td class="px-5 py-4 font-mono">{{ $record->recipientDocument() ?? '—' }}</td>
                <td class="px-5 py-4">@include('livewire.admin.shalom-recordar.partials.value')</td>
                <td class="px-5 py-4"><a class="underline" href="{{ route('admin.shalom-recordar.installations.show', $record->installation_id) }}">{{ $record->user?->name ?? '—' }}</a></td>
            </tr>
        @empty
            <tr><td colspan="6" class="px-5 py-12"><x-ui.empty-state title="Sin registros" description="No hay registros sincronizados que coincidan con estos filtros." icon="⌁" /></td></tr>
        @endforelse
        </tbody>
    </x-ui.table>
    <x-ui.pagination :paginator="$records" scroll-to="#shalom-synced-records" />
</div>
