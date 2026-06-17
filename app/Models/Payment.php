<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $table = 'webxl_payments';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'com_id',
        'invoice_id',
        'amount',
        'create_date',
    ];

    /**
     * Get the company associated with this payment.
     */
    public function company()
    {
        return $this->belongsTo(Company::class, 'com_id', 'id');
    }
}
