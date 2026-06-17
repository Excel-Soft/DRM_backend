<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LastFollowup extends Model
{
    protected $table = 'webxl_last_followup';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'com_id',
        'uid',
        'nc',
    ];
}
