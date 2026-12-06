<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    // Bảng customers dùng registered_at thay cho created_at
    const CREATED_AT = 'registered_at';

    protected $fillable = ['user_id', 'customer_code', 'full_name', 'phone', 'tier_id'];

    public function tier()
    {
        return $this->belongsTo(MembershipTier::class, 'tier_id');
    }

    public function wallet()
    {
        return $this->hasOne(Wallet::class);
    }
}
