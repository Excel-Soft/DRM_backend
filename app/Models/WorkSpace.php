<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WorkSpace extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_work_space';
    public $timestamps = false;
    protected $guarded = [];
}
