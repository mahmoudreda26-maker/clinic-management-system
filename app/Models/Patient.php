<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    use HasUuids;

    protected $fillable = [
        'clinic_id',
        'name',
        'national_id',
        'phone',
        'address',
    ];

    public function clinic()
    {
        return $this->belongsTo(Clinic::class);
    }
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
    public function consultations(): HasMany
    {
        return $this->hasMany(Consultation::class);
    }
}
