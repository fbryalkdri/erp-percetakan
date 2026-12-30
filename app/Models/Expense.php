<?php

namespace App\Models;

use App\Casts\CalendarDate;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    protected $fillable = ['order_id', 'category', 'description', 'amount', 'expense_date', 'proof_path'];

    protected function casts(): array
    {
        return ['expense_date' => CalendarDate::class, 'amount' => 'integer'];
    }
}
