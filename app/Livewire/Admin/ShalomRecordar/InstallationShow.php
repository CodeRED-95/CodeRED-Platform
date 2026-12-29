<?php

declare(strict_types=1);

namespace App\Livewire\Admin\ShalomRecordar;

use App\Core\Audit\AuditLogger;
use App\Livewire\Admin\ShalomRecordar\Concerns\RevealsClaves;
use App\Modules\ShalomRecordar\Models\ShalomRecordarInstallation;
use App\Modules\ShalomRecordar\Models\ShalomRecordarRecord;
use App\Modules\ShalomRecordar\Services\ShalomRecordarSyncService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstallationShow extends Component
{
    use RevealsClaves;
    use WithPagination;

    private const DAYS_PER_PAGE = 10;

    /** Busca por campo o valor en el lote abierto o, si no hay, en toda la instalación. */
    #[Url]
    public string $search = '';

    /** Día en hora de Lima para acotar los lotes y la búsqueda general: Y-m-d. */
    #[Url]
    public string $date = '';

    /** Lote actualmente abierto en el detalle (su clave canónica). */
    #[Url]
    public string $batch = '';

    public ShalomRecordarInstallation $installation;

    public function mount(ShalomRecordarInstallation $installation): void
    {
        $this->authorizeAccess($installation);
        $this->installation = $installation->load('user');
    }

    /**
     * Acceso permitido a un administrador (shalom-recordar.view / .manage) o al
     * dueño de la instalación (shalom-recordar.view-own). Nunca a instalaciones
     * de otro usuario.
     */
    private function authorizeAccess(ShalomRecordarInstallation $installation): void
    {
        $user = auth()->user();
        $allowed = $user?->hasPermission('shalom-recordar.view')
            || ($user?->hasPermission('shalom-recordar.view-own') && $user->id === $installation->user_id);

        abort_unless($allowed, 403);
    }

    /** Exportar un lote: quien gestiona Shalom Recordar o el dueño de la instalación. */
    private function canExport(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->hasPermission('shalom-recordar.manage')
            || ($user?->hasPermission('shalom-recordar.view-own') && $user->id === $this->installation->user_id));
    }

    public function updatedDate(): void
    {
        // Al cambiar el filtro se cierra el detalle abierto y se vuelve al inicio.
        $this->batch = '';
        $this->hideClave();
        $this->resetPage();
        $this->resetPage('lotes');
    }

    public function clearDate(): void
    {
        $this->date = '';
        $this->updatedDate();
    }

    public function updatedSearch(): void
    {
        $this->hideClave();
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->updatedSearch();
    }

    /**
     * Las claves de lote pueden contener espacios y dos puntos (cuando derivan
     * de `recorded_at::text`), lo que rompería la llamada en `wire:click`. Por
     * eso la vista las pasa en base64 y aquí se decodifican.
     */
    private function decodeKey(string $encoded): string
    {
        $decoded = base64_decode($encoded, true);

        return $decoded === false ? $encoded : $decoded;
    }

    public function viewBatch(string $encodedKey): void
    {
        $this->authorizeAccess($this->installation);
        $this->batch = $this->decodeKey($encodedKey);
        $this->clearSearch();
    }

    public function closeBatch(): void
    {
        // La página de lotes se conserva para volver al mismo punto de la lista.
        $this->batch = '';
        $this->clearSearch();
    }

    public function deleteSyncBatch(string $encodedKey, AuditLogger $audit): void
    {
        Gate::authorize('shalom-recordar.manage');

        $batchKey = $this->decodeKey($encodedKey);
        $deleted = app(ShalomRecordarSyncService::class)->deleteSyncBatch($this->installation, $batchKey, $audit);

        if ($this->batch === $batchKey) {
            $this->closeBatch();
        }

        // Livewire re-renderiza y recalcula los contadores automáticamente.
        $this->dispatch('toast', type: 'success', message: $deleted.' registros eliminados del lote.');
    }

    public function exportBatch(string $encodedKey): StreamedResponse
    {
        abort_unless($this->canExport(), 403);

        $export = app(ShalomRecordarSyncService::class)->exportBatchToXlsx($this->installation, $this->decodeKey($encodedKey));

        return response()->streamDownload(function () use ($export): void {
            $handle = fopen($export['path'], 'rb');
            if ($handle !== false) {
                fpassthru($handle);
                fclose($handle);
            }
            @unlink($export['path']);
        }, $export['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function revokeInstallationToken(AuditLogger $audit): void
    {
        Gate::authorize('shalom-recordar.manage');

        app(ShalomRecordarSyncService::class)->revokeInstallationToken($this->installation, $audit);
        $this->dispatch('toast', type: 'success', message: 'Token de la instalación revocado.');
    }

    public function deleteInstallationSyncs(AuditLogger $audit): void
    {
        Gate::authorize('shalom-recordar.manage');

        $count = app(ShalomRecordarSyncService::class)->deleteInstallationSyncs($this->installation, $audit);
        $this->closeBatch();
        $this->dispatch('toast', type: 'success', message: $count.' registros eliminados de la instalación.');
    }

    public function deleteInstallation(AuditLogger $audit): void
    {
        Gate::authorize('shalom-recordar.manage');

        app(ShalomRecordarSyncService::class)->deleteInstallation($this->installation, $audit);
        $this->dispatch('toast', type: 'success', message: 'Instalación eliminada.');
        $this->redirectRoute('admin.shalom-recordar.users.show', ['user' => $this->installation->user_id]);
    }

    /**
     * Lotes agrupados por día (hora de Lima, según su último registro). Se pagina
     * por días y no por lotes: un día puede tener varios.
     *
     * @return LengthAwarePaginator<(int|string), Collection<int, ShalomRecordarRecord>>
     */
    private function batchDays(): LengthAwarePaginator
    {
        $batchKeySql = ShalomRecordarSyncService::BATCH_KEY_SQL;

        $days = ShalomRecordarRecord::query()
            ->selectRaw($batchKeySql.' as batch_id')
            ->selectRaw('count(*) as records_count')
            ->selectRaw('min(recorded_at) as first_at')
            ->selectRaw('max(recorded_at) as last_at')
            ->where('installation_id', $this->installation->id)
            ->onDay($this->date)
            ->groupByRaw($batchKeySql)
            ->orderByDesc('last_at')
            ->orderBy('batch_id')
            ->get()
            ->groupBy(fn (ShalomRecordarRecord $batch): string => Carbon::parse($batch->getAttribute('last_at'))->timezone('America/Lima')->toDateString());

        // Al eliminar el último lote de la última página, esta deja de existir.
        $lastPage = max(1, (int) ceil($days->count() / self::DAYS_PER_PAGE));
        $page = LengthAwarePaginator::resolveCurrentPage('lotes');
        if ($page > $lastPage) {
            $page = $lastPage;
            $this->setPage($page, 'lotes');
        }

        return new LengthAwarePaginator($days->forPage($page, self::DAYS_PER_PAGE), $days->count(), self::DAYS_PER_PAGE, $page, ['pageName' => 'lotes']);
    }

    /**
     * La vista muestra una sola cosa a la vez: los lotes, un lote abierto o los
     * resultados de la búsqueda (en el lote abierto o, si no hay, en toda la instalación).
     */
    public function render(): View
    {
        $service = app(ShalomRecordarSyncService::class);
        $term = trim($this->search);
        $batchDays = $records = $groups = null;
        $withNeighbours = $service->isDocumentSearch($term);

        if ($this->batch === '' && $term === '') {
            $batchDays = $this->batchDays();
        } else {
            $scope = $this->batch !== ''
                ? $service->batchRecordsQuery($this->installation, $this->batch)
                : ShalomRecordarRecord::query()->where('installation_id', $this->installation->id)->orderByDesc('recorded_at')->orderByDesc('id');

            $records = $scope
                ->when($term !== '', fn (Builder $query) => $query->matching($term))
                ->when($this->batch === '', fn (Builder $query) => $query->onDay($this->date))
                ->paginate($withNeighbours ? 5 : 20);

            if ($withNeighbours) {
                $groups = $service->withNeighbours($records->items(), $this->batch);
            }
        }

        return view('livewire.admin.shalom-recordar.installation-show', [
            'batchDays' => $batchDays,
            'batches' => $batchDays?->getCollection()->flatten(1),
            'records' => $records,
            'groups' => $groups,
            // Eliminar y revocar es solo del administrador; el dueño consulta y exporta lo suyo.
            'canManage' => Gate::allows('shalom-recordar.manage'),
            'canExport' => $this->canExport(),
        ])->layout('layouts.app', ['pageTitle' => 'Instalación Shalom Recordar']);
    }
}
