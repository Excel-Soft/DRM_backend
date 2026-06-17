<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaskGroup extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_task_group';
    public $timestamps = false;
    protected $guarded = [];
}
