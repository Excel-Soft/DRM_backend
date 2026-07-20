<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DrmSetting extends Model
{
    protected $table = 'webxl_drm_setting';
    public $timestamps = false;

    protected $fillable = [
        'menu_title',
        'icon',
        'url',
        'url_title',
        'dep',
        'allowed_role',
        'status'
    ];
}
