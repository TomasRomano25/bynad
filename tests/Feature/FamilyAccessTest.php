<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Entrar a una familia da acceso a toda su plata, asi que el codigo para
 * unirse tiene que ser un secreto y no un numero que se pueda tantear.
 */
class FamilyAccessTest extends TestCase
{
    use RefreshDatabase;

    private function family(string $name = 'Los Romano'): Family
    {
        return Family::create([
            'name' => $name,
            'invite_code' => Family::generateInviteCode(),
            'usd_rate' => 1000,
        ]);
    }

    private function user(string $email, Family $family = null, string $role = 'admin'): User
    {
        $user = User::create([
            'name' => 'U'.substr(md5($email), 0, 4),
            'email' => $email,
            'password' => 'secret',
            'email_verified_at' => now(),
        ]);

        $family?->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_the_invite_code_is_not_the_family_id(): void
    {
        $family = $this->family();

        $this->assertNotSame((string) $family->id, $family->invite_code);
        $this->assertSame(10, strlen($family->invite_code));
    }

    public function test_registering_with_a_guessed_family_id_does_not_get_you_in(): void
    {
        $victim = $this->family('Familia ajena');

        $this->post('/register', [
            'name' => 'Intruso',
            'email' => 'intruso@test.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            // Antes alcanzaba con tantear el id.
            'family_code' => (string) $victim->id,
        ])->assertSessionHasErrors('family_code');

        $this->assertDatabaseMissing('family_user', ['family_id' => $victim->id]);
        $this->assertDatabaseMissing('users', ['email' => 'intruso@test.test']);
    }

    public function test_registering_with_the_real_invite_code_joins_the_family(): void
    {
        $family = $this->family();

        $this->post('/register', [
            'name' => 'Pareja',
            'email' => 'pareja@test.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'family_code' => $family->invite_code,
        ])->assertRedirect();

        $user = User::where('email', 'pareja@test.test')->firstOrFail();

        $this->assertDatabaseHas('family_user', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'role' => 'member',
        ]);
    }

    public function test_the_code_is_accepted_however_it_was_typed(): void
    {
        $family = $this->family();

        $this->post('/register', [
            'name' => 'Pareja',
            'email' => 'pareja2@test.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'family_code' => '  '.strtolower($family->invite_code).' ',
        ])->assertRedirect();

        $user = User::where('email', 'pareja2@test.test')->firstOrFail();
        $this->assertDatabaseHas('family_user', ['family_id' => $family->id, 'user_id' => $user->id]);
    }

    public function test_registering_without_a_code_creates_its_own_family(): void
    {
        $other = $this->family('Familia ajena');

        $this->post('/register', [
            'name' => 'Solo',
            'email' => 'solo@test.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect();

        $user = User::where('email', 'solo@test.test')->firstOrFail();

        $this->assertDatabaseMissing('family_user', ['family_id' => $other->id, 'user_id' => $user->id]);
        $this->assertNotNull($user->families()->first());
        $this->assertNotNull($user->families()->first()->invite_code);
    }

    public function test_a_logged_in_stranger_cannot_join_by_id(): void
    {
        $victim = $this->family('Familia ajena');
        $stranger = $this->user('curioso@test.test', $this->family('La suya'));

        $this->actingAs($stranger)
            ->post(route('family.join'), ['invite_code' => (string) $victim->id])
            ->assertSessionHasErrors('invite_code');

        $this->assertDatabaseMissing('family_user', [
            'family_id' => $victim->id,
            'user_id' => $stranger->id,
        ]);
    }

    public function test_a_logged_in_user_joins_with_the_code(): void
    {
        $family = $this->family();
        $user = $this->user('nuevo@test.test', $this->family('La suya'));

        $this->actingAs($user)
            ->post(route('family.join'), ['invite_code' => $family->invite_code])
            ->assertRedirect();

        $this->assertDatabaseHas('family_user', ['family_id' => $family->id, 'user_id' => $user->id]);
    }

    public function test_rotating_the_code_locks_out_whoever_had_the_old_one(): void
    {
        $family = $this->family();
        $admin = $this->user('dueno@test.test', $family, 'admin');
        $old = $family->invite_code;

        $this->actingAs($admin)->post(route('family.rotate-code'))->assertRedirect();

        $new = $family->fresh()->invite_code;
        $this->assertNotSame($old, $new);

        // El codigo viejo ya no entra.
        $stranger = $this->user('tarde@test.test', $this->family('La suya'));

        $this->actingAs($stranger)
            ->post(route('family.join'), ['invite_code' => $old])
            ->assertSessionHasErrors('invite_code');

        $this->assertDatabaseMissing('family_user', [
            'family_id' => $family->id,
            'user_id' => $stranger->id,
        ]);
    }

    public function test_only_an_admin_of_the_family_can_rotate_the_code(): void
    {
        $family = $this->family();
        $this->user('dueno2@test.test', $family, 'admin');
        $member = $this->user('miembro@test.test', $family, 'member');
        $old = $family->invite_code;

        $this->actingAs($member)->post(route('family.rotate-code'))->assertRedirect();

        $this->assertSame($old, $family->fresh()->invite_code);
    }

    public function test_the_dashboard_shows_the_secret_code_and_not_the_id(): void
    {
        $family = $this->family();
        $user = $this->user('dash@test.test', $family);

        $props = $this->actingAs($user)->get(route('dashboard'))->assertOk()->viewData('page')['props'];

        $this->assertSame($family->invite_code, $props['familyCode']);
        $this->assertNotSame((string) $family->id, (string) $props['familyCode']);
    }
}
