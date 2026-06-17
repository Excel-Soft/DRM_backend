<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HodMeeting extends Model
{
    protected $table = 'webxl_hod_meeting';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'meeting_by',
        'start_time',
        'end_time',
        'detail',
        'create_date',
    ];

    /**
     * Get the user that is attending the meeting.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /**
     * Get the manager hosting the meeting.
     */
    public function host()
    {
        return $this->belongsTo(User::class, 'meeting_by', 'user_id');
    }
}
