<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'webxl_login';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'role_id',
        'username',
        'password',
        'change_pass',
        'last_login',
        'updated_at',
    ];

    protected $hidden = [
        'password',
    ];

    /**
     * Get the user's password.
     * Overridden to support legacy plain-text password checking.
     */
    public function getAuthPassword()
    {
        return $this->password;
    }

    /**
     * Get the user's profile details.
     */
    public function profile()
    {
        return $this->belongsTo(UserProfile::class, 'user_id', 'user_id');
    }

    /**
     * Get the roles assigned to this user.
     */
    public function getRolesAttribute()
    {
        $roleIds = array_filter(explode(',', $this->role_id));
        if (empty($roleIds)) {
            return collect();
        }
        return Role::whereIn('id', $roleIds)->get(['id', 'name']);
    }
}
