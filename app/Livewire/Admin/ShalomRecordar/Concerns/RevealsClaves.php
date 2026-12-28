<?php

declare(strict_types=1);

namespace App\Livewire\Admin\ShalomRecordar\Concerns;

use App\Core\Audit\AuditLogger;
use App\Modules\ShalomRecordar\Models\ShalomRecordarRecord;
use Livewire\Attributes\Locked;

/**
 * Muestra una clave a la vez, solo a quien puede verla, y deja constancia.
 */
trait RevealsClaves
{
    /** Bloqueado: el navegador no puede cambiarlo sin pasar por revealClave(). */
    #[Locked]
    public ?int $revealedId = null;

    public function revealClave(int $recordId, AuditLogger $audit): void
    {
        $record = ShalomRecordarRecord::query()->findOrFail($recordId);
        abort_unless($record->isClave() && $this->canRevealClave($record), 403);

        $audit->log($record, 'shalom_recordar_clave_revealed', [], ['installation_id' => $record->installation_id], []);
        $this->revealedId = $record->id;
    }

    public function hideClave(): void
    {
        $this->revealedId = null;
    }

    /** El dueño del registro o quien gestiona Shalom Recordar. */
    public function canRevealClave(ShalomRecordarRecord $record): bool
    {
        $user = auth()->user();

        return (bool) ($user?->hasPermission('shalom-recordar.manage')
            || ($user?->hasPermission('shalom-recordar.view-own') && $user->id === $record->user_id));
    }
}
