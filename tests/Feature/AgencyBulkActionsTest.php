<?php

namespace Tests\Feature;

use App\Livewire\Admin\Agencies\Index;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\Agencies\Actions\BulkActivateAgenciesAction;
use App\Modules\Agencies\Actions\BulkDeactivateAgenciesAction;
use App\Modules\Agencies\Actions\BulkForceDeleteAgenciesAction;
use App\Modules\Agencies\Actions\BulkRestoreAgenciesAction;
use App\Modules\Agencies\Enums\AgencyStatus;
use App\Modules\Agencies\Models\Agency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AgencyBulkActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_select_all_only_selects_current_filtered_page_and_filter_change_clears_selection(): void
    {
        $actor = $this->actor(['agencies.view', 'agencies.manage_status']);
        Agency::factory()->count(18)->create(['status' => AgencyStatus::UnderReview]);
        Agency::factory()->count(3)->create(['status' => AgencyStatus::Active]);

        Livewire::actingAs($actor)->test(Index::class)
            ->set('status', AgencyStatus::UnderReview->value)
            ->call('togglePageSelection')
            ->assertSet('selectedAgencyIds', fn (array $ids): bool => count($ids) === 15)
            ->assertSee('agencias seleccionadas')
            ->set('department', 'Lima')
            ->assertSet('selectedAgencyIds', []);
    }

    public function test_single_selection_clear_and_indeterminate_contract_work(): void
    {
        $agency = Agency::factory()->create();
        Agency::factory()->create();
        $component = Livewire::actingAs($this->actor(['agencies.view', 'agencies.manage_status']))->test(Index::class)
            ->set('selectedAgencyIds', [(string) $agency->id])
            ->assertSee('agencia seleccionada')
            ->assertSeeHtml('.indeterminate = true');

        $component->call('clearSelection')->assertSet('selectedAgencyIds', []);
    }

    public function test_bulk_activation_changes_inactive_and_under_review_and_audits_actor(): void
    {
        $actor = $this->actor(['agencies.view', 'agencies.manage_status']);
        $review = Agency::factory()->create(['status' => AgencyStatus::UnderReview]);
        $active = Agency::factory()->create(['status' => AgencyStatus::Active]);
        $inactive = Agency::factory()->create(['status' => AgencyStatus::Inactive]);
        $closed = Agency::factory()->create(['status' => AgencyStatus::TemporarilyClosed]);
        $moved = Agency::factory()->create(['status' => AgencyStatus::Moved, 'has_moved' => true]);

        Livewire::actingAs($actor)->test(Index::class)
            ->set('selectedAgencyIds', [$review->id, $active->id, $inactive->id, $closed->id, $moved->id, 999999, $review->id])
            ->assertSee('Inactivas o en revisión que se activarán: 2.')
            ->assertSee('Se ignorarán: 4')
            ->call('prepareBulkAction', 'activate')
            ->call('activateSelected')
            ->assertSet('selectedAgencyIds', [])
            ->assertDispatched('toast');

        $this->assertSame(AgencyStatus::Active, $review->fresh()->status);
        $this->assertSame(AgencyStatus::Active, $active->fresh()->status);
        $this->assertSame(AgencyStatus::Active, $inactive->fresh()->status);
        $this->assertSame(AgencyStatus::TemporarilyClosed, $closed->fresh()->status);
        $this->assertSame(AgencyStatus::Moved, $moved->fresh()->status);
        $this->assertDatabaseHas('agency_change_logs', ['agency_id' => $inactive->id, 'user_id' => $actor->id, 'action' => 'updated']);
        $this->assertDatabaseHas('agency_sync_changes', ['agency_internal_id' => $inactive->id, 'operation' => 'upsert']);
        $this->assertDatabaseHas('agency_change_logs', ['agency_id' => $review->id, 'user_id' => $actor->id, 'action' => 'updated']);
        $this->assertDatabaseHas('agency_sync_changes', ['agency_internal_id' => $review->id, 'operation' => 'upsert']);
    }

    public function test_bulk_deactivation_sets_selected_agencies_to_inactive_without_trashed_changes(): void
    {
        $actor = $this->actor(['agencies.view', 'agencies.manage_status']);
        $active = Agency::factory()->create(['status' => AgencyStatus::Active]);
        $review = Agency::factory()->create(['status' => AgencyStatus::UnderReview]);
        $inactive = Agency::factory()->create(['status' => AgencyStatus::Inactive]);

        Livewire::actingAs($actor)->test(Index::class)
            ->set('selectedAgencyIds', [$active->id, $review->id, $inactive->id, 999999, $active->id])
            ->assertSee('Desactivar seleccionadas')
            ->call('prepareBulkAction', 'deactivate')
            ->call('deactivateSelected')
            ->assertSet('selectedAgencyIds', [])
            ->assertDispatched('toast');

        $this->assertSame(AgencyStatus::Inactive, $active->fresh()->status);
        $this->assertSame(AgencyStatus::Inactive, $review->fresh()->status);
        $this->assertSame(AgencyStatus::Inactive, $inactive->fresh()->status);
        $this->assertNotSoftDeleted($active);
        $this->assertNotSoftDeleted($review);
        $this->assertNotSoftDeleted($inactive);
    }

    public function test_bulk_deactivation_does_not_count_moved_agencies(): void
    {
        $this->actingAs($this->actor(['agencies.view', 'agencies.manage_status']));
        $moved = Agency::factory()->create(['status' => AgencyStatus::Moved, 'has_moved' => true]);

        $result = app(BulkDeactivateAgenciesAction::class)->execute([$moved->id]);

        $this->assertSame(0, $result['deactivated']);
        $this->assertSame(1, $result['ignored']);
        $this->assertSame(AgencyStatus::Moved, $moved->fresh()->status);
    }

    public function test_activating_the_whole_last_page_of_inactive_returns_to_an_existing_page(): void
    {
        Agency::factory()->count(18)->create(['status' => AgencyStatus::Inactive]);

        Livewire::actingAs($this->actor(['agencies.view', 'agencies.manage_status']))->test(Index::class)
            ->set('status', AgencyStatus::Inactive->value)
            ->call('gotoPage', 2)
            ->call('togglePageSelection')
            ->assertSet('selectedAgencyIds', fn (array $ids): bool => count($ids) === 3)
            ->call('prepareBulkAction', 'activate')
            ->call('activateSelected')
            ->assertSet('paginators.page', 1)
            ->assertDontSee('No hay agencias que coincidan');

        $this->assertSame(3, Agency::query()->where('status', AgencyStatus::Active)->count());
    }

    public function test_bulk_actions_require_confirmation(): void
    {
        $actor = $this->actor(['agencies.view', 'agencies.manage_status', 'agencies.delete']);
        $agency = Agency::factory()->create(['status' => AgencyStatus::UnderReview]);

        Livewire::actingAs($actor)->test(Index::class)->set('selectedAgencyIds', [$agency->id])
            ->call('activateSelected')->call('deleteSelected');

        $this->assertSame(AgencyStatus::UnderReview, $agency->fresh()->status);
        $this->assertNotSoftDeleted($agency);
    }

    public function test_bulk_delete_uses_soft_delete_and_clears_selection(): void
    {
        $actor = $this->actor(['agencies.view', 'agencies.delete']);
        $first = Agency::factory()->create();
        $second = Agency::factory()->create();

        Livewire::actingAs($actor)->test(Index::class)->set('selectedAgencyIds', [$first->id, $second->id, 999999])
            ->call('prepareBulkAction', 'delete')->call('deleteSelected')
            ->assertSet('selectedAgencyIds', [])->assertDispatched('toast');

        $this->assertSoftDeleted($first);
        $this->assertSoftDeleted($second);
        $this->assertDatabaseHas('agency_change_logs', ['agency_id' => $first->id, 'user_id' => $actor->id, 'action' => 'deleted']);
        $this->assertDatabaseHas('agency_sync_changes', ['agency_internal_id' => $first->id, 'operation' => 'delete']);
    }

    public function test_unauthorized_user_cannot_execute_bulk_actions(): void
    {
        $actor = $this->actor(['agencies.view']);
        $review = Agency::factory()->create(['status' => AgencyStatus::UnderReview]);

        Livewire::actingAs($actor)->test(Index::class)->set('selectedAgencyIds', [$review->id])
            ->call('prepareBulkAction', 'activate')->call('activateSelected')->assertForbidden();
        $this->assertSame(AgencyStatus::UnderReview, $review->fresh()->status);

        Livewire::actingAs($actor)->test(Index::class)->set('selectedAgencyIds', [$review->id])
            ->call('prepareBulkAction', 'delete')->call('deleteSelected')->assertForbidden();
        $this->assertNotSoftDeleted($review);
    }

    public function test_bulk_activation_transaction_rolls_back_all_changes_on_error(): void
    {
        $actor = $this->actor(['agencies.view', 'agencies.manage_status']);
        $first = Agency::factory()->create(['status' => AgencyStatus::UnderReview, 'code' => 'ROLLBACK-1']);
        $second = Agency::factory()->create(['status' => AgencyStatus::UnderReview, 'code' => 'ROLLBACK-2']);
        $this->actingAs($actor);
        Agency::updated(function (Agency $agency): void {
            if ($agency->code === 'ROLLBACK-2') {
                throw new \RuntimeException('Fallo controlado');
            }
        });

        try {
            app(BulkActivateAgenciesAction::class)->execute([$first->id, $second->id]);
            $this->fail('La acción debía revertirse.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fallo controlado', $exception->getMessage());
        }

        $this->assertSame(AgencyStatus::UnderReview, $first->fresh()->status);
        $this->assertSame(AgencyStatus::UnderReview, $second->fresh()->status);
        $this->assertDatabaseMissing('agency_change_logs', ['agency_id' => $first->id, 'action' => 'updated']);
    }

    public function test_bulk_selection_limit_is_enforced(): void
    {
        $ids = range(1, 101);
        Livewire::actingAs($this->actor(['agencies.view', 'agencies.manage_status']))->test(Index::class)
            ->set('selectedAgencyIds', $ids)->call('prepareBulkAction', 'deactivate')
            ->assertHasErrors(['selectedAgencyIds']);
    }

    public function test_trash_bulk_restore_restores_only_trashed_records_and_clears_selection(): void
    {
        $actor = $this->actor(['agencies.view', 'agencies.restore']);
        $first = Agency::factory()->create();
        $second = Agency::factory()->create();
        $active = Agency::factory()->create();
        $first->delete();
        $second->delete();

        Livewire::actingAs($actor)->test(Index::class)
            ->set('withTrashed', 'only')
            ->set('selectedAgencyIds', [$first->id, $second->id, $active->id, 999999, $first->id])
            ->assertSee('Restaurar seleccionadas')
            ->assertDontSee('Activar seleccionadas')
            ->call('prepareBulkAction', 'restore')
            ->call('restoreSelected')
            ->assertSet('selectedAgencyIds', [])
            ->assertDispatched('toast');

        $this->assertNotSoftDeleted($first);
        $this->assertNotSoftDeleted($second);
        $this->assertNotSoftDeleted($active);
        $this->assertDatabaseHas('agency_change_logs', ['agency_id' => $first->id, 'user_id' => $actor->id, 'action' => 'restored']);
    }

    public function test_bulk_force_delete_requires_exact_confirmation_and_only_deletes_trashed_records(): void
    {
        $actor = $this->actor(['agencies.view', 'agencies.delete', 'agencies.restore']);
        $trashed = Agency::factory()->create();
        $active = Agency::factory()->create();
        $trashed->delete();

        $component = Livewire::actingAs($actor)->test(Index::class)
            ->set('withTrashed', 'only')
            ->set('selectedAgencyIds', [$trashed->id, $active->id, 999999])
            ->assertSee('ELIMINAR')
            ->call('prepareBulkAction', 'force-delete')
            ->call('forceDeleteSelected', 'eliminar')
            ->assertHasErrors(['selectedAgencyIds']);

        $this->assertDatabaseHas('agencies', ['id' => $trashed->id]);

        $component->call('forceDeleteSelected', 'ELIMINAR')
            ->assertSet('selectedAgencyIds', [])
            ->assertDispatched('toast');

        $this->assertDatabaseMissing('agencies', ['id' => $trashed->id]);
        $this->assertDatabaseHas('agencies', ['id' => $active->id]);
        $this->assertTrue(ActivityLog::query()->where('action', 'force_deleted')->where('auditable_id', $trashed->id)->exists());
    }

    public function test_bulk_trash_actions_are_authorized_on_server(): void
    {
        $agency = Agency::factory()->create();
        $agency->delete();

        Livewire::actingAs($this->actor(['agencies.view']))->test(Index::class)
            ->set('withTrashed', 'only')
            ->set('selectedAgencyIds', [$agency->id])
            ->call('prepareBulkAction', 'restore')
            ->call('restoreSelected')
            ->assertForbidden();

        $this->assertSoftDeleted($agency);

        Livewire::actingAs($this->actor(['agencies.view', 'agencies.restore']))->test(Index::class)
            ->set('withTrashed', 'only')
            ->set('selectedAgencyIds', [$agency->id])
            ->call('prepareBulkAction', 'force-delete')
            ->call('forceDeleteSelected', 'ELIMINAR')
            ->assertForbidden();

        $this->assertDatabaseHas('agencies', ['id' => $agency->id]);
    }

    public function test_bulk_restore_transaction_rolls_back_on_error(): void
    {
        $actor = $this->actor(['agencies.view', 'agencies.restore']);
        $first = Agency::factory()->create(['code' => 'RESTORE-ROLLBACK-1']);
        $second = Agency::factory()->create(['code' => 'RESTORE-ROLLBACK-2']);
        $first->delete();
        $second->delete();
        $this->actingAs($actor);
        Agency::restored(function (Agency $agency): void {
            if ($agency->code === 'RESTORE-ROLLBACK-2') {
                throw new \RuntimeException('Fallo de restauración controlado');
            }
        });

        try {
            app(BulkRestoreAgenciesAction::class)->execute([$first->id, $second->id]);
            $this->fail('La restauración debía revertirse.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fallo de restauración controlado', $exception->getMessage());
        }

        $this->assertSoftDeleted($first);
        $this->assertSoftDeleted($second);
    }

    public function test_bulk_force_delete_transaction_rolls_back_records_and_global_audit_on_error(): void
    {
        $actor = $this->actor(['agencies.view', 'agencies.delete', 'agencies.restore']);
        $first = Agency::factory()->create(['code' => 'FORCE-ROLLBACK-1']);
        $second = Agency::factory()->create(['code' => 'FORCE-ROLLBACK-2']);
        $first->delete();
        $second->delete();
        $this->actingAs($actor);
        Agency::forceDeleted(function (Agency $agency): void {
            if ($agency->code === 'FORCE-ROLLBACK-2') {
                throw new \RuntimeException('Fallo de borrado controlado');
            }
        });

        try {
            app(BulkForceDeleteAgenciesAction::class)->execute([$first->id, $second->id]);
            $this->fail('La eliminación debía revertirse.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fallo de borrado controlado', $exception->getMessage());
        }

        $this->assertDatabaseHas('agencies', ['id' => $first->id]);
        $this->assertDatabaseHas('agencies', ['id' => $second->id]);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'force_deleted', 'auditable_id' => $first->id]);
    }

    public function test_changing_page_clears_bulk_selection(): void
    {
        Agency::factory()->count(18)->create();

        Livewire::actingAs($this->actor(['agencies.view']))->test(Index::class)
            ->set('selectedAgencyIds', [Agency::query()->value('id')])
            ->call('gotoPage', 2)
            ->assertSet('selectedAgencyIds', []);
    }

    private function actor(array $permissions): User
    {
        $role = Role::query()->create(['slug' => 'role-'.uniqid(), 'name' => 'Rol prueba']);
        $permissionIds = collect($permissions)->map(fn (string $slug): int => Permission::query()->firstOrCreate(['slug' => $slug], ['name' => $slug])->id)->all();
        $role->permissions()->sync($permissionIds);
        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }
}
