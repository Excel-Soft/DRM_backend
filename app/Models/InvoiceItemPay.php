<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceItemPay extends Model
{
    protected $table = 'webxl_invoice_item_pay';
    protected $guarded = [];
    public $timestamps = false;
}
