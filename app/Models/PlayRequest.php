<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlayRequest extends Model
{
    public $timestamps = false;

    protected $guarded = ['id', 'pending_computer_id', 'pending_customer_id'];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'expires_at' => 'datetime',
            'handled_at' => 'datetime',
        ];
    }

    public function computer()
    {
        return $this->belongsTo(Computer::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
