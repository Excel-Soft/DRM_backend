<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellProduct extends Model
{
    protected $table = 'webxl_sell_products';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'sell_id',
        'pro_type',
        'key_id',
        'server_type',
        'start_date',
        'end_date',
        'last_expire',
        'af_coname',
        'status',
        'deactive_reason'
    ];

    public function sell()
    {
        return $this->belongsTo(Sell::class, 'sell_id', 'id');
    }
}
