<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopExpense extends Model
{
    public const REASONS = [
        'Utility Bills',
        'Staff Tea & Meals',
        'Transport & Fuel',
        'Stationery & Packaging',
        'Shop Maintenance',
        'Salary & Advance',
        'Other',
    ];

    public $timestamps = false;

    protected $fillable = [
        'expense_date',
        'expense_reason',
        'description',
        'amount',
        'payment_method',
        'added_by',
    ];

    protected $casts = [
        'expense_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
