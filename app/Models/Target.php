<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Target extends Model
{
    protected $table = 'webxl_terget';

    protected $primaryKey = 'terget_id';

    public $timestamps = false;

    protected $fillable = [
        'terget_name',
        'target_number',
        'price',
        'conversion',
        'bonus',
        'type',
        'reward',
        'kwa',
        'vas',
        'pleanty',
        'max_amount',
        'package',
        'start_date',
        'end_date',
        'create_data',
        'detail',
    ];
}
