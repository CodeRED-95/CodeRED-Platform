<div class="space-y-8">
    <x-ui.page-header title="Instalación Shalom Recordar" subtitle="Detalle de la instalación y sus lotes de sincronización." />

    <x-ui.card>
        <dl class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div><dt class="text-sm text-[color:var(--color-text-secondary)]">Usuario</dt><dd class="mt-1 font-medium">{{ $installation->user->name }}</dd></div>
            <div><dt class="text-sm text-[color:var(--color-text-secondary)]">UUID</dt><dd class="mt-1 font-mono text-xs">{{ $installation->installation_uuid }}</dd></div>
            <div><dt class="text-sm text-[color:var(--color-text-secondary)]">Versión</dt><dd class="mt-1 font-medium">{{ $installation->extension_version }}</dd></div>
            <div><dt class="text-sm text-[color:var(--color-text-secondary)]">Última sincronización</dt><dd class="mt-1 font-medium">{{ $installation->last_synced_at?->timezone('America/Lima')->format('d/m/Y H:i') ?? '—' }}</dd></div>
        </dl>
        @if ($canManage)
            <div class="mt-6 flex flex-wrap gap-2">
                <x-ui.confirm-dialog id="installation-delete-syncs" title="Eliminar sincronizaciones" message="Se eliminarán todas las sincronizaciones de esta instalación. La cuenta y la instalación se conservarán." confirm-label="Eliminar sincronizaciones" confirm-action="deleteInstallationSyncs">
                    <x-slot:trigger><x-ui.button variant="danger">Eliminar sincronizaciones</x-ui.button></x-slot:trigger>
                </x-ui.confirm-dialog>
                <x-ui.confirm-dialog id="installation-revoke-token" title="Revocar token" message="La instalación dejará de sincronizar hasta que se emita un nuevo token." confirm-label="Revocar token" confirm-action="revokeInstallationToken">
                    <x-slot:trigger><x-ui.button variant="danger">Revocar token</x-ui.button></x-slot:trigger>
                </x-ui.confirm-dialog>
                <x-ui.confirm-dialog id="installation-delete" title="Eliminar instalación" message="Se eliminarán la instalación, sus sincronizaciones y su token asociado. La cuenta del usuario no se borrará." confirm-label="Eliminar instalación" confirm-action="deleteInstallation">
                    <x-slot:trigger><x-ui.button variant="danger">Eliminar instalación</x-ui.button></x-slot:trigger>
                </x-ui.confirm-dialog>
            </div>
        @endif
    </x-ui.card>

    {{-- Buscador: en el lote abierto o, si no hay, en toda la instalación --}}
    <x-ui.card>
        @if ($this->batch !== '')
            <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="font-medium">Detalle del lote</p>
                    <p class="font-mono text-xs text-[color:var(--color-text-secondary)]">{{ Str::limit($this->batch, 48) }}</p>
                </div>
                <x-ui.button variant="outline" size="sm" wire:click="closeBatch">Volver a los lotes</x-ui.button>
            </div>
        @endif
        <div class="grid gap-3 md:grid-cols-3">
            <div class="md:col-span-2">
                <x-ui.search-box wire:model.live.debounce.400ms="search" id="shalom-installation-search" :label="$this->batch !== '' ? 'Buscar en el lote' : 'Buscar en toda la instalación'" placeholder="DNI u OS" />
            </div>
            @if ($this->batch === '')
                <x-ui.input type="date" wire:model.live="date" label="Filtrar por fecha" id="shalom-batch-date" />
            @endif
        </div>
        @if ($search !== '' || ($date !== '' && $this->batch === ''))
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($search !== '')
                    <x-ui.button variant="outline" size="sm" wire:click="clearSearch">Limpiar búsqueda</x-ui.button>
                @endif
                @if ($date !== '' && $this->batch === '')
                    <x-ui.button variant="outline" size="sm" wire:click="clearDate">Limpiar fecha</x-ui.button>
                @endif
            </div>
        @endif
    </x-ui.card>

    @if ($batches !== null)
        <x-ui.card id="shalom-recordar-batches">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-medium">Lotes de sincronización</p>
                    <p class="text-sm text-[color:var(--color-text-secondary)]">{{ $canManage ? 'Consulta, exporta o elimina cada lote de forma independiente.' : 'Consulta o exporta cada lote de forma independiente.' }}</p>
                </div>
                @if ($batchDays->isNotEmpty())
                    @php
                        $shownDays = $batchDays->getCollection()->keys()->map(fn ($day) => \Illuminate\Support\Carbon::parse($day)->format('d/m/Y'));
                    @endphp
                    <span class="text-sm text-[color:var(--color-text-secondary)]">{{ $shownDays->count() > 1 ? 'Del '.$shownDays->last().' al '.$shownDays->first() : $shownDays->first() }}</span>
                @endif
            </div>

            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-[color:var(--color-text-muted)]">
                        <tr>
                            <th class="p-3">Fecha</th>
                            <th class="p-3">Registros</th>
                            <th class="p-3">Lote</th>
                            <th class="p-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($batches as $batch)
                            @php
                                $batchKey = base64_encode((string) $batch->batch_id);
                                $first = $batch->first_at ? \Illuminate\Support\Carbon::parse($batch->first_at)->timezone('America/Lima') : null;
                                $last = $batch->last_at ? \Illuminate\Support\Carbon::parse($batch->last_at)->timezone('America/Lima') : null;
                            @endphp
                            <tr wire:key="batch-{{ md5((string) $batch->batch_id) }}">
                                <td class="p-3 whitespace-nowrap">
                                    @if ($first && $last)
                                        <span class="font-medium">{{ $first->format('d/m/Y') }}</span>
                                        <span class="text-xs text-[color:var(--color-text-secondary)]">{{ $first->format('H:i') }} a {{ $last->format($first->isSameDay($last) ? 'H:i' : 'd/m/Y H:i') }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="p-3">{{ $batch->records_count }}</td>
                                <td class="p-3 font-mono text-xs text-[color:var(--color-text-secondary)]">{{ Str::limit($batch->batch_id, 32) }}</td>
                                <td class="p-3">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        {{-- La clave va en base64 (sin comillas ni espacios), interpolada con
                                             {{ }} porque la directiva @js NO se compila dentro de los atributos
                                             de un componente y llegaría literal a Livewire, rompiendo el click. --}}
                                        <x-ui.button size="sm" variant="outline" wire:click="viewBatch('{{ $batchKey }}')">Ver lote</x-ui.button>
                                        @if ($canExport)
                                            <x-ui.button size="sm" variant="secondary" wire:click="exportBatch('{{ $batchKey }}')">Exportar Excel</x-ui.button>
                                        @endif
                                        @if ($canManage)
                                            <x-ui.confirm-dialog
                                                id="delete-batch-{{ md5((string) $batch->batch_id) }}"
                                                title="Eliminar lote"
                                                message="Se eliminarán {{ $batch->records_count }} registros de este lote. Esta acción no se puede deshacer."
                                                confirm-label="Eliminar lote"
                                                confirm-action="deleteSyncBatch('{{ $batchKey }}')">
                                                <x-slot:trigger><x-ui.button size="sm" variant="danger">Eliminar lote</x-ui.button></x-slot:trigger>
                                            </x-ui.confirm-dialog>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-8 text-center text-[color:var(--color-text-muted)]">{{ $date !== '' ? 'No hay lotes para la fecha seleccionada.' : 'No hay lotes de sincronización.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $batchDays->onEachSide(1)->links('vendor.pagination.codered', ['scrollTo' => '#shalom-recordar-batches']) }}</div>
        </x-ui.card>
    @else
        <x-ui.card id="shalom-recordar-batch-records">
            @if ($search !== '')
                <p class="font-medium">{{ $records->total() }} {{ Str::plural('resultado', $records->total()) }}</p>
                @if ($groups)
                    <p class="text-sm text-[color:var(--color-text-secondary)]">Cada resultado aparece con los 2 registros anteriores y los 2 posteriores.</p>
                @endif
            @endif

            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-[color:var(--color-text-muted)]"><tr><th class="p-3">Fecha</th><th class="p-3">Campo</th><th class="p-3">Valor</th></tr></thead>
                    @if ($groups)
                        @include('livewire.admin.shalom-recordar.partials.search-results', ['cell' => 'p-3', 'withSource' => false])
                    @else
                        <tbody class="divide-y divide-white/5">
                            @forelse ($records as $record)
                                <tr wire:key="record-{{ $record->id }}">
                                    <td class="p-3">{{ $record->recorded_at?->timezone('America/Lima')->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td class="p-3">{{ $record->field }}</td>
                                    <td class="p-3">@include('livewire.admin.shalom-recordar.partials.value')</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="p-8"><x-ui.empty-state title="Sin registros" description="No hay coincidencias para la búsqueda actual." icon="⌁" /></td></tr>
                            @endforelse
                        </tbody>
                    @endif
                </table>
            </div>

            <div class="mt-4"><x-ui.pagination :paginator="$records" scroll-to="#shalom-recordar-batch-records" /></div>
        </x-ui.card>
    @endif
</div>
