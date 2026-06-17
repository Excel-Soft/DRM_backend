<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attribute extends Model
{
    protected $table = 'webxl_attribute';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'refId',
        'name',
        'time',
    ];
}
