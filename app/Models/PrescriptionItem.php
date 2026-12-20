<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrescriptionItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'clinic_id',
        'prescription_id',
        'medication_name',
        'dose',
        'frequency',
        'duration',
        'quantity',
        'instructions',
    ];

    

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }
}
