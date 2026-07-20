<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DayTarget extends Model
{
    protected $table = 'webxl_day_target';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'method',
        'role',
        'target',
        'create_date',
    ];
}
