<?php

namespace App\Models;

use App\Tenancy\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    use BelongsToShop;
    use HasFactory;

    protected $fillable = [
        'cart_id',
        'artwork_id',
        'type',
        'print_type',
        'frame',
        'size',
        'quantity',
        'artwork_data',
    ];

    protected $casts = [
        'artwork_data' => 'array',
    ];

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }
}