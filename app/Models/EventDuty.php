<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EventDuty extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_event_duty';
    public $timestamps = false;

    protected $fillable = [
        'event_name', 'duty', 'duty_person', 'detail', 'duty_create_person', 'create_at'
    ];

    public function event()
    {
        return $this->belongsTo(Event::class, 'event_name');
    }
}
