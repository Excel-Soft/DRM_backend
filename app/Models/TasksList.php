<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TasksList extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_tasks_list';
    public $timestamps = false;
    protected $guarded = [];
}
