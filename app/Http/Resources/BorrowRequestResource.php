<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BorrowRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'equipment_id' => $this->equipment_id,
            'quantity' => $this->quantity,
            'equipment' => [
                'id' => $this->equipment->id,
                'name' => $this->equipment->name,
                'category' => $this->equipment->category,
                'icon' => $this->equipment->icon,
            ],
            'borrow_date' => $this->borrow_date?->format('Y-m-d'),
            'return_date' => $this->return_date?->format('Y-m-d'),
            'purpose' => $this->purpose,
            'status' => $this->status,
            'is_overdue' => $this->status === 'approved' && $this->return_date?->isBefore(today()),
            'requested_at' => $this->created_at,
            'approved_by' => $this->approved_by,
            'returned_at' => $this->returned_at,
            'borrower' => $this->when(
                $this->resource->relationLoaded('user'),
                function () {
                    $user = $this->resource->getRelation('user');

                    if (! $user) {
                        return [
                            'id' => $this->user_id,
                            'name' => 'Deleted account',
                            'email' => null,
                        ];
                    }

                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ];
                }
            ),
        ];
    }
}
