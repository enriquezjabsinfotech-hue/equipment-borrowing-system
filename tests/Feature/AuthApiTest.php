<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_register_without_being_signed_in(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'SecurePass1',
            'password_confirmation' => 'SecurePass1',
            'role' => 'admin',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('user.name', 'Ada Lovelace')
            ->assertJsonPath('user.email', 'ada@example.com')
            ->assertJsonPath('user.role', 'user')
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('users', ['email' => 'ada@example.com', 'role' => 'user']);
        $this->assertGuest();
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_registration_normalizes_email_before_checking_uniqueness(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $this->postJson('/api/auth/register', [
            'name' => 'Another Ada',
            'email' => 'ADA@EXAMPLE.COM',
            'password' => 'SecurePass1',
            'password_confirmation' => 'SecurePass1',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_registration_rejects_passwords_without_mixed_case(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'weakpass1',
            'password_confirmation' => 'weakpass1',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'ada@example.com']);
    }

    public function test_a_user_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'ada@example.com',
            'password' => 'secret-password',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'ADA@EXAMPLE.COM',
            'password' => 'secret-password',
        ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->assertAuthenticatedAs($user);
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_an_authenticated_user_can_save_profile_details(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/auth/profile', [
                'name' => 'Updated Ada',
                'email' => 'UPDATED@EXAMPLE.COM',
                'student_number' => '2026-001',
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Updated Ada')
            ->assertJsonPath('user.email', 'updated@example.com')
            ->assertJsonPath('user.student_number', '2026-001');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Ada',
            'email' => 'updated@example.com',
            'student_number' => '2026-001',
        ]);
    }

    public function test_profile_updates_require_authentication_and_unique_student_numbers(): void
    {
        $this->patchJson('/api/auth/profile', [
            'name' => 'Ada',
            'email' => 'ada@example.com',
        ])->assertUnauthorized();

        User::factory()->create(['student_number' => '2026-001']);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/auth/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'student_number' => '2026-001',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('student_number');
    }

    public function test_invalid_login_credentials_are_rejected(): void
    {
        User::factory()->create([
            'email' => 'ada@example.com',
            'password' => 'secret-password',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'ada@example.com',
            'password' => 'wrong-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_the_current_user_endpoint_requires_a_session(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_a_user_can_log_out(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/auth/logout')->assertNoContent();

        $this->assertGuest();
    }
}
