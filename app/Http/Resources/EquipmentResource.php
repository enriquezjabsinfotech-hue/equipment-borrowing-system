<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EquipmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $quantity = (int) $this->quantity;
        $borrowedQuantity = (int) ($this->borrowed_quantity
            ?? $this->borrowRequests()->where('status', 'approved')->sum('quantity'));
        $availableQuantity = max(0, $quantity - $borrowedQuantity);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category,
            'icon' => $this->icon,
            'is_active' => $this->is_active,
            'quantity' => $quantity,
            'borrowed_quantity' => $borrowedQuantity,
            'available_quantity' => $availableQuantity,
            'available' => $this->is_active && $availableQuantity > 0,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
