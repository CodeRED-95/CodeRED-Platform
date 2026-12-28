<?php

namespace App\Livewire\Admin\Agencies;

use App\Modules\Agencies\Jobs\SyncShalomAgenciesJob;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyImportRun;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class ShalomSync extends Component
{
    use WithFileUploads;

    public $chosenFile;

    public function mount(): void
    {
        Gate::authorize('import', Agency::class);
    }

    public function sync()
    {
        Gate::authorize('import', Agency::class);

        $maxKb = max(1, (int) config('services.shalom_extractor.max_file_mb', 10)) * 1024;
        // El Chosen es opcional: el extractor obtiene las agencias de
        // shalom.com.pe por su cuenta y este archivo solo aporta los textos
        // texto_chosen_*, que la SPA nueva ya no usa. Sin el, la sincronizacion
        // corre igual y los textos existentes se conservan.
        $this->validate(['chosenFile' => ['nullable', 'file', 'max:'.$maxKb]]);

        $run = AgencyImportRun::create([
            'type' => 'shalom_sync',
            'status' => 'pending',
            'stage' => 'En cola',
            'chosen_original_name' => $this->chosenFile?->getClientOriginalName(),
            'created_by' => Auth::id(),
        ]);

        $directory = 'imports/shalom/'.$run->id;
        $path = null;

        if ($this->chosenFile) {
            // El job lo lee del disco por defecto; sin indicarlo, Livewire lo
            // guardaría en el disco de sus temporales.
            $path = $this->chosenFile->storeAs($directory, 'chosen-original.json', config('filesystems.default'));
            $run->update(['chosen_storage_path' => $path]);
        }
        Storage::put($directory.'/extractor.log', '['.now()->toIso8601String()."] Ejecución creada.\n");

        SyncShalomAgenciesJob::dispatch($run->id, $path)
            ->onConnection('redis')
            ->onQueue('agency-imports')
            ->afterCommit();

        return redirect()->route('admin.agencies.import.run', $run);
    }

    public function render()
    {
        return view('livewire.admin.agencies.shalom-sync')->layout('layouts.app', ['pageTitle' => 'Sincronización Shalom']);
    }
}
