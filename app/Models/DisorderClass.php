<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DisorderClass extends Model
{
    protected $fillable = ['description', 'scientific_name', 'risk_level', 'initial_treatment'];

    public function datasetImages()
    {
        return $this->hasMany(DatasetImage::class);
    }
}
