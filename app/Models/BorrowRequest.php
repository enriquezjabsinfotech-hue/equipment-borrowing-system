<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'equipment_id',
    'borrow_date',
    'return_date',
    'purpose',
    'quantity',
    'status',
    'approved_by',
    'returned_at',
])]
class BorrowRequest extends Model
{
    protected function casts(): array
    {
        return [
            'borrow_date' => 'date:Y-m-d',
            'return_date' => 'date:Y-m-d',
            'returned_at' => 'datetime',
            'quantity' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
