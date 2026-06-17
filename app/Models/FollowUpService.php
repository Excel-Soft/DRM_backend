<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FollowUpService extends Model
{
    protected $table = 'webxl_follow_up_services';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'added_by',
        'method',
        'talk_time',
        'created_at',
    ];

    /**
     * Get the user who added this follow-up service.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'added_by', 'user_id');
    }
}
