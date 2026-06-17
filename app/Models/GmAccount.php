<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GmAccount extends Model
{
    protected $table = 'webxl_gmaccount';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'com_id',
        'create_data',
    ];

    /**
     * Get the user associated with this GM account.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
