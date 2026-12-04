<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Identification extends Model
{
    protected $guarded = [];

    protected $casts = ['scores' => 'array', 'is_demo' => 'boolean'];

    public function disorderClass()
    {
        return $this->belongsTo(DisorderClass::class);
    }
}
