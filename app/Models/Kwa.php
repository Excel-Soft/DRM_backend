<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Kwa extends Model
{
    protected $table = 'webxl_kwa';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'com_id',
        'kwa',
        'remaning',
        'detail',
        'type',
        'create_at',
    ];

    /**
     * Get the user associated with this KWA record.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
