<?php

declare(strict_types=1);

namespace App\Livewire\Admin\ShalomRecordar;

use App\Core\Audit\AuditLogger;
use App\Livewire\Admin\ShalomRecordar\Concerns\RevealsClaves;
use App\Models\User;
use App\Modules\ShalomRecordar\Models\ShalomRecordarInstallation;
use App\Modules\ShalomRecordar\Models\ShalomRecordarRecord;
use App\Modules\ShalomRecordar\Services\ShalomRecordarSyncService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class UserShow extends Component
{
    use RevealsClaves;
    use WithPagination;

    #[Url]
    public string $search = '';

    public User $user;

    public function mount(User $user): void
    {
        abort_unless(auth()->user()?->hasPermission('shalom-recordar.view') || (auth()->user()?->hasPermission('shalom-recordar.view-own') && auth()->id() === $user->id), 403);
        $this->user = $user;
    }

    public function updatedSearch(): void
    {
        $this->hideClave();
        $this->resetPage();
    }

    public function render(ShalomRecordarSyncService $service): View
    {
        $withNeighbours = $service->isDocumentSearch($this->search);

        $installations = ShalomRecordarInstallation::query()
            ->where('user_id', $this->user->id)
            ->withCount('records')
            ->latest('updated_at')
            ->get();

        $records = ShalomRecordarRecord::query()
            ->where('user_id', $this->user->id)
            ->when($this->search !== '', fn ($query) => $query->matching(trim($this->search)))
            ->latest('recorded_at')
            ->latest('id')
            ->paginate($withNeighbours ? 5 : 15);

        $groups = $withNeighbours ? $service->withNeighbours($records->items()) : null;
        // El borrado afecta a todo lo del usuario, no a lo que muestre la búsqueda.
        $totalRecords = (int) $installations->sum('records_count');

        $canManage = Gate::allows('shalom-recordar.manage');

        return view('livewire.admin.shalom-recordar.user-show', compact('installations', 'records', 'groups', 'totalRecords', 'canManage'))
            ->layout('layouts.app', ['pageTitle' => 'Shalom Recordar · '.$this->user->name]);
    }

    public function deleteAllSyncs(AuditLogger $audit): void
    {
        Gate::authorize('shalom-recordar.manage');

        $count = ShalomRecordarRecord::query()->where('user_id', $this->user->id)->count();

        DB::transaction(function () use ($audit, $count): void {
            $records = ShalomRecordarRecord::query()->where('user_id', $this->user->id)->get();

            foreach ($records as $record) {
                $audit->log($record, 'shalom_recordar_user_records_deleted', [
                    'user_id' => $this->user->id,
                ], [], ['user_id']);
                $record->delete();
            }

            $audit->log($this->user, 'shalom_recordar_user_syncs_deleted', [
                'user_id' => $this->user->id,
                'records' => $count,
            ], [], ['user_id', 'records']);
        });

        $this->dispatch('toast', type: 'success', message: $count.' sincronizaciones del usuario eliminadas.');
    }

    public function revokeInstallationToken(int $installationId, AuditLogger $audit): void
    {
        Gate::authorize('shalom-recordar.manage');

        $installation = ShalomRecordarInstallation::query()
            ->where('user_id', $this->user->id)
            ->findOrFail($installationId);

        app(ShalomRecordarSyncService::class)->revokeInstallationToken($installation, $audit);
        $this->dispatch('toast', type: 'success', message: 'Token de la instalación revocado.');
    }
}
