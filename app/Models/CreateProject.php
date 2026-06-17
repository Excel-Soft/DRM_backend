<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CreateProject extends Model
{
    use HasFactory;
    
    protected $table = 'webxl_create_project';
    public $timestamps = false;
    protected $guarded = [];
}
