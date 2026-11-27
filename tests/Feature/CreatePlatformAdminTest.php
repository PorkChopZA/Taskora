<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CreatePlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-battery';

    public function test_creates_a_platform_administrator_with_a_uuid_v7_id(): void
    {
        $this->artisan('taskora:create-platform-admin', ['--name' => 'Nomvula Khumalo', '--email' => 'Nomvula@Example.com'])
            ->expectsQuestion('Password (at least 12 characters)', self::PASSWORD)
            ->expectsQuestion('Confirm the password', self::PASSWORD)
            ->expectsOutput('Created platform administrator nomvula@example.com.')
            ->assertSuccessful();

        $user = User::sole();
        $this->assertSame('Nomvula Khumalo', $user->name);
        $this->assertSame('nomvula@example.com', $user->email);
        $this->assertTrue($user->is_platform_admin);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertTrue(Str::isUuid($user->id, version: 7));
    }

    public function test_asks_for_the_name_and_email_when_they_are_not_given(): void
    {
        $this->artisan('taskora:create-platform-admin')
            ->expectsQuestion('Email address', 'admin@example.com')
            ->expectsQuestion('Full name', 'Platform Admin')
            ->expectsQuestion('Password (at least 12 characters)', self::PASSWORD)
            ->expectsQuestion('Confirm the password', self::PASSWORD)
            ->assertSuccessful();

        $this->assertTrue(User::where('email', 'admin@example.com')->sole()->is_platform_admin);
    }

    public function test_promotes_an_existing_user_without_changing_their_password(): void
    {
        $user = User::factory()->create(['email' => 'lerato@example.com']);
        $passwordHash = $user->password;

        $this->artisan('taskora:create-platform-admin', ['--email' => 'lerato@example.com'])
            ->expectsOutput('lerato@example.com already has an account. It is now a platform administrator, and its password is unchanged.')
            ->assertSuccessful();

        $user->refresh();
        $this->assertTrue($user->is_platform_admin);
        $this->assertSame($passwordHash, $user->password);
        $this->assertSame(1, User::count());
    }

    public function test_rejects_an_invalid_email_address(): void
    {
        $this->artisan('taskora:create-platform-admin', ['--name' => 'Nomvula Khumalo', '--email' => 'not-an-email'])
            ->expectsOutput('Enter a valid email address.')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_rejects_a_password_shorter_than_12_characters(): void
    {
        $this->artisan('taskora:create-platform-admin', ['--name' => 'Nomvula Khumalo', '--email' => 'nomvula@example.com'])
            ->expectsQuestion('Password (at least 12 characters)', 'short')
            ->expectsQuestion('Confirm the password', 'short')
            ->expectsOutput('The password field must be at least 12 characters.')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_rejects_a_password_that_does_not_match_its_confirmation(): void
    {
        $this->artisan('taskora:create-platform-admin', ['--name' => 'Nomvula Khumalo', '--email' => 'nomvula@example.com'])
            ->expectsQuestion('Password (at least 12 characters)', self::PASSWORD)
            ->expectsQuestion('Confirm the password', 'something-else-entirely')
            ->expectsOutput('The password field confirmation does not match.')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_platform_admin_flag_cannot_be_mass_assigned(): void
    {
        $user = User::create([
            'name' => 'Sipho Ndlovu',
            'email' => 'sipho@example.com',
            'password' => self::PASSWORD,
            'is_platform_admin' => true,
        ]);

        $this->assertFalse($user->fresh()->is_platform_admin);
    }
}
