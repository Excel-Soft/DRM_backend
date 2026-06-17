<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DayBook extends Model
{
    protected $table = 'webxl_day_book';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'method',
        'followup',
        'date',
        'talk_time',
    ];

    /**
     * Get the user associated with this day book entry.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
