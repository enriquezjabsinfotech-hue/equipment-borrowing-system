<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BorrowRequestResource;
use App\Models\BorrowRequest;
use App\Models\Equipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BorrowRequestController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return BorrowRequestResource::collection(
            $request->user()->borrowRequests()
                ->with(['equipment', 'user'])
                ->latest()
                ->paginate(15)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'equipment_id' => ['required', 'integer', 'exists:equipment,id'],
            'quantity' => ['sometimes', 'required', 'integer', 'min:1'],
            'borrow_date' => ['required', 'date', 'after_or_equal:today'],
            'return_date' => ['required', 'date', 'after_or_equal:borrow_date'],
            'purpose' => ['required', 'string', 'max:2000'],
        ]);

        $borrowRequest = DB::transaction(function () use ($validated, $request): BorrowRequest {
            $equipment = Equipment::query()->lockForUpdate()->findOrFail($validated['equipment_id']);

            $quantity = (int) ($validated['quantity'] ?? 1);
            $borrowedQuantity = $equipment->borrowRequests()
                ->where('status', 'approved')
                ->sum('quantity');
            $availableQuantity = max(0, $equipment->quantity - $borrowedQuantity);

            if (! $equipment->is_active || $quantity > $availableQuantity) {
                throw ValidationException::withMessages([
                    'quantity' => ["Only {$availableQuantity} units are currently available."],
                ]);
            }

            return $equipment->borrowRequests()->create([
                'user_id' => $request->user()->id,
                'borrow_date' => $validated['borrow_date'],
                'return_date' => $validated['return_date'],
                'purpose' => trim($validated['purpose']),
                'quantity' => $quantity,
                'status' => 'pending',
            ]);
        });

        return (new BorrowRequestResource($borrowRequest->load(['equipment', 'user'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $borrowRequest): BorrowRequestResource
    {
        $record = $request->user()->borrowRequests()
            ->with(['equipment', 'user'])
            ->findOrFail($borrowRequest);

        return new BorrowRequestResource($record);
    }

    public function destroy(Request $request, int $borrowRequest): JsonResponse
    {
        $record = $request->user()->borrowRequests()->findOrFail($borrowRequest);

        abort_unless($record->status === 'pending', 409, 'Only pending requests can be cancelled.');

        $record->delete();

        return response()->json(null, 204);
    }

    public function requestReturn(Request $request, int $borrowRequest): BorrowRequestResource
    {
        $record = $request->user()->borrowRequests()
            ->with(['equipment', 'user'])
            ->findOrFail($borrowRequest);

        abort_unless($record->status === 'approved', 409, 'Only approved requests can be returned.');

        $record->update([
            'status' => 'returned',
            'returned_at' => now(),
        ]);

        return new BorrowRequestResource($record->refresh()->load(['equipment', 'user']));
    }
}
