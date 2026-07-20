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
        return $this->belongsTo(UserProfile::class, 'assignId', 'user_id');
    }

    public function lastFollowup()
    {
        return $this->hasOne(LastFollowup::class, 'com_id', 'id')->orderBy('id', 'desc');
    }

    public function verifyGm()
    {
        return $this->hasOne(VerifyGm::class, 'com_id', 'id')->orderBy('id', 'desc');
    }

    public function gmAccount()
    {
        return $this->hasOne(GmAccount::class, 'com_id', 'id')->orderBy('id', 'desc');
    }

    public function latestInvoice()
    {
        return $this->hasOne(Invoice::class, 'com_id', 'id')->orderBy('invoice_id', 'desc');
    }
}
