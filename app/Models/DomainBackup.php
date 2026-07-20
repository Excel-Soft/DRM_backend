<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainBackup extends Model
{
    protected $table = 'webxl_domain_backup';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'domain_name',
        'web_type',
        'server_link',
        'domain_detail',
        'create_at'
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
