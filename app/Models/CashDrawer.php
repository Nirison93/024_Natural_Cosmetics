<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CashDrawer extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'date',
        'opening_balance',
        'opening_denominations',
        'closing_balance',
        'closing_denominations',
        'opened_at',
        'closed_at',
        'status',
    ];

    protected $casts = [
        'date' => 'date',
        'opening_balance' => 'decimal:2',
        'opening_denominations' => 'array',
        'closing_balance' => 'decimal:2',
        'closing_denominations' => 'array',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
