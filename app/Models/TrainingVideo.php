<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrainingVideo extends Model
{
    protected $table = 'webxl_training_videos';
    public $timestamps = false;
    protected $guarded = [];

    public function subCategory()
    {
        return $this->belongsTo(VideoSubCategory::class, 'sub_category_id');
    }
}
