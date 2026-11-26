<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialMovement extends Model
{
    protected $fillable = [
        'material_batch_id',
        'user_id',
        'client_operation_id',
        'type',
        'quantity_delta',
        'destination',
        'note',
        'performed_at',
        'previous_status',
        'new_status',
        'previous_location_id',
        'new_location_id',
    ];

    protected $casts = [
        'performed_at' => 'datetime',
    ];

    public function batch()
    {
        // Historia pokazuje takze ruchy partii wycofanych z uzycia.
        return $this->belongsTo(MaterialBatch::class, 'material_batch_id')->withTrashed();
    }

    public function user()
    {
        // Wykonawca ruchu jest znany takze po wycofaniu jego konta.
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function previousLocation()
    {
        return $this->belongsTo(WarehouseLocation::class, 'previous_location_id');
    }

    public function newLocation()
    {
        return $this->belongsTo(WarehouseLocation::class, 'new_location_id');
    }
}