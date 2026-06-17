<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerifyGm extends Model
{
    protected $table = 'webxl_verify_gm';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'com_id',
        'price',
        'renwal',
        'package',
        'create_date',
    ];

    /**
     * Get the user associated with this verification.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
