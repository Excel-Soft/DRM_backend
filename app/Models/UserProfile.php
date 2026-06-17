<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserProfile extends Model
{
    protected $table = 'webxl_user';

    protected $primaryKey = 'user_id';

    public $timestamps = false;

    protected $fillable = [
        'att_id',
        'name',
        'fname',
        'email',
        'officeNumber',
        'guardiansNumber',
        'cinc',
        'joinDate',
        'serviceYears',
        'basicSalary',
        'dailyAll',
        'mobileAll',
        'conveyanceAll',
        'adminAll',
        'netSalary',
        'relaxationMin',
        'timeIn',
        'timeOut',
        'facebookId',
        'dob',
        'roleId',
        'underWork',
        'salary_distribution',
        'address',
        'gender',
        'picture',
        'country',
        'increment',
        'branch',
        'allowed_branch',
        'doc',
        'updated_at',
    ];

    /**
     * Get the associated login details.
     */
    public function login()
    {
        return $this->hasOne(User::class, 'user_id', 'user_id');
    }
}
