<?php

/**
 * Modelo Eloquent para reservas de petsitters. Contém datas de início/fim, estado (pending, approved, rejected, completed, cancelled), preço total e notas. Relaciona-se com o owner, petsitter, animais e review.
 * Eloquent model for petsitter bookings. Contains start/end dates, status (pending, approved, rejected, completed, cancelled), total price, and notes. Relates to owner, petsitter, animals, and review.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    /**
     * Campos que podem ser preenchidos em massa via create() ou fill().
     * Fields that can be mass-assigned via create() or fill().
     */
    protected $fillable = [
        'user_id',
        'petsitter_id',
        'service_id',
        'start_date',
        'end_date',
        'status',
        'total_price',
        'message',
        'zone',
        'entrance_hour',
        'exit_hour',
    ];

    public function animalBookings()
    {
        return $this->hasMany(AnimalBooking::class);
    }

    /**
     * Relação belongsTo com User. Retorna o proprietário/criador deste registo.
     * BelongsTo relationship with User. Returns the owner/creator of this record.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relação belongsTo com Petsitter. Retorna o perfil do petsitter associado.
     * BelongsTo relationship with Petsitter. Returns the associated petsitter profile.
     */
    public function petsitter()
    {
        return $this->belongsTo(Petsitter::class, 'petsitter_id', 'user_id'
        );
    }

    /**
     * Relação belongsTo com PetsitterService. Retorna o serviço escolhido nesta reserva (pode ser nulo em reservas antigas).
     * BelongsTo relationship with PetsitterService. Returns the service chosen in this booking (may be null on old bookings).
     */
    public function service()
    {
        return $this->belongsTo(PetsitterService::class, 'service_id');
    }

    /**
     * Relação belongsToMany com Animal. Retorna todos os animais associados a este registo.
     * BelongsToMany relationship with Animal. Returns all animals associated with this record.
     */
    public function animals()
    {
        return $this->belongsToMany(
            Animal::class,
            'animal_bookings',
            'booking_id',
            'animal_id'
        )->withTrashed(); // o histórico da reserva mantém os animais que o dono entretanto apagou
    }

    /**
     * Relação hasOne com Review. Retorna a avaliação associada a este registo.
     * HasOne relationship with Review. Returns the review associated with this record.
     */
    public function review()
    {
        return $this->hasOne(Review::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)
            ->orderBy('created_at');
    }
}
