<?php

namespace Tests\Feature;

use App\Models\BorrowRequest;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_browse_equipment_and_create_a_borrow_request(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment();

        $this->actingAs($user)
            ->getJson('/api/equipment')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Laptop')
            ->assertJsonPath('data.0.available', true)
            ->assertJsonPath('data.0.quantity', 5)
            ->assertJsonPath('data.0.available_quantity', 5);

        $this->postJson('/api/requests', [
            'equipment_id' => $equipment->id,
            'quantity' => 6,
            'borrow_date' => today()->toDateString(),
            'return_date' => today()->addDays(3)->toDateString(),
            'purpose' => 'Course project',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $response = $this->postJson('/api/requests', [
            'equipment_id' => $equipment->id,
            'quantity' => 3,
            'borrow_date' => today()->toDateString(),
            'return_date' => today()->addDays(3)->toDateString(),
            'purpose' => 'Course project',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.equipment.id', $equipment->id)
            ->assertJsonPath('data.quantity', 3)
            ->assertJsonPath('data.purpose', 'Course project');

        $this->assertDatabaseHas('borrow_requests', [
            'user_id' => $user->id,
            'equipment_id' => $equipment->id,
            'quantity' => 3,
            'status' => 'pending',
        ]);
    }

    public function test_users_only_see_and_manage_their_own_requests(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $record = $this->borrowRequest($otherUser, $this->equipment());

        $this->actingAs($user)
            ->getJson('/api/requests')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/requests/{$record->id}")->assertNotFound();
        $this->deleteJson("/api/requests/{$record->id}")->assertNotFound();
    }

    public function test_a_user_can_cancel_only_a_pending_request(): void
    {
        $user = User::factory()->create();
        $record = $this->borrowRequest($user, $this->equipment());

        $this->actingAs($user)
            ->deleteJson("/api/requests/{$record->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('borrow_requests', ['id' => $record->id]);
    }

    public function test_admin_approval_respects_stock_and_returned_items_restore_availability(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment();
        $record = $this->borrowRequest($user, $equipment);
        $record->update(['quantity' => 3]);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->patchJson("/api/admin/requests/{$record->id}/status", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.quantity', 3)
            ->assertJsonPath('data.approved_by', $admin->id);

        $this->getJson("/api/equipment/{$equipment->id}")
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.borrowed_quantity', 3)
            ->assertJsonPath('data.available_quantity', 2);

        $secondUser = User::factory()->create();
        $this->actingAs($secondUser)
            ->postJson('/api/requests', [
                'equipment_id' => $equipment->id,
                'quantity' => 3,
                'borrow_date' => today()->toDateString(),
                'return_date' => today()->addDays(1)->toDateString(),
                'purpose' => 'Another project',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $secondRequest = $this->postJson('/api/requests', [
            'equipment_id' => $equipment->id,
            'quantity' => 2,
            'borrow_date' => today()->toDateString(),
            'return_date' => today()->addDays(1)->toDateString(),
            'purpose' => 'Another project',
        ])
            ->assertCreated()
            ->assertJsonPath('data.quantity', 2);

        $secondRequestId = $secondRequest->json('data.id');
        $this->actingAs($admin)
            ->patchJson("/api/admin/requests/{$secondRequestId}/status", ['status' => 'approved'])
            ->assertOk();

        $this->getJson("/api/equipment/{$equipment->id}")
            ->assertOk()
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.borrowed_quantity', 5)
            ->assertJsonPath('data.available_quantity', 0);

        $this->actingAs($user)
            ->postJson("/api/requests/{$record->id}/return")
            ->assertOk()
            ->assertJsonPath('data.status', 'returned');

        $this->getJson("/api/equipment/{$equipment->id}")
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.borrowed_quantity', 2)
            ->assertJsonPath('data.available_quantity', 3);
    }

    public function test_users_cannot_access_admin_endpoints_and_admins_can_manage_equipment(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)
            ->postJson('/api/admin/equipment', [
                'name' => 'Camera',
                'category' => 'Photography',
            ])
            ->assertForbidden();

        $this->getJson('/api/admin/requests')->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)
            ->postJson('/api/admin/equipment', [
                'name' => 'Camera',
                'category' => 'Photography',
                'icon' => '📷',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Camera')
            ->assertJsonPath('data.quantity', 5)
            ->assertJsonPath('data.available', true);
    }

    public function test_admins_cannot_access_user_borrowing_endpoints(): void
    {
        $admin = $this->admin();
        $borrower = User::factory()->create();
        $record = $this->borrowRequest($borrower, $this->equipment());

        $this->actingAs($admin)
            ->getJson('/api/requests')
            ->assertForbidden();

        $this->postJson('/api/requests', [
            'equipment_id' => $record->equipment_id,
            'borrow_date' => today()->toDateString(),
            'return_date' => today()->addDays(1)->toDateString(),
            'purpose' => 'Admin borrowing test',
        ])->assertForbidden();

        $this->deleteJson("/api/requests/{$record->id}")->assertForbidden();
        $this->postJson("/api/requests/{$record->id}/return")->assertForbidden();
    }

    public function test_admins_can_review_and_reject_a_pending_request(): void
    {
        $borrower = User::factory()->create();
        $equipment = $this->equipment();
        $pendingRequest = $this->borrowRequest($borrower, $equipment);
        $this->borrowRequest(User::factory()->create(), $this->equipment())
            ->update(['status' => 'approved']);

        $this->actingAs($this->admin())
            ->getJson('/api/admin/requests?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pendingRequest->id)
            ->assertJsonPath('data.0.equipment.name', 'Laptop')
            ->assertJsonPath('data.0.borrower.name', $borrower->name)
            ->assertJsonPath('data.0.borrower.email', $borrower->email);

        $this->patchJson("/api/admin/requests/{$pendingRequest->id}/status", [
            'status' => 'rejected',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('borrow_requests', [
            'id' => $pendingRequest->id,
            'status' => 'rejected',
        ]);
    }

    public function test_unauthenticated_clients_cannot_use_protected_endpoints(): void
    {
        $this->getJson('/api/equipment')->assertUnauthorized();
        $this->getJson('/api/admin/requests')->assertUnauthorized();
    }

    private function equipment(): Equipment
    {
        return Equipment::create([
            'name' => 'Laptop',
            'category' => 'Computer',
            'icon' => '💻',
        ]);
    }

    private function borrowRequest(User $user, Equipment $equipment): BorrowRequest
    {
        return BorrowRequest::create([
            'user_id' => $user->id,
            'equipment_id' => $equipment->id,
            'borrow_date' => today()->toDateString(),
            'return_date' => today()->addDays(3)->toDateString(),
            'purpose' => 'Course project',
            'status' => 'pending',
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }
}
