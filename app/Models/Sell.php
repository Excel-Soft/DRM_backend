<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sell extends Model
{
    protected $table = 'webxl_sell';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'com_id',
        'domain_name',
        'username',
        'passowrd',
        'reg_date'
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'com_id', 'id');
    }

    public function products()
    {
        return $this->hasMany(SellProduct::class, 'sell_id', 'id');
    }
}
