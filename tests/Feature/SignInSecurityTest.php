<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\User;
use App\Notifications\StaffAccountCreated;
use App\Notifications\SystemAdministratorCreated;
use App\Support\Roles;
use App\Support\Totp;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Two-step sign-in, idle sign-out, and who may create a super administrator. */
class SignInSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['security.staff_two_factor' => true]);
        $this->seed(RolePermissionSeeder::class);
        Notification::fake();
    }

    private function staff(string $role = Roles::CEO, ?Division $division = null): User
    {
        $user = User::factory()->create(['password' => 'Secret123', 'is_active' => true, 'division_id' => $division?->id]);
        $user->assignRole($role);

        return $user;
    }

    /** @return array{0: User, 1: array<int, string>} */
    private function enrolled(): array
    {
        $user = $this->staff();
        $secret = $user->beginTwoFactor();
        $this->travel(-2)->minutes();
        $codes = $user->confirmTwoFactor(Totp::code($secret, Totp::currentStep()));
        $this->travelBack();

        return [$user->fresh(), $codes];
    }

    private function now(User $user): string
    {
        return Totp::code($user->two_factor_secret, Totp::currentStep());
    }

    public function test_totp_matches_the_published_test_vectors(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame('081804', Totp::code($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', Totp::code($secret, intdiv(1234567890, 30)));
        $this->assertSame('279037', Totp::code($secret, intdiv(2000000000, 30)));
    }

    public function test_staff_are_sent_to_set_it_up_and_clients_are_not(): void
    {
        $this->actingAs($this->staff())->get(route('admin.dashboard'))->assertRedirect(route('two-factor.settings'));

        $client = User::factory()->create(['is_active' => true]);
        $client->assignRole(Roles::CLIENT);
        $this->actingAs($client)->get(route('account.dashboard'))->assertOk();
    }

    public function test_setting_it_up_shows_recovery_codes_once(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->post(route('two-factor.enable'), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->actingAs($user)->post(route('two-factor.enable'), ['current_password' => 'Secret123'])->assertRedirect();
        $this->get(route('two-factor.settings'))->assertOk()->assertSee('data:image/svg+xml', false);

        $response = $this->post(route('two-factor.confirm'), ['code' => $this->now($user->fresh())]);
        $response->assertSessionHas('recovery_codes');
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_the_secret_is_not_stored_in_the_clear(): void
    {
        [$user, $codes] = $this->enrolled();
        $row = \DB::table('users')->find($user->id);

        $this->assertStringNotContainsString($user->two_factor_secret, $row->two_factor_secret);
        $this->assertStringNotContainsString($codes[0], (string) $row->two_factor_recovery_codes);
    }

    public function test_a_password_alone_opens_nothing(): void
    {
        [$user] = $this->enrolled();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'Secret123']);
        $this->get(route('admin.dashboard'))->assertRedirect(route('two-factor.challenge'));
        $this->get(route('site.home'))->assertRedirect(route('two-factor.challenge'));
        $this->get(route('two-factor.settings'))->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.recovery'), ['current_password' => 'Secret123'])->assertRedirect(route('two-factor.challenge'));
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Verify and sign in');

        $this->post(route('two-factor.verify'), ['code' => $this->now($user)])->assertRedirect();
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        [$user] = $this->enrolled();
        $code = $this->now($user);

        $this->assertTrue($user->passesTwoFactor($code));
        $this->assertFalse($user->fresh()->passesTwoFactor($code));
    }

    public function test_a_recovery_code_works_once(): void
    {
        [$user, $codes] = $this->enrolled();

        $this->assertTrue($user->passesTwoFactor($codes[0]));
        $this->assertFalse($user->fresh()->passesTwoFactor($codes[0]));
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_guessing_is_cut_off(): void
    {
        [$user] = $this->enrolled();
        $this->actingAs($user);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.verify'), ['code' => '000000']);
        }

        $this->assertGuest();
        $this->actingAs($user)->post(route('two-factor.verify'), ['code' => $this->now($user)]);
        $this->assertGuest();
    }

    public function test_another_sign_in_in_the_same_browser_needs_its_own_code(): void
    {
        [$user] = $this->enrolled();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'Secret123']);
        $this->post(route('two-factor.verify'), ['code' => $this->now($user)]);
        \Auth::login($user);

        $this->get(route('admin.dashboard'))->assertRedirect(route('two-factor.challenge'));
    }

    public function test_staff_cannot_turn_it_off_or_reset_their_own(): void
    {
        [$user] = $this->enrolled();
        $this->actingAs($user)->withSession([User::TWO_FACTOR_SESSION => $user->id]);

        $this->delete(route('two-factor.disable'), ['current_password' => 'Secret123'])->assertForbidden();
        $this->post(route('admin.users.reset-two-factor', $user))->assertForbidden();
    }

    public function test_an_administrator_resets_it_for_someone_else(): void
    {
        [$user] = $this->enrolled();
        config(['security.staff_two_factor' => false]);

        $this->actingAs($this->staff(Roles::DIVISION_OFFICER))->post(route('admin.users.reset-two-factor', $user))->assertForbidden();
        $this->actingAs($this->staff(Roles::ADMIN))->post(route('admin.users.reset-two-factor', $user))->assertRedirect();
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }

    public function test_thirty_idle_minutes_signs_out_and_activity_does_not(): void
    {
        config(['security.staff_two_factor' => false]);
        $this->actingAs($this->staff())->get(route('admin.dashboard'))->assertOk();

        $this->travel(29)->minutes();
        $this->post(route('session.ping'))->assertNoContent();
        $this->travel(29)->minutes();
        $this->get(route('admin.dashboard'))->assertOk();

        $this->travel(31)->minutes();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_ict_division_creates_a_super_administrator_and_the_executive_is_told(): void
    {
        config(['security.staff_two_factor' => false]);
        $ict = Division::factory()->create(['slug' => 'ict-services', 'is_active' => true]);
        $mining = Division::factory()->create(['slug' => 'mining-quarry', 'is_active' => true]);
        $ceo = $this->staff();
        $form = ['name' => 'New Admin', 'email' => 'newadmin@example.com', 'current_password' => 'Secret123'];
        $url = route('admin.system-administrators.store');

        foreach ([$this->staff(Roles::DIVISION_MANAGER, $mining), $this->staff(Roles::DIVISION_OFFICER, $ict), $this->staff(Roles::ADMIN)] as $other) {
            $this->actingAs($other)->post($url, $form)->assertForbidden();
        }

        $head = $this->staff(Roles::DIVISION_MANAGER, $ict);
        $this->actingAs($head)->get(route('admin.system-administrators.index'))->assertOk();
        $this->actingAs($head)->post($url, ['current_password' => 'nope'] + $form)->assertSessionHasErrors('current_password');
        $this->actingAs($head)->post($url, $form)->assertRedirect();

        $new = User::query()->where('email', 'newadmin@example.com')->sole();
        $this->assertTrue($new->isSuperAdmin());
        Notification::assertSentTo($new, StaffAccountCreated::class);
        Notification::assertSentTo($ceo, SystemAdministratorCreated::class);

        // Creating is not controlling: the new account is above them.
        $this->actingAs($head)->get(route('admin.users.edit', $new))->assertForbidden();
    }
}
