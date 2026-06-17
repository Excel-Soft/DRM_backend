<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VideoCategory extends Model
{
    protected $table = 'webxl_video_category';
    public $timestamps = false; // We manage timestamps manually or rely on DB default
    protected $guarded = [];

    public function subCategories()
    {
        return $this->hasMany(VideoSubCategory::class, 'category_id');
    }
}
