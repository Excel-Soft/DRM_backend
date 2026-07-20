<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $table = 'webxl_category';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'root_id',
        'name',
        'uae'
    ];

    public function children()
    {
        return $this->hasMany(Category::class, 'root_id', 'id')->with('children');
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, 'root_id', 'id');
    }
}
