<?php

declare(strict_types=1);

namespace App\Livewire\Admin\ShalomRecordar;

use App\Livewire\Admin\ShalomRecordar\Concerns\RevealsClaves;
use App\Modules\ShalomRecordar\Models\ShalomRecordarRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Todo lo sincronizado por las extensiones, en una sola lista. */
class Records extends Component
{
    use RevealsClaves;
    use WithPagination;

    /** Opción del filtro => etiqueta. */
    public const TYPES = [
        'paquetes' => 'Claves de paquetes',
        'todos' => 'Todo',
        'claves' => 'Todas las claves',
        'OS' => 'Órdenes (OS)',
        'DNI' => 'DNI',
        'RUC' => 'RUC',
        'CE' => 'CE',
        'PS' => 'Pasaporte',
    ];

    #[Url]
    public string $search = '';

    #[Url]
    public string $type = 'paquetes';

    /** Día en hora de Lima: Y-m-d. */
    #[Url]
    public string $date = '';

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user?->hasPermission('shalom-recordar.view') || $user?->hasPermission('shalom-recordar.view-own'), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type', 'date'], true)) {
            $this->hideClave();
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'type', 'date');
        $this->hideClave();
        $this->resetPage();
    }

    public function render(): View
    {
        $day = $this->day();

        $records = ShalomRecordarRecord::query()
            ->with(['user:id,name', 'installation:id,device_name'])
            ->when(! auth()->user()->hasPermission('shalom-recordar.view'), fn (Builder $query) => $query->where('user_id', auth()->id()))
            ->when($this->type === 'paquetes', fn (Builder $query) => $query->where('field', 'like', 'Clave %'))
            ->when($this->type === 'claves', fn (Builder $query) => $query->claves())
            ->when(! in_array($this->type, ['paquetes', 'claves', 'todos'], true), fn (Builder $query) => $query->where('field', $this->type))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->matching(trim($this->search)))
            ->when($day !== null, fn (Builder $query) => $query
                ->where('recorded_at', '>=', $day->toIso8601String())
                ->where('recorded_at', '<', $day->copy()->addDay()->toIso8601String()))
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.admin.shalom-recordar.records', [
            'records' => $records,
            'types' => self::TYPES,
            'filtered' => $this->search !== '' || $this->date !== '' || $this->type !== 'paquetes',
        ])->layout('layouts.app', ['pageTitle' => 'Registros sincronizados']);
    }

    private function day(): ?Carbon
    {
        return Carbon::hasFormat($this->date, 'Y-m-d')
            ? Carbon::createFromFormat('!Y-m-d', $this->date, 'America/Lima')
            : null;
    }
}
