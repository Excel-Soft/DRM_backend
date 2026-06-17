<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaskAssign extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_task_assign';
    public $timestamps = false;
    protected $guarded = [];
}
