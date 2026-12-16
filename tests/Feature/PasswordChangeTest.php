<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private const string NEW_PASSWORD = 'a-brand-new-passphrase-2026';

    private string $pwnedResponseBody = '';

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(fn () => Http::response($this->pwnedResponseBody, 200));
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('password.edit'))->assertRedirect(route('login'));
        $this->put(route('password.update'), [])->assertRedirect(route('login'));
    }

    public function test_the_password_page_renders_for_signed_in_users(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('password.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Account/Password'));
    }

    public function test_password_is_changed_with_the_correct_current_password(): void
    {
        $user = User::factory()->create();
        $oldRememberToken = $user->remember_token;

        $this->actingAs($user)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertNotSame($oldRememberToken, $user->remember_token);
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('password.update'), [
                'current_password' => 'not-the-password',
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidNewPasswords(): array
    {
        return [
            'too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
            'confirmation mismatch' => [['password' => self::NEW_PASSWORD, 'password_confirmation' => 'something-else-entirely'], 'password'],
            'same as current' => [['password' => 'password', 'password_confirmation' => 'password'], 'password'],
        ];
    }

    /**
     * @param  array<string, string>  $new
     */
    #[DataProvider('invalidNewPasswords')]
    public function test_invalid_new_passwords_are_rejected(array $new, string $errorKey): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('password.update'), ['current_password' => 'password', ...$new])
            ->assertSessionHasErrors($errorKey);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_known_breached_passwords_are_rejected(): void
    {
        $sha1 = strtoupper(sha1(self::NEW_PASSWORD));
        $this->pwnedResponseBody = substr($sha1, 5).':12345';

        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_password_change_attempts_are_throttled(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->actingAs($user)->put(route('password.update'), ['current_password' => 'wrong']);
        }

        $this->actingAs($user)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertStatus(429);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
