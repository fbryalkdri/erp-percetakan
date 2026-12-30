<?php

namespace App\Models;

use App\Casts\CalendarDate;
use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    protected $fillable = ['title', 'appointment_date', 'appointment_time', 'customer_name', 'notes'];

    protected function casts(): array
    {
        return ['appointment_date' => CalendarDate::class];
    }
}
