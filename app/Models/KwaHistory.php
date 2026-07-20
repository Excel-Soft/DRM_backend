<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KwaHistory extends Model
{
    protected $table = 'webxl_kwa_history';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'com_id',
        'kwa_id',
        'user_id',
        'pay',
        'type',
        'kwa_detail_pay',
        'pay_date',
    ];

    /**
     * Get the user associated with this KWA history record.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
