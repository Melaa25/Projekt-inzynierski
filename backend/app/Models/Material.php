<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Material extends Model
{
    // Usuniety material jest tylko wycofywany z uzycia, zeby historia ruchow zostala.
    use SoftDeletes;

    protected $fillable = [
        'name',
        'weight',
        'length',
        'thickness',
    ];

    public function batches()
    {
        return $this->hasMany(MaterialBatch::class);
    }
}