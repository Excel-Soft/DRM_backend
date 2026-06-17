<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SetterGet extends Model
{
    protected $table = 'webxl_setterget';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'terget_cat',
        'user_id',
        'terget_id',
        'start_date',
        'end_date',
    ];

    /**
     * Get the associated user.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /**
     * Get the associated target details.
     */
    public function target()
    {
        return $this->belongsTo(Target::class, 'terget_id', 'terget_id');
    }
}
