<?php

declare(strict_types=1);

namespace Tests\Feature\ShalomRecordar;

use App\Livewire\Admin\ShalomRecordar\InstallationShow;
use App\Livewire\Admin\ShalomRecordar\UserShow;
use App\Models\Role;
use App\Models\User;
use App\Modules\ShalomRecordar\Models\ShalomRecordarInstallation;
use App\Modules\ShalomRecordar\Models\ShalomRecordarRecord;
use App\Modules\ShalomRecordar\Services\ShalomRecordarSyncService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * Gestión de lotes de Shalom Recordar: ver, exportar, eliminar, filtro por
 * fecha y seguridad por propiedad. No dispara integraciones externas.
 */
class RecordarBatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $role = Role::query()->where('slug', 'super-admin')->firstOrFail();
        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }

    private function installationFor(User $user): ShalomRecordarInstallation
    {
        return ShalomRecordarInstallation::query()->create([
            'user_id' => $user->id,
            'installation_uuid' => (string) Str::uuid(),
            'extension_version' => '2.7.0',
            'last_synced_at' => now(),
        ]);
    }

    /**
     * Crea un registro. `$batch` va a sync_batch_id salvo que sea null, para
     * poder probar el lote heredado (sin sync_batch_id) que usa el fallback.
     */
    private function record(ShalomRecordarInstallation $inst, string $field, string $value, ?string $batch, ?string $when = null): ShalomRecordarRecord
    {
        $at = $when ? Carbon::parse($when) : now();

        return ShalomRecordarRecord::query()->create([
            'user_id' => $inst->user_id,
            'installation_id' => $inst->id,
            'installation_uuid' => $inst->installation_uuid,
            'record_hash' => hash('sha256', $field.$value.$at.mt_rand()),
            'field' => $field,
            'value' => $value,
            'recorded_at' => $at,
            'sync_batch_id' => $batch,
            'sync_cursor' => $at->toISOString(),
        ]);
    }

    /**
     * Regresión del bug real: los botones renderizaban `wire:click="viewBatch(@js($batchKey))"`
     * porque la directiva @js no se compila dentro de los atributos de un
     * componente, y Livewire recibía texto sin sentido. Se comprueba que el HTML
     * lleva claves base64 reales y nunca la directiva literal.
     */
    public function test_batch_action_buttons_render_a_parseable_wire_click(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        $this->record($inst, 'DNI', '12345678', 'batch-A');

        $key = base64_encode('batch-A');

        $html = Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->html();

        // Nunca debe filtrarse la directiva sin compilar.
        $this->assertStringNotContainsString('@js(', $html);

        // Los tres botones llevan la clave base64 concreta del lote.
        $this->assertStringContainsString("viewBatch('".$key."')", $html);
        $this->assertStringContainsString("exportBatch('".$key."')", $html);
        // El de eliminar pasa por confirm-dialog: las comillas se escapan a &#039;
        // (el navegador las decodifica), así que se busca el nombre + la clave.
        $this->assertMatchesRegularExpression('/deleteSyncBatch\((&#039;|\')'.preg_quote($key, '/').'/', $html);
    }

    public function test_deleting_a_batch_removes_only_its_records_and_updates_counters(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        $this->record($inst, 'DNI', '11111111', 'batch-A');
        $this->record($inst, 'DNI', '22222222', 'batch-A');
        $this->record($inst, 'DNI', '33333333', 'batch-B');

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->call('deleteSyncBatch', base64_encode('batch-A'))
            ->assertHasNoErrors();

        // Solo se borró el lote A.
        $this->assertSame(0, ShalomRecordarRecord::query()->where('installation_id', $inst->id)->where('sync_batch_id', 'batch-A')->count());
        $this->assertSame(1, ShalomRecordarRecord::query()->where('installation_id', $inst->id)->count());
    }

    /** El bug original: un lote sin sync_batch_id (clave por fallback) no se podía borrar. */
    public function test_deleting_a_legacy_batch_without_sync_batch_id_works(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        // sync_batch_id null: la clave del lote es el sync_cursor.
        $legacy = $this->record($inst, 'DNI', '44444444', null, '2026-08-10 10:00:00');
        $key = $legacy->sync_cursor;

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->call('deleteSyncBatch', base64_encode((string) $key))
            ->assertHasNoErrors();

        $this->assertSame(0, ShalomRecordarRecord::query()->where('installation_id', $inst->id)->count());
    }

    public function test_view_batch_shows_only_that_batch_records(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        $this->record($inst, 'DNI', 'AAA-11111111', 'batch-A');
        $this->record($inst, 'RUC', 'BBB-20123456789', 'batch-B');

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->call('viewBatch', base64_encode('batch-A'))
            ->assertSee('AAA-11111111')
            ->assertDontSee('BBB-20123456789');
    }

    public function test_batch_detail_search_filters_by_field_or_value(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        $this->record($inst, 'DNI', 'BUSCA-ESTO', 'batch-A');
        $this->record($inst, 'OS', 'OTRO-VALOR', 'batch-A');

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->call('viewBatch', base64_encode('batch-A'))
            ->set('search', 'BUSCA')
            ->assertSee('BUSCA-ESTO')
            ->assertDontSee('OTRO-VALOR');
    }

    public function test_batches_are_paginated_by_days_and_the_page_survives_opening_one(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        foreach (range(1, 11) as $day) {
            $this->record($inst, 'DNI', '1000000'.$day, 'batch-'.$day, sprintf('2026-08-%02d 09:00:00', $day));
        }
        // Un segundo lote el mismo día no ocupa otro día de la página.
        $this->record($inst, 'DNI', '20000000', 'batch-11b', '2026-08-11 19:30:00');

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->assertViewHas('batchDays', fn ($days) => $days->count() === 10 && $days->total() === 11)
            ->assertViewHas('batches', fn ($batches) => $batches->count() === 11)
            ->assertSee('Del 02/08/2026 al 11/08/2026')
            ->call('gotoPage', 2, 'lotes')
            ->assertViewHas('batches', fn ($batches) => $batches->pluck('batch_id')->all() === ['batch-1'])
            ->call('viewBatch', base64_encode('batch-1'))
            ->assertViewHas('batches', null)
            ->call('closeBatch')
            ->assertViewHas('batchDays', fn ($days) => $days->currentPage() === 2)
            // Al vaciar la última página se vuelve a la anterior.
            ->call('deleteSyncBatch', base64_encode('batch-1'))
            ->assertViewHas('batchDays', fn ($days) => $days->currentPage() === 1 && $days->count() === 10);
    }

    public function test_user_search_shows_neighbours_of_the_same_installation_separated_by_date(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        $other = $this->installationFor($admin);
        foreach (['2026-08-10', '2026-08-11'] as $day) {
            foreach (['40000001', '40000002', '45555555', '40000003', '40000004', '40000005'] as $i => $value) {
                $this->record($inst, 'DNI', $value, 'batch-'.$day, $day.' 09:00:0'.$i);
                $this->record($other, 'DNI', '9000000'.$i, 'batch-'.$day, $day.' 09:00:0'.$i);
            }
        }

        Livewire::actingAs($admin)
            ->test(UserShow::class, ['user' => $admin])
            ->call('gotoPage', 2)
            ->set('search', '45555555')
            ->assertViewHas('groups', fn ($groups) => array_column($groups, 'day') === ['2026-08-11', '2026-08-10']
                && $groups[0]['records']->pluck('value')->values()->all() === ['40000004', '40000003', '45555555', '40000002', '40000001'])
            ->assertSeeInOrder(['Martes 11 de agosto de 2026', 'Lunes 10 de agosto de 2026'])
            // El aviso de borrado cuenta todo lo del usuario, no lo filtrado.
            ->assertSee('24 registros serán eliminados');
    }

    public function test_close_results_of_different_days_are_not_merged(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        $this->record($inst, 'DNI', '45555555', 'batch-A', '2026-08-10 17:00:00');
        $this->record($inst, 'DNI', '45555555', 'batch-B', '2026-08-11 08:00:00');

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->set('search', '45555555')
            ->assertViewHas('groups', fn ($groups) => array_column($groups, 'day') === ['2026-08-11', '2026-08-10']);
    }

    public function test_document_search_shows_two_records_before_and_after_each_result(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        $other = $this->installationFor($admin);
        // Todos en el mismo segundo: el orden lo decide el id.
        foreach (range(1, 9) as $n) {
            $this->record($inst, 'DNI', '4000000'.$n, $n < 5 ? 'batch-A' : 'batch-B', '2026-08-10 09:00:00');
            $this->record($other, 'DNI', '9000000'.$n, 'batch-A', '2026-08-10 09:00:00');
        }
        $values = fn (array $groups): array => array_map(fn (array $group) => $group['records']->pluck('value')->values()->all(), $groups);

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            // Sin abrir un lote se busca en toda la instalación.
            ->set('search', '40000005')
            ->assertViewHas('groups', fn ($groups) => $values($groups) === [['40000007', '40000006', '40000005', '40000004', '40000003']])
            // En el extremo solo hay vecinos por un lado.
            ->set('search', '40000009')
            ->assertViewHas('groups', fn ($groups) => $values($groups) === [['40000009', '40000008', '40000007']])
            // Dentro de un lote, los vecinos son de ese lote.
            ->call('viewBatch', base64_encode('batch-B'))
            ->set('search', '40000005')
            ->assertViewHas('groups', fn ($groups) => $values($groups) === [['40000007', '40000006', '40000005']])
            ->set('search', '99999999')
            ->assertSee('Sin registros');
    }

    public function test_close_results_share_one_group_without_repeating_rows(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        foreach (['40000001', '40000002', '45555555', '40000003', '45555555', '40000004', '40000005', '40000006', '40000007', '40000008', '45555555'] as $i => $value) {
            $this->record($inst, 'DNI', $value, 'batch-A', sprintf('2026-08-10 09:00:%02d', $i));
        }

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->set('search', '45555555')
            ->assertViewHas('groups', fn ($groups) => count($groups) === 2
                && $groups[0]['records']->pluck('value')->values()->all() === ['45555555', '40000008', '40000007']
                && count($groups[1]['matches']) === 2
                && $groups[1]['records']->pluck('value')->values()->all() === ['40000005', '40000004', '45555555', '40000003', '45555555', '40000002', '40000001']);
    }

    public function test_searching_goes_back_to_the_first_page(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        foreach (range(10, 40) as $n) {
            $this->record($inst, 'DNI', '400000'.$n, 'batch-A');
        }

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->call('viewBatch', base64_encode('batch-A'))
            ->call('gotoPage', 2)
            ->set('search', '40000012')
            ->assertViewHas('records', fn ($records) => $records->currentPage() === 1 && $records->count() === 1);
    }

    public function test_date_filter_uses_the_lima_day(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        // 20:00 en Lima ya es el día siguiente en UTC.
        $this->record($inst, 'DNI', '40000001', 'batch-noche', '2026-08-10T20:00:00-05:00');

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->set('date', '2026-08-10')
            ->assertViewHas('batches', fn ($batches) => $batches->count() === 1)
            ->set('date', '2026-08-11')
            ->assertViewHas('batches', fn ($batches) => $batches->count() === 0);
    }

    public function test_date_filter_limits_batches_and_can_be_cleared(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        $this->record($inst, 'DNI', 'HOY', 'batch-hoy', '2026-08-10 09:00:00');
        $this->record($inst, 'DNI', 'AYER', 'batch-ayer', '2026-08-09 09:00:00');

        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->set('date', '2026-08-10')
            ->assertViewHas('batches', fn ($batches) => $batches->count() === 1 && $batches->first()->batch_id === 'batch-hoy')
            ->call('clearDate')
            ->assertViewHas('batches', fn ($batches) => $batches->count() === 2);
    }

    public function test_export_batch_returns_a_valid_xlsx_with_context_and_records(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        $this->record($inst, 'DNI', '12345678', 'batch-X');
        $this->record($inst, 'RUC', '20123456789', 'batch-X');

        // La acción de Livewire devuelve una descarga; el contenido del .xlsx
        // se valida ejecutando el servicio directamente.
        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->call('exportBatch', base64_encode('batch-X'))
            ->assertHasNoErrors();

        $export = app(ShalomRecordarSyncService::class)->exportBatchToXlsx($inst, 'batch-X');
        $this->assertStringEndsWith('.xlsx', $export['filename']);
        $this->assertSame(2, $export['records_count']);

        // Es un ZIP OOXML válido y contiene la hoja y los valores exportados.
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($export['path']) === true);
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($export['path']);

        $this->assertStringContainsString($inst->installation_uuid, $sheet);
        $this->assertStringContainsString('12345678', $sheet);
        $this->assertStringContainsString('20123456789', $sheet);
        $this->assertStringContainsString('Fecha', $sheet);
    }

    public function test_a_user_cannot_manage_batches_of_another_user(): void
    {
        $owner = User::factory()->create();
        $owner->roles()->attach(Role::query()->where('slug', 'viewer')->firstOrFail());
        $inst = $this->installationFor($owner);
        $this->record($inst, 'DNI', '99999999', 'batch-A');

        $intruder = User::factory()->create();
        $intruder->roles()->attach(Role::query()->where('slug', 'viewer')->firstOrFail());

        // Ni siquiera puede montar la vista de una instalación ajena.
        Livewire::actingAs($intruder)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->assertForbidden();
    }

    public function test_owner_viewer_can_view_and_export_but_never_delete_or_revoke(): void
    {
        $owner = User::factory()->create();
        $owner->roles()->attach(Role::query()->where('slug', 'viewer')->firstOrFail());
        $registered = app(ShalomRecordarSyncService::class)->registerInstallation($owner, [
            'installation_uuid' => (string) Str::uuid(),
            'extension_version' => '2.9.15',
        ]);
        $inst = $registered['installation'];
        $this->record($inst, 'DNI', '12312312', 'batch-A');
        $key = base64_encode('batch-A');
        $forbidden = ['Eliminar lote', 'Eliminar sincronizaciones', 'Revocar token', 'Eliminar instalación'];

        $show = fn () => Livewire::actingAs($owner)->test(InstallationShow::class, ['installation' => $inst]);
        $userShow = fn () => Livewire::actingAs($owner)->test(UserShow::class, ['user' => $owner]);

        $show()->assertOk()->assertSee('Ver lote')->assertSee('Exportar Excel')->assertDontSee($forbidden);
        $userShow()->assertOk()->assertSee('Ver datos')->assertDontSee($forbidden);
        $show()->call('exportBatch', $key)->assertHasNoErrors()->assertFileDownloaded();

        // Ocultar los botones no basta: el servidor rechaza la llamada directa.
        $show()->call('deleteSyncBatch', $key)->assertForbidden();
        $show()->call('deleteInstallationSyncs')->assertForbidden();
        $show()->call('revokeInstallationToken')->assertForbidden();
        $show()->call('deleteInstallation')->assertForbidden();
        $userShow()->call('deleteAllSyncs')->assertForbidden();
        $userShow()->call('revokeInstallationToken', $inst->id)->assertForbidden();

        $this->assertSame(1, ShalomRecordarRecord::query()->where('installation_id', $inst->id)->count());
        $this->assertNull($inst->fresh()->syncToken?->revoked_at);

        // La extensión del usuario sigue sincronizando.
        $sync = app(ShalomRecordarSyncService::class)->syncRecords($owner, $inst, [
            ['field' => 'DNI', 'value' => '45645645', 'timestamp' => '2026-12-28T20:00:00Z'],
        ]);
        $this->assertSame(1, $sync['created']);

        // El administrador sí los ve.
        Livewire::actingAs($this->admin())->test(InstallationShow::class, ['installation' => $inst])->assertSee($forbidden);
    }

    public function test_the_general_records_list_below_batches_is_gone(): void
    {
        $admin = $this->admin();
        $inst = $this->installationFor($admin);
        $this->record($inst, 'DNI', 'SOLO-EN-DETALLE', 'batch-A');

        // Sin abrir un lote, el valor no aparece: ya no hay lista general.
        Livewire::actingAs($admin)
            ->test(InstallationShow::class, ['installation' => $inst])
            ->assertDontSee('SOLO-EN-DETALLE')
            ->assertSee('Lotes de sincronización');
    }
}
