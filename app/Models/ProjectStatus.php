<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectStatus extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_project_status';
    public $timestamps = false;
    protected $guarded = [];
}
