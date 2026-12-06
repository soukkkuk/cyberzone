<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Chỉ để ĐỌC số dư. Số dư chỉ thay đổi bằng cách thêm dòng vào wallet_transactions.
 */
class Wallet extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = 'customer_id';
    protected $hidden = ['pin_hash'];
}
