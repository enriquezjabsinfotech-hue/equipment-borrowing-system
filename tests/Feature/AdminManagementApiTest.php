<?php

namespace Tests\Feature;

use App\Models\BorrowRequest;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminManagementApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_access_user_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/admin/users')
            ->assertForbidden();
    }

    public function test_admin_can_update_and_soft_delete_users_without_removing_borrow_history(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $equipment = Equipment::create([
            'name' => 'Laptop',
            'category' => 'Computer',
        ]);
        $borrowRequest = BorrowRequest::create([
            'user_id' => $user->id,
            'equipment_id' => $equipment->id,
            'borrow_date' => today()->toDateString(),
            'return_date' => today()->addDays(2)->toDateString(),
            'purpose' => 'Class project',
        ]);

        $this->actingAs($admin)
            ->patchJson("/api/admin/users/{$user->id}", [
                'name' => 'Updated Student',
                'email' => 'updated@example.com',
                'role' => 'admin',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Student')
            ->assertJsonPath('data.email', 'updated@example.com')
            ->assertJsonPath('data.role', 'admin');

        $this->deleteJson("/api/admin/users/{$user->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertDatabaseHas('borrow_requests', ['id' => $borrowRequest->id]);
        $this->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonMissing(['email' => 'updated@example.com']);
    }

    public function test_admins_cannot_delete_or_demote_themselves(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$admin->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user');

        $this->patchJson("/api/admin/users/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'user',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
    }

    public function test_admins_can_manage_equipment_and_view_inactive_items(): void
    {
        $admin = $this->admin();
        $equipment = Equipment::create([
            'name' => 'Laptop',
            'category' => 'Computer',
        ]);

        $this->actingAs($admin)
            ->patchJson("/api/admin/equipment/{$equipment->id}", [
                'name' => 'Updated Laptop',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Laptop');

        $this->deleteJson("/api/admin/equipment/{$equipment->id}")
            ->assertNoContent();

        $this->getJson('/api/admin/equipment')
            ->assertOk()
            ->assertJsonPath('data.0.is_active', false);

        $this->getJson('/api/equipment')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_admin_cannot_reduce_equipment_stock_below_the_quantity_borrowed(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $equipment = Equipment::create([
            'name' => 'Laptop',
            'category' => 'Computer',
        ]);
        BorrowRequest::create([
            'user_id' => $user->id,
            'equipment_id' => $equipment->id,
            'borrow_date' => today()->toDateString(),
            'return_date' => today()->addDays(2)->toDateString(),
            'purpose' => 'Class project',
            'quantity' => 3,
            'status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->patchJson("/api/admin/equipment/{$equipment->id}", ['quantity' => 2])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $this->patchJson("/api/admin/equipment/{$equipment->id}", ['quantity' => 3])
            ->assertOk()
            ->assertJsonPath('data.quantity', 3)
            ->assertJsonPath('data.available_quantity', 0);
    }

    public function test_borrowing_history_keeps_a_label_for_deleted_borrowers(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $equipment = Equipment::create([
            'name' => 'Laptop',
            'category' => 'Computer',
        ]);
        $borrowRequest = BorrowRequest::create([
            'user_id' => $user->id,
            'equipment_id' => $equipment->id,
            'borrow_date' => today()->toDateString(),
            'return_date' => today()->addDays(2)->toDateString(),
            'purpose' => 'Class project',
            'status' => 'returned',
            'returned_at' => now(),
        ]);
        $user->delete();

        $this->actingAs($admin)
            ->getJson('/api/admin/requests?status=returned')
            ->assertOk()
            ->assertJsonPath('data.0.id', $borrowRequest->id)
            ->assertJsonPath('data.0.borrower.id', $user->id)
            ->assertJsonPath('data.0.borrower.name', 'Deleted account');
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }
}
