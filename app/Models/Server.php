<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Server extends Model
{
    protected $table = 'webxl_servers';
    protected $primaryKey = 'server_id';
    public $timestamps = false;

    protected $fillable = [
        'title',
        'space',
        'year',
        'server_name',
        'buying_date'
    ];
}
