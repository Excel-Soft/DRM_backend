<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VideoSubCategory extends Model
{
    protected $table = 'webxl_video_sub_category';
    public $timestamps = false;
    protected $guarded = [];

    public function category()
    {
        return $this->belongsTo(VideoCategory::class, 'category_id');
    }

    public function videos()
    {
        return $this->hasMany(TrainingVideo::class, 'sub_category_id')->orderBy('order', 'asc');
    }
}
