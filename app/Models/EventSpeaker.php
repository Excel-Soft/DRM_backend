<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EventSpeaker extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_event_speaker';
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'event_name', 'speaker', 'topic', 'detail', 'start_time', 'end_time', 'total_time', 'create_at'
    ];

    public function event()
    {
        return $this->belongsTo(Event::class, 'event_name');
    }
}
