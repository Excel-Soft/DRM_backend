<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    protected $table = 'webxl_company';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'com_id',
        'cname',
        'contact',
        'ntn',
        'grade',
        'comment',
        'assignId',
        'create_date',
    ];

    /**
     * Get the user that this company is assigned to.
     */
    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignId', 'user_id');
    }
}
