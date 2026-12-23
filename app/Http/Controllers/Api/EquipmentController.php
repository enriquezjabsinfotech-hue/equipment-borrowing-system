<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EquipmentResource;
use App\Models\Equipment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EquipmentController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return EquipmentResource::collection(
            $this->withAvailability(Equipment::query())
                ->where('is_active', true)
                ->orderBy('name')
                ->paginate(15)
        );
    }

    public function adminIndex(): AnonymousResourceCollection
    {
        return EquipmentResource::collection(
            $this->withAvailability(Equipment::query())
                ->orderBy('name')
                ->paginate(15)
        );
    }

    public function show(Equipment $equipment): EquipmentResource
    {
        abort_unless($equipment->is_active, 404);

        return new EquipmentResource($this->withAvailability(Equipment::query())->findOrFail($equipment->id));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
            'quantity' => ['sometimes', 'integer', 'min:0'],
        ]);

        $equipment = Equipment::create($validated);

        return (new EquipmentResource($this->withAvailability(Equipment::query())->findOrFail($equipment->id)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, Equipment $equipment): EquipmentResource
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'category' => ['sometimes', 'required', 'string', 'max:255'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
            'quantity' => ['sometimes', 'integer', 'min:0'],
        ]);

        if (array_key_exists('quantity', $validated)) {
            DB::transaction(function () use ($equipment, $validated): void {
                $record = Equipment::query()->lockForUpdate()->findOrFail($equipment->id);
                $borrowedQuantity = $record->borrowRequests()
                    ->where('status', 'approved')
                    ->sum('quantity');

                if ($validated['quantity'] < $borrowedQuantity) {
                    throw ValidationException::withMessages([
                        'quantity' => ['Total quantity cannot be lower than the amount currently borrowed.'],
                    ]);
                }

                $record->update($validated);
            });
        } else {
            $equipment->update($validated);
        }

        return new EquipmentResource($this->withAvailability(Equipment::query())->findOrFail($equipment->id));
    }

    public function destroy(Equipment $equipment): JsonResponse
    {
        $equipment->update(['is_active' => false]);

        return response()->json(null, 204);
    }

    /**
     * @param  Builder<Equipment>  $query
     * @return Builder<Equipment>
     */
    private function withAvailability(Builder $query): Builder
    {
        return $query->withSum([
            'borrowRequests as borrowed_quantity' => fn (Builder $requests) => $requests
                ->where('status', 'approved'),
        ], 'quantity');
    }
}
