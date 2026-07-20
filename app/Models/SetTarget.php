<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SetTarget extends Model
{
    use HasFactory;

    protected $table = 'webxl_setterget';
    protected $primaryKey = 'id';
    
    // The table uses `singDate` instead of created_at/updated_at
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'terget_id',
        'terget_cat',
        'target_num',
        'start_date',
        'end_date',
        'singDate'
    ];

    public function target()
    {
        return $this->belongsTo(Target::class, 'terget_id', 'terget_id');
    }

    public function user()
    {
        return $this->belongsTo(UserProfile::class, 'user_id', 'user_id');
    }
}
