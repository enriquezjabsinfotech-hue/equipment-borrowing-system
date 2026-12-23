<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminCreateCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_admin_account_from_interactive_prompts(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Admin name', 'Library Admin')
            ->expectsQuestion('Admin email', 'admin@example.com')
            ->expectsQuestion('Admin password', 'secret-password')
            ->expectsQuestion('Confirm admin password', 'secret-password')
            ->expectsOutputToContain('Admin account created.')
            ->assertExitCode(0);

        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertSame('admin', $admin->role);
        $this->assertTrue(Hash::check('secret-password', $admin->password));
    }

    public function test_it_does_not_promote_an_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'existing@example.com']);

        $this->artisan('admin:create')
            ->expectsQuestion('Admin name', 'Another Admin')
            ->expectsQuestion('Admin email', 'existing@example.com')
            ->expectsOutputToContain('has already been taken')
            ->assertExitCode(1);

        $this->assertSame('user', $user->fresh()->role);
    }
}
