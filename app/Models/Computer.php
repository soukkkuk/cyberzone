<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Computer extends Model
{
    public function type()
    {
        return $this->belongsTo(ComputerType::class, 'computer_type_id');
    }
}
