<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(
            User::query()->orderBy('name')->paginate(15)
        );
    }

    public function update(Request $request, User $user): UserResource
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => strtolower(trim($email))]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(['admin', 'user'])],
        ]);

        if ($request->user()->is($user) && $validated['role'] !== 'admin') {
            throw ValidationException::withMessages([
                'role' => ['You cannot remove your own administrator access.'],
            ]);
        }

        if ($user->role === 'admin' && $validated['role'] !== 'admin') {
            DB::transaction(function () use ($user, $validated): void {
                $this->ensureAnotherAdministratorExists($user);
                $user->update($validated);
            });
        } else {
            $user->update($validated);
        }

        return new UserResource($user);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'user' => ['You cannot delete your own account.'],
            ]);
        }

        if ($user->role === 'admin') {
            DB::transaction(function () use ($user): void {
                $this->ensureAnotherAdministratorExists($user);
                $user->delete();
            });
        } else {
            $user->delete();
        }

        return response()->json(null, 204);
    }

    private function ensureAnotherAdministratorExists(User $user): void
    {
        $administrators = User::query()
            ->where('role', 'admin')
            ->lockForUpdate()
            ->pluck('id');

        if ($administrators->count() <= 1 || ! $administrators->contains($user->id)) {
            throw ValidationException::withMessages([
                'role' => ['At least one administrator account must remain active.'],
            ]);
        }
    }
}
