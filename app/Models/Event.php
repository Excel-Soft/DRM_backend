<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_event';
    public $timestamps = false;

    protected $fillable = [
        'name', 'event_type', 'amount', 'detail', 'user_id', 'start_time', 'end_time', 'attending', 'event_date', 'venu', 'map', 'create_at'
    ];

    public function speakers()
    {
        return $this->hasMany(EventSpeaker::class, 'event_name');
    }

    public function menus()
    {
        return $this->hasMany(EventMenu::class, 'event_name');
    }

    public function duties()
    {
        return $this->hasMany(EventDuty::class, 'event_name');
    }
}
