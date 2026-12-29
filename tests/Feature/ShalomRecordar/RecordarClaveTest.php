<?php

declare(strict_types=1);

namespace Tests\Feature\ShalomRecordar;

use App\Livewire\Admin\ShalomRecordar\Index;
use App\Livewire\Admin\ShalomRecordar\InstallationShow;
use App\Livewire\Admin\ShalomRecordar\Records;
use App\Livewire\Admin\ShalomRecordar\UserShow;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\ShalomRecordar\Models\ShalomRecordarInstallation;
use App\Modules\ShalomRecordar\Models\ShalomRecordarRecord;
use App\Modules\ShalomRecordar\Services\ShalomRecordarSyncService;
use App\Modules\ShalomRecordar\Support\ClaveCipher;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/** Cifrado de claves y vista de registros. Todos los datos son inventados. */
class RecordarClaveTest extends TestCase
{
    use RefreshDatabase;

    private const FIELD = 'Clave OS 110000001 Dest. 00000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_synced_clave_is_encrypted_at_rest_and_other_fields_are_not(): void
    {
        $installation = $this->installation($this->user('viewer'));
        $this->sync($installation, [[self::FIELD, '2580'], ['DNI', '00000002']]);

        $row = DB::table('shalom_recordar_records')->where('field', self::FIELD)->first();
        $this->assertStringStartsWith(ClaveCipher::PREFIX, $row->value);
        $this->assertStringNotContainsString('2580', (string) $row->payload);
        $this->assertSame('2580', ShalomRecordarRecord::query()->where('field', 'like', 'Clave%')->firstOrFail()->value);
        $this->assertDatabaseHas('shalom_recordar_records', ['field' => 'DNI', 'value' => '00000002']);
    }

    public function test_resending_a_clave_does_not_duplicate_it(): void
    {
        $installation = $this->installation($this->user('viewer'));
        $this->sync($installation, [[self::FIELD, '2580']]);
        $result = $this->sync($installation, [[self::FIELD, '2580']]);

        $this->assertSame([0, 1], [$result['created'], $result['updated']]);
        $this->assertSame('2580', ShalomRecordarRecord::query()->firstOrFail()->value);
    }

    public function test_the_stored_hash_does_not_allow_guessing_the_clave(): void
    {
        $installation = $this->installation($this->user('viewer'));
        $this->sync($installation, [[self::FIELD, '2580']]);

        $this->assertNotSame($this->plainHash($installation, self::FIELD, '2580'), ShalomRecordarRecord::query()->firstOrFail()->record_hash);
    }

    public function test_migration_encrypts_existing_claves_once_and_can_be_reverted(): void
    {
        $installation = $this->installation($this->user('viewer'));
        $hash = $this->plainHash($installation, 'Clave', '0042');
        foreach ([['Clave', '0042', $hash], ['DNI', '00000002', str_repeat('a', 64)]] as [$field, $value, $recordHash]) {
            DB::table('shalom_recordar_records')->insert([
                'user_id' => $installation->user_id,
                'installation_id' => $installation->id,
                'installation_uuid' => $installation->installation_uuid,
                'record_hash' => $recordHash,
                'field' => $field,
                'value' => $value,
                'recorded_at' => '2026-12-28 20:00:00+00',
                'payload' => json_encode(['field' => $field, 'value' => $value]),
            ]);
        }
        $migration = require database_path('migrations/2026_12_28_000001_encrypt_claves_in_shalom_recordar_records.php');

        $migration->up();
        $first = DB::table('shalom_recordar_records')->where('field', 'Clave')->first();
        $migration->up();
        $this->assertEquals($first, DB::table('shalom_recordar_records')->where('field', 'Clave')->first());
        $this->assertStringStartsWith(ClaveCipher::PREFIX, $first->value);
        $this->assertSame(['field' => 'Clave'], json_decode($first->payload, true));
        $this->assertDatabaseHas('shalom_recordar_records', ['field' => 'DNI', 'value' => '00000002', 'record_hash' => str_repeat('a', 64)]);

        // Reenviar un registro anterior al cifrado sigue sin duplicarlo.
        $this->assertSame(1, $this->sync($installation, [['Clave', '0042']])['updated']);

        $migration->down();
        $this->assertDatabaseHas('shalom_recordar_records', ['field' => 'Clave', 'value' => '0042']);
    }

    public function test_view_hides_claves_until_an_audited_reveal(): void
    {
        $owner = $this->user('viewer');
        $this->sync($this->installation($owner), [[self::FIELD, '2580']]);
        $id = ShalomRecordarRecord::query()->firstOrFail()->id;

        $page = Livewire::actingAs($owner)->test(Records::class)
            ->assertSee('110000001')->assertSee('00000001')->assertDontSee('2580')
            ->call('revealClave', $id)->assertSee('2580');
        $this->assertDatabaseHas('activity_logs', ['action' => 'shalom_recordar_clave_revealed', 'auditable_id' => $id, 'user_id' => $owner->id]);
        $this->assertStringNotContainsString('2580', (string) DB::table('activity_logs')->where('action', 'shalom_recordar_clave_revealed')->get()->toJson());
        $page->call('hideClave')->assertDontSee('2580');
    }

    public function test_users_cannot_see_or_reveal_records_of_others(): void
    {
        $this->sync($this->installation($this->user('viewer')), [[self::FIELD, '2580']]);
        $id = ShalomRecordarRecord::query()->firstOrFail()->id;

        Livewire::actingAs($this->user('viewer'))->test(Records::class)
            ->assertDontSee('110000001')
            ->call('revealClave', $id)->assertForbidden();
        $this->actingAs($this->user('editor'))->get(route('admin.shalom-recordar.records.index'))->assertForbidden();
    }

    public function test_view_permission_alone_lists_but_does_not_reveal(): void
    {
        $this->sync($this->installation($this->user('viewer')), [[self::FIELD, '2580']]);
        $id = ShalomRecordarRecord::query()->firstOrFail()->id;
        $supervisor = $this->user('editor');
        $supervisor->roles()->first()->permissions()->attach(Permission::query()->where('slug', 'shalom-recordar.view')->value('id'));

        Livewire::actingAs($supervisor->fresh())->test(Records::class)
            ->assertSee('110000001')->assertDontSee('Mostrar</')
            ->call('revealClave', $id)->assertForbidden();
        Livewire::actingAs($this->user('super-admin'))->test(Records::class)->call('revealClave', $id)->assertSee('2580');
    }

    public function test_menu_has_its_own_entry_only_for_those_who_can_open_it(): void
    {
        $link = route('admin.shalom-recordar.records.index');

        foreach (['super-admin', 'viewer'] as $role) {
            $this->actingAs($this->user($role))->get(route('profile.show'))->assertOk()->assertSee($link)->assertSee('Claves de paquetes');
        }
        $this->actingAs($this->user('editor'))->get(route('profile.show'))->assertOk()->assertDontSee($link);
        Livewire::actingAs($this->user('super-admin'))->test(Index::class)->assertDontSee($link);
    }

    public function test_menu_takes_each_user_to_the_recordar_page_they_can_see(): void
    {
        // El enlace del menú de la cuenta se llama «Mis sincronizaciones»: aquí se cuentan los del menú lateral y el móvil.
        $links = fn (User $user, string $url): int => preg_match_all('/<a\s+href="'.preg_quote($url, '/').'"/', (string) $this->actingAs($user)->get(route('profile.show'))->assertOk()->getContent());
        $index = route('admin.shalom-recordar.index');

        $viewer = $this->user('viewer');
        $own = route('admin.shalom-recordar.users.show', $viewer);
        $this->assertSame(3, $links($viewer, $own));
        $this->assertSame(0, $links($viewer, $index));
        $this->get($own)->assertOk();

        $this->assertSame(2, $links($this->user('super-admin'), $index));

        $editor = $this->user('editor');
        $this->assertSame(0, $links($editor, $index) + $links($editor, route('admin.shalom-recordar.users.show', $editor)));
    }

    public function test_filters_by_order_document_type_and_lima_day(): void
    {
        $owner = $this->user('viewer');
        $this->sync($this->installation($owner), [
            [self::FIELD, '2580', '2026-12-29T04:30:00Z'], // 28/12 23:30 en Lima
            ['Clave OS 110000002 Dest. 20000000002', '9042', '2026-12-29T05:30:00Z'],
            ['DNI', '00000003', '2026-12-29T05:30:00Z'],
        ]);
        $fields = fn (array $filters): array => collect(Livewire::actingAs($owner)->test(Records::class, $filters)->viewData('records')->items())->pluck('field')->sort()->values()->all();
        $second = 'Clave OS 110000002 Dest. 20000000002';

        $this->assertSame([self::FIELD, $second], $fields([]));
        $this->assertSame([self::FIELD], $fields(['search' => '110000001']));
        $this->assertSame([$second], $fields(['search' => '20000000002']));
        $this->assertSame([self::FIELD], $fields(['date' => '2026-12-28']));
        $this->assertSame(['DNI'], $fields(['type' => 'DNI']));
        $this->assertCount(3, $fields(['type' => 'todos']));
        $this->assertSame([], $fields(['type' => 'todos', 'search' => 'enc:v1']));
        $this->assertCount(2, $fields(['date' => 'no-es-fecha']));
    }

    public function test_existing_screens_mask_claves_and_the_export_keeps_them(): void
    {
        $owner = $this->user('viewer');
        $installation = $this->installation($owner);
        $this->sync($installation, [['Clave', '2580'], ['OS', '110000009']]);
        $batch = (string) ShalomRecordarRecord::query()->where('field', 'like', 'Clave%')->firstOrFail()->sync_batch_id;

        Livewire::actingAs($owner)->test(UserShow::class, ['user' => $owner])->assertSee('110000009')->assertDontSee('2580');
        Livewire::actingAs($owner)->test(InstallationShow::class, ['installation' => $installation])
            ->call('viewBatch', base64_encode($batch))->assertSee('110000009')->assertDontSee('2580');

        $export = app(ShalomRecordarSyncService::class)->exportBatchToXlsx($installation, $batch);
        $zip = new ZipArchive;
        $zip->open($export['path']);
        $this->assertStringContainsString('2580', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        @unlink($export['path']);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['status' => 'active', 'is_active' => true]);
        $user->roles()->attach(Role::query()->where('slug', $role)->value('id'));

        return $user;
    }

    private function installation(User $user): ShalomRecordarInstallation
    {
        // UUID fijo por usuario, sin "2580" posible dentro del texto.
        return ShalomRecordarInstallation::query()->create([
            'user_id' => $user->id,
            'installation_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-'.str_pad((string) $user->id, 12, 'b', STR_PAD_LEFT),
            'extension_version' => '0.3.0',
        ]);
    }

    /** @param  array<int, array{0:string, 1:string, 2?:string}>  $rows */
    private function sync(ShalomRecordarInstallation $installation, array $rows): array
    {
        return app(ShalomRecordarSyncService::class)->syncRecords(User::query()->findOrFail($installation->user_id), $installation, array_map(fn (array $row): array => [
            'field' => $row[0],
            'value' => $row[1],
            'timestamp' => $row[2] ?? '2026-12-28T20:00:00Z',
            'record_id' => 'registro-'.Str::slug($row[0]),
            'cursor' => '2026-12-28T20:00:00Z',
        ], $rows));
    }

    private function plainHash(ShalomRecordarInstallation $installation, string $field, string $value): string
    {
        return hash('sha256', json_encode([
            'installation_uuid' => $installation->installation_uuid,
            'field' => $field,
            'value' => $value,
            'timestamp' => '2026-12-28T20:00:00Z',
            'record_id' => 'registro-'.Str::slug($field),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
