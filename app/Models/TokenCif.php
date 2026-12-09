<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TokenCif extends Model
{
    protected $fillable = [
        'code',
        'customer_cif',
        'created_by'
    ];

    function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
