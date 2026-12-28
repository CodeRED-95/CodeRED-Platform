{{-- Valor de un registro. Las claves salen ocultas; el texto real solo llega al
     navegador después de pulsar "Mostrar" y comprobar el permiso. --}}
@if (! $record->isClave())
    {{ $record->value }}
@elseif ($this->revealedId === $record->id && $this->canRevealClave($record))
    <span class="inline-flex items-center gap-3">
        <span class="font-mono font-medium">{{ $record->value ?? 'No se pudo descifrar' }}</span>
        <x-ui.button size="sm" variant="outline" wire:click="hideClave">Ocultar</x-ui.button>
    </span>
@else
    <span class="inline-flex items-center gap-3">
        <span class="font-mono" aria-label="Clave oculta">••••</span>
        @if ($this->canRevealClave($record))
            <x-ui.button size="sm" variant="outline" wire:click="revealClave({{ $record->id }})">Mostrar</x-ui.button>
        @endif
    </span>
@endif
