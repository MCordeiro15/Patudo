<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use App\Models\BookingStatusHistory;
use App\Models\Notification;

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

        // mais recentes primeiro; o id desempata reservas criadas no mesmo segundo (ex.: as do seeder),
        // senão a ordem entre elas fica ao acaso e a paginação pode repetir ou saltar reservas
        $bookings = $query->latest()
            ->orderByDesc('id')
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
        // só se cancela uma reserva que ainda está a decorrer (pendente ou aceite);
        // concluídas, recusadas e já canceladas ficam como estão
        if (! in_array($booking->status, ['pending', 'approved'], true)) {
            return response()->json([
                'message' => 'Só é possível cancelar reservas pendentes ou aceites.',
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

            // avisa o dono e o petsitter, como quando são eles a mudar o estado
            foreach ([$booking->user_id, $booking->petsitter_id] as $userId) {
                Notification::create([
                    'user_id' => $userId,
                    'type' => 'booking',
                    'message' => 'A reserva foi cancelada pela administração.',
                    'booking_id' => $booking->id,
                ]);
            }
        });

        return response()->json([
            'message' => 'Reserva cancelada com sucesso.',
        ]);
    }
}
