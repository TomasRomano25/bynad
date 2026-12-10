<?php

namespace Tests\Feature;

use App\Mcp\Context;
use App\Mcp\ToolError;
use App\Mcp\ToolRegistry;
use App\Models\Account;
use App\Models\Family;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un limite de plan puede frenar cosas nuevas, pero nunca puede esconder la
 * plata que alguien ya cargo.
 */
class PlanLimitsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::create(['name' => 'Test', 'plan' => 'free', 'usd_rate' => 1000]);

        $this->user = User::create([
            'name' => 'Tomas', 'email' => 'free@test.test',
            'password' => 'secret', 'email_verified_at' => now(),
        ]);

        $this->family->users()->attach($this->user->id, ['role' => 'admin']);
        $this->actingAs($this->user);
    }

    private function makeAccounts(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            Account::create([
                'user_id' => $this->user->id, 'name' => 'Cuenta '.$i, 'type' => 'banco',
                'currency' => 'ARS', 'balance' => 0, 'balance_usd' => 0, 'opening_balance' => 0,
            ]);
        }
    }

    private function postAccount(string $name = 'Nueva')
    {
        return $this->post(route('accounts.store'), [
            'user_id' => $this->user->id, 'name' => $name,
            'type' => 'banco', 'currency' => 'ARS', 'balance' => 0,
        ]);
    }

    public function test_the_free_plan_stops_at_its_account_limit(): void
    {
        $this->makeAccounts(3);

        $this->postAccount()->assertRedirect();

        $this->assertSame(3, Account::count(), 'Dejo crear una cuenta de mas');
        $this->assertStringContainsString('plan gratis', session('error'));
    }

    public function test_premium_has_no_account_limit(): void
    {
        $this->family->update(['plan' => 'premium']);
        $this->makeAccounts(3);

        $this->postAccount('La cuarta')->assertRedirect();

        $this->assertSame(4, Account::count());
        $this->assertNull(session('error'));
    }

    public function test_an_expired_premium_behaves_as_free(): void
    {
        $this->family->update(['plan' => 'premium', 'plan_expires_at' => now()->subDay()]);

        $plans = app(PlanService::class);

        $this->assertFalse($plans->isPremium($this->family->fresh()));
        $this->assertSame('free', $plans->planOf($this->family->fresh()));
    }

    public function test_hitting_a_limit_never_hides_what_is_already_loaded(): void
    {
        // Cargadas con premium, el plan baja a gratis: tienen que seguir ahi.
        $this->family->update(['plan' => 'premium']);
        $this->makeAccounts(6);
        $this->family->update(['plan' => 'free']);

        $props = $this->get(route('accounts.index'))->assertOk()->viewData('page')['props'];

        $this->assertCount(6, $props['accounts'], 'Bajar de plan escondio cuentas');

        // Y se pueden seguir editando.
        $account = Account::first();
        $this->put(route('accounts.update', $account), [
            'user_id' => $this->user->id, 'name' => 'Renombrada',
            'type' => 'banco', 'currency' => 'ARS',
        ])->assertRedirect();

        $this->assertSame('Renombrada', $account->fresh()->name);
    }

    public function test_the_free_plan_is_for_one_person(): void
    {
        $other = Family::create(['name' => 'Otra', 'plan' => 'free', 'usd_rate' => 1000]);

        $partner = User::create([
            'name' => 'Karen', 'email' => 'karen@test.test',
            'password' => 'secret', 'email_verified_at' => now(),
        ]);
        $other->users()->attach($partner->id, ['role' => 'admin']);

        $this->actingAs($partner)
            ->post(route('family.join'), ['invite_code' => $this->family->invite_code])
            ->assertSessionHasErrors('invite_code');

        $this->assertSame(1, $this->family->users()->count());
    }

    public function test_premium_lets_the_partner_in(): void
    {
        $this->family->update(['plan' => 'premium']);

        $other = Family::create(['name' => 'Otra', 'plan' => 'free', 'usd_rate' => 1000]);
        $partner = User::create([
            'name' => 'Karen', 'email' => 'karen2@test.test',
            'password' => 'secret', 'email_verified_at' => now(),
        ]);
        $other->users()->attach($partner->id, ['role' => 'admin']);

        $this->actingAs($partner)
            ->post(route('family.join'), ['invite_code' => $this->family->invite_code])
            ->assertRedirect();

        $this->assertSame(2, $this->family->users()->count());
    }

    public function test_registering_into_a_full_free_family_is_refused(): void
    {
        // El registro es para visitantes: hay que salir de la sesion primero.
        auth()->logout();

        $this->post('/register', [
            'name' => 'Tercero', 'email' => 'tercero@test.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'family_code' => $this->family->invite_code,
        ])->assertSessionHasErrors('family_code');

        $this->assertDatabaseMissing('users', ['email' => 'tercero@test.test']);
    }

    public function test_the_mcp_cannot_be_used_to_dodge_the_limit(): void
    {
        $this->makeAccounts(3);

        $registry = new ToolRegistry(Context::boot($this->user->email));

        $this->expectException(ToolError::class);
        $registry->call('account_create', ['name' => 'Por chat', 'type' => 'banco']);
    }

    public function test_the_mcp_respects_premium(): void
    {
        $this->family->update(['plan' => 'premium']);
        $this->makeAccounts(3);

        $registry = new ToolRegistry(Context::boot($this->user->email));
        $result = $registry->call('account_create', ['name' => 'Por chat', 'type' => 'banco']);

        $this->assertTrue($result['ok']);
        $this->assertSame(4, Account::count());
    }

    public function test_the_pricing_page_is_public(): void
    {
        auth()->logout();

        $props = $this->get(route('plans'))->assertOk()->viewData('page')['props'];

        $this->assertSame(1, $props['limits']['free']['members']);
        $this->assertNull($props['current']);
    }

    public function test_the_plan_travels_to_the_front(): void
    {
        $props = $this->get(route('dashboard'))->assertOk()->viewData('page')['props'];

        $this->assertSame('free', $props['plan']['plan']);
        $this->assertSame(3, $props['plan']['usage']['accounts']['limit']);
        $this->assertFalse($props['plan']['remote_mcp']);
    }
}
