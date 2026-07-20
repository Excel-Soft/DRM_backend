<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Registry extends Model
{
    protected $table = 'webxl_registry';
    protected $primaryKey = 'registry_id';
    public $timestamps = false;

    protected $fillable = [
        'title'
    ];
}
