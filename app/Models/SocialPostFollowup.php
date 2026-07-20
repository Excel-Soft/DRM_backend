<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SocialPostFollowup extends Model
{
    use HasFactory;

    protected $table = 'webxl_social_post_followup';
    public $timestamps = false;

    protected $fillable = [
        'post_id',
        'user_id',
        'plat_form',
        'likes',
        'shares',
        'comments',
        'create_at'
    ];

    public function post()
    {
        return $this->belongsTo(SocialAccountPost::class, 'post_id', 'id');
    }
    
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id'); // Mapping by user_id
    }
}
