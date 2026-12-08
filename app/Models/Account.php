<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * @handwritten Sign-in account (table `accounts`, unified schema v2). Not overwritten by the model generator.
 * Desktop users are imported with their plain-text passwords hashed during the transfer; no password is ever stored as text.
 */
final class Account extends Authenticatable
{
    protected $table = 'accounts';

    protected $guarded = ['id', 'password', 'remember_token'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'legacy_user_id' => 'integer',
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function accountCenterRoles(): HasMany
    {
        return $this->hasMany(AccountCenterRole::class, 'account_id');
    }

    public function accountCenterCapabilities(): HasMany
    {
        return $this->hasMany(AccountCenterCapability::class, 'account_id');
    }
}
