<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemRequestItem extends Model
{
    protected $fillable = [
        'item_request_id',
        'item_id',
        'requested_qty',
        'approved_qty',
        'fulfilled_qty',
        'batch_number',
        'expired_at',
        'notes',
    ];

    protected $casts = [
        'expired_at' => 'date',
    ];

    public function itemRequest(): BelongsTo
    {
        return $this->belongsTo(ItemRequest::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
