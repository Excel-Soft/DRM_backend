<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServicePool extends Model
{
    protected $table = 'webxl_servicepool';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'ta_user',
        'com_id',
        'parent_id',
        'note',
        'create_date',
    ];
}
