<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DatasetImage extends Model
{
    protected $guarded = ['id'];

    public function disorderClass()
    {
        return $this->belongsTo(DisorderClass::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
