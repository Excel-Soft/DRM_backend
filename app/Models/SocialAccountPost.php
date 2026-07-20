<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SocialAccountPost extends Model
{
    use HasFactory;

    protected $table = 'webxl_social_account_post';
    public $timestamps = false;

    protected $fillable = [
        'post_platform',
        'post_title',
        'url_fb',
        'linkedin_url',
        'insta_url',
        'youtube_url',
        'tiktok_url',
        'account_type',
        'create_at'
    ];

    public function followups()
    {
        return $this->hasMany(SocialPostFollowup::class, 'post_id', 'id');
    }
}
