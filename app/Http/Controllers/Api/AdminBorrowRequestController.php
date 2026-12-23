<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BorrowRequestResource;
use App\Models\BorrowRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminBorrowRequestController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = BorrowRequest::query()->with(['equipment', 'user'])->latest();

        if ($request->filled('status')) {
            $validated = $request->validate([
                'status' => ['string', Rule::in(['pending', 'approved', 'rejected', 'returned'])],
            ]);
            $query->where('status', $validated['status']);
        }

        return BorrowRequestResource::collection($query->paginate(15));
    }

    public function updateStatus(Request $request, BorrowRequest $borrowRequest): BorrowRequestResource
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['approved', 'rejected', 'returned'])],
        ]);

        DB::transaction(function () use ($borrowRequest, $validated, $request): void {
            $record = BorrowRequest::query()->lockForUpdate()->findOrFail($borrowRequest->id);
            $nextStatus = $validated['status'];

            if ($nextStatus === 'approved') {
                if ($record->status !== 'pending') {
                    throw ValidationException::withMessages([
                        'status' => ['Only pending requests can be approved.'],
                    ]);
                }

                $equipment = $record->equipment()->lockForUpdate()->firstOrFail();
                $borrowedQuantity = $equipment->borrowRequests()
                    ->where('status', 'approved')
                    ->where('id', '!=', $record->id)
                    ->sum('quantity');
                $availableQuantity = max(0, $equipment->quantity - $borrowedQuantity);

                if (! $equipment->is_active || $record->quantity > $availableQuantity) {
                    throw ValidationException::withMessages([
                        'status' => ["Only {$availableQuantity} units remain available for this equipment."],
                    ]);
                }

                $record->update([
                    'status' => 'approved',
                    'approved_by' => $request->user()->id,
                ]);

                return;
            }

            if ($nextStatus === 'rejected' && $record->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => ['Only pending requests can be rejected.'],
                ]);
            }

            if ($nextStatus === 'returned' && $record->status !== 'approved') {
                throw ValidationException::withMessages([
                    'status' => ['Only approved requests can be marked returned.'],
                ]);
            }

            $record->update([
                'status' => $nextStatus,
                'returned_at' => $nextStatus === 'returned' ? now() : null,
            ]);
        });

        return new BorrowRequestResource(
            $borrowRequest->refresh()->load(['equipment', 'user'])
        );
    }
}
