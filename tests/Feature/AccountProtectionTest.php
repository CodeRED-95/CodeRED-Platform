<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClientApplication;
use App\Jobs\SendTransactionalEmail;
use App\Livewire\Account\ChangePassword;
use App\Livewire\Account\Profile;
use App\Livewire\Admin\ApiTokenRequests\Index;
use App\Livewire\Admin\Users\Form;
use App\Livewire\Public\TokenRequestManager;
use App\Mail\OtpCodeMail;
use App\Models\ApiToken;
use App\Models\ApiTokenRequest;
use App\Models\ClientSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ApiTokens\TokenVaultService;
use App\Services\Auth\ClientSessionManager;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Secret12345!';

    private const NEW_PASSWORD = 'NuevaClave98765';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(array $attributes = [], string $role = 'viewer'): User
    {
        $user = User::factory()->create(['password' => Hash::make(self::PASSWORD), 'status' => 'active', 'is_active' => true, ...$attributes]);
        $user->roles()->attach(Role::query()->where('slug', $role)->value('id'));

        return $user;
    }

    #[DataProvider('forgedHeaders')]
    public function test_password_reset_link_always_uses_the_configured_address(string $header, string $value): void
    {
        Queue::fake();
        config(['app.url' => 'https://platform.example.test']);
        $user = $this->user();

        $this->post('/forgot-password', ['email' => $user->email], [$header => $value]);

        Queue::assertPushed(SendTransactionalEmail::class, fn (SendTransactionalEmail $job): bool => str_starts_with($job->data['url'], 'https://platform.example.test/reset-password/'));
    }

    /** @return array<string, array{string, string}> */
    public static function forgedHeaders(): array
    {
        return [
            'prefijo' => ['X-Forwarded-Prefix', '@evil.example'],
            'host' => ['X-Forwarded-Host', 'evil.example'],
        ];
    }

    public function test_forwarded_prefix_does_not_change_page_links(): void
    {
        $this->get('/login', ['X-Forwarded-Prefix' => '/ajeno'])->assertOk()->assertDontSee('/ajeno');
    }

    public function test_revoked_token_is_rejected_with_and_without_its_id(): void
    {
        $plain = $this->user()->createToken('codered-mobile', ['*'])->plainTextToken;
        $secret = explode('|', $plain, 2)[1];

        $this->withToken($secret)->getJson('/api/v1/mobile/me')->assertOk();
        ApiToken::query()->update(['revoked_at' => now()]);

        foreach ([$plain, $secret] as $token) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->getJson('/api/v1/mobile/me')->assertUnauthorized();
        }
    }

    #[DataProvider('passwordChanges')]
    public function test_changing_the_password_closes_mobile_sessions_but_keeps_api_tokens(string $way): void
    {
        $user = $this->user();
        $user->createToken('codered-mobile - Pixel', ['*']);
        app(ClientSessionManager::class)->start($user, ClientApplication::Mobile, ['device_name' => 'Pixel']);
        $integration = $user->createToken('Integración', ['agencias:leer'])->accessToken;
        $other = $this->user();
        $otherToken = $other->createToken('codered-mobile', ['*'])->accessToken;

        $this->changePassword($way, $user);

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertSame([$integration->getKey()], $user->tokens()->pluck('id')->all());
        $this->assertSame(0, ClientSession::query()->active()->where('user_id', $user->id)->count());
        $this->assertModelExists($otherToken);
    }

    /** @return array<string, array{string}> */
    public static function passwordChanges(): array
    {
        return ['enlace del correo' => ['reset'], 'cambio obligatorio' => ['change'], 'perfil' => ['profile'], 'administrador' => ['admin']];
    }

    private function changePassword(string $way, User $user): void
    {
        $fields = ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];

        if ($way === 'reset') {
            $this->post('/reset-password', [...$fields, 'email' => $user->email, 'token' => Password::createToken($user)])
                ->assertRedirect(route('login'));
        } elseif ($way === 'admin') {
            $this->actingAs($this->user([], 'super-admin'));
            Livewire::test(Form::class, ['user' => $user])->set($fields)->call('save')->assertHasNoErrors();
        } else {
            $this->actingAs($user);
            Livewire::test($way === 'change' ? ChangePassword::class : Profile::class)
                ->set([...$fields, 'current_password' => self::PASSWORD])
                ->call('updatePassword')
                ->assertHasNoErrors();
        }
    }

    public function test_shalom_recordar_login_limits_attempts_per_account(): void
    {
        $user = $this->user();

        foreach (range(1, 5) as $attempt) {
            $this->recordarLogin($user, 'incorrecta', $attempt)->assertUnprocessable();
        }

        $this->recordarLogin($user, self::PASSWORD, 6)->assertTooManyRequests();
    }

    public function test_shalom_recordar_login_requires_a_verified_email_when_mandatory(): void
    {
        $user = $this->user(['email_verification_required' => true, 'email_verified_at' => null]);

        $this->recordarLogin($user, self::PASSWORD)->assertConflict()->assertJsonPath('verification_required', true);
        $this->assertSame(0, $user->tokens()->count());

        $user->forceFill(['email_verified_at' => now()])->save();
        $this->recordarLogin($user, self::PASSWORD)->assertOk();
    }

    private function recordarLogin(User $user, string $password, int $ip = 1)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$ip])->postJson('/api/v1/shalom-recordar/auth/login', [
            'email' => $user->email,
            'password' => $password,
            'installation_uuid' => '550e8400-e29b-41d4-a716-446655440000',
            'extension_version' => '2.9.12',
        ]);
    }

    public function test_editing_a_user_keeps_the_access_roles_the_form_does_not_show(): void
    {
        $user = $this->user();
        foreach (['acceso-ruc', 'acceso-ruc-representantes'] as $slug) {
            $user->roles()->attach(Role::query()->firstOrCreate(['slug' => $slug], ['name' => $slug]));
        }
        $this->actingAs($this->user([], 'super-admin'));

        Livewire::test(Form::class, ['user' => $user])->set('name', 'Otro nombre')->set('roles', ['editor'])->call('save')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(['editor', 'acceso-ruc', 'acceso-ruc-representantes'], $user->roles()->pluck('slug')->all());
    }

    private function approvedRequest(): ApiTokenRequest
    {
        return ApiTokenRequest::factory()->create([
            'status' => 'approved',
            'tracking_code' => 'CR-ABCDEF1234',
            'requester_email' => 'ada@example.test',
            'token_ciphertext' => app(TokenVaultService::class)->encrypt('1|secreto-de-prueba'),
        ]);
    }

    public function test_public_token_is_only_revealed_after_the_email_code(): void
    {
        Mail::fake();
        $request = $this->approvedRequest();
        $page = Livewire::test(TokenRequestManager::class)->set('tracking_code_status', 'CR-ABCDEF1234')->call('checkStatus');

        $page->call('confirmRevealToken')->assertSet('revealedToken', null);
        $this->assertFalse($request->refresh()->hasTokenBeenRevealed());

        $page->call('revealToken')->assertSee('Código de verificación');
        $code = '';
        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail) use (&$code): bool {
            $code = (string) $mail->otp->plainCode();

            return true;
        });
        $page->set('otpCode', $code)->call('verifyOtp')->assertSet('confirmingReveal', true);

        // Otra persona con el código de seguimiento no aprovecha esa verificación.
        Livewire::test(TokenRequestManager::class)->set('tracking_code_status', 'CR-ABCDEF1234')->call('checkStatus')
            ->call('confirmRevealToken')->assertSet('revealedToken', null);

        $page->call('confirmRevealToken')->assertSet('revealedToken', '1|secreto-de-prueba');
        $this->assertDatabaseHas('api_token_requests', ['id' => $request->id, 'token_revealed_by_type' => 'public_requester']);
    }

    public function test_email_codes_are_limited_per_request(): void
    {
        Mail::fake();
        $this->approvedRequest();
        $page = Livewire::test(TokenRequestManager::class)->set('tracking_code_status', 'CR-ABCDEF1234')->call('checkStatus');

        foreach (range(1, 6) as $ignored) {
            $page->call('requestOtp');
        }

        Mail::assertSentCount(4);
        $page->assertSee('Ya se enviaron varios códigos');
    }

    public function test_admin_needs_the_reveal_permission_to_see_a_token(): void
    {
        $request = $this->approvedRequest();
        $user = $this->user();
        $user->roles()->first()->permissions()->syncWithoutDetaching(
            Permission::query()->where('slug', 'api-token-requests.view')->pluck('id'),
        );
        $this->actingAs($user);

        Livewire::test(Index::class)->set('selectedId', $request->id)->call('revealToken')->assertForbidden();
        $this->assertFalse($request->refresh()->hasTokenBeenRevealed());
    }
}
