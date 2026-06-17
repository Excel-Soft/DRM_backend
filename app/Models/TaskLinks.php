<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaskLinks extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_task_links';
    public $timestamps = false;
    protected $guarded = [];
}
