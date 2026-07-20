<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DrmAllowedIp extends Model
{
    use HasFactory;

    protected $table = 'webxl_drm_allowed_ip';

    protected $fillable = [
        'created_by',
        'allowed_ip',
        'location',
        'browser',
        'ip_user',
    ];

    public function user()
    {
        return $this->belongsTo(UserProfile::class, 'created_by', 'user_id');
    }
}
