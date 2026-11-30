<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingStatusHistory extends Model
{
    // a migração cria a tabela no singular (sem isto o Laravel procurava "booking_status_histories")
    protected $table = 'booking_status_history';

    protected $fillable = [
        'booking_id',
        'old_status',
        'new_status',
        'changed_by',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
