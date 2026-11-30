<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use App\Models\BookingStatusHistory;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $query = Booking::with([
            'animals',
            'service',
            'user',
            'petsitter.user',
            'review',
        ]);

        $monthlyTotal = Booking::whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('total_price');

        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,approved,rejected,completed,cancelled'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query->when(! empty($filters['search']), function ($q) use ($filters) {
            $search = trim($filters['search']);

            $q->where(function ($q) use ($search) {

                if (ctype_digit($search)) {
                    $q->where('id', (int) $search);
                }

                $q->orWhereHas('user', function ($userQuery) use ($search) {
                    $userQuery->where('name', 'like', "%{$search}%");
                })->orWhereHas('petsitter.user', function ($userQuery) use ($search) {
                    $userQuery->where('name', 'like', "%{$search}%");
                });
            });
        });

        $query->when($request->filled('status'), function ($q) use ($request) {
            $q->where('status', $request->input('status'));
        });

        $bookings = $query->latest()
            ->paginate($filters['per_page'] ?? 8)
            ->withQueryString();

        return BookingResource::collection($bookings)->additional([
            'monthly_total' => (float) $monthlyTotal,
        ]);
    }

    public function show(Booking $booking)
    {
        return new BookingResource($booking->load([
            'animals',
            'service',
            'user',
            'petsitter.user',
            'review',
            'statusHistory.changedBy',
        ]));
    }

    public function cancel(Request $request, Booking $booking)
    {
        if ($booking->status === 'completed') {
            return response()->json([
                'message' => 'Não é possível cancelar uma reserva concluída.',
            ], 422);
        }

        DB::transaction(function () use ($request, $booking) {
            $oldStatus = $booking->status;

            $booking->update([
                'status' => 'cancelled',
            ]);

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'old_status' => $oldStatus,
                'new_status' => 'cancelled',
                'changed_by' => $request->user()->id,
            ]);
        });

        return response()->json([
            'message' => 'Reserva cancelada com sucesso.',
        ]);
    }
}
