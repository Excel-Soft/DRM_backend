<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HostingPackage extends Model
{
    protected $table = 'webxl_package';
    protected $primaryKey = 'pack_id';
    public $timestamps = false;

    protected $fillable = [
        'title',
        'space'
    ];
}
