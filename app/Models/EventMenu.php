<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EventMenu extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_event_menu';
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'event_name', 'item', 'amount', 'detail', 'create_at'
    ];

    public function event()
    {
        return $this->belongsTo(Event::class, 'event_name');
    }
}
