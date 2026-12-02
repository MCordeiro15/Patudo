<?php

/**
 * Controlador API para gestão de reservas de petsitters. Permite criar reservas, listar reservas do utilizador, ver detalhes e alterar o estado (pending, approved, rejected, completed, cancelled).
 * API controller for petsitter booking management. Allows creating bookings, listing user's bookings, viewing details, and changing status (pending, approved, rejected, completed, cancelled).
 */

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Animal;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\Notification;
use App\Models\Petsitter;
use App\Models\PetsitterService;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    /*
     * Mapa das mudanças de estado permitidas:
     * estado atual => [novo estado => quem pode fazer a mudança].
     * Se o estado atual não está aqui (rejected, cancelled, completed),
     * a reserva já terminou e não muda mais.
     */
    private const TRANSITIONS = [
        'pending' => ['approved' => 'petsitter', 'rejected' => 'petsitter', 'cancelled' => 'owner'],
        'approved' => ['completed' => 'petsitter', 'cancelled' => 'owner'],
    ];

    // Lista as reservas em que o utilizador é o dono OU o petsitter.
    /**
     * Lista todos os registos com paginação. Admin vê todos, utilizador normal vê apenas os seus.
     * Lists all records with pagination. Admin sees all, normal user sees only their own.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Booking::class);

        // ?pending=1 -> só pendentes (página Pedidos); ?pending=0 -> todas menos as pendentes (página Reservas)
        $request->validate(['pending' => 'sometimes|boolean']);

        $userId = $request->user()->id;

        return BookingResource::collection(
            Booking::with('animals', 'service', 'user', 'petsitter.user', 'review')
                // o where com função agrupa o OR entre parênteses
                ->where(fn ($q) => $q->where('user_id', $userId)->orWhere('petsitter_id', $userId))
                ->when($request->has('pending'), fn ($q) => $request->boolean('pending')
                    ? $q->where('status', 'pending')
                    : $q->where('status', '!=', 'pending'))
                ->latest()
                ->paginate(15)
                ->withQueryString()
        );
    }

    /** Verifica se o período pedido está livre antes de iniciar o pagamento. */
    public function availability(Request $request)
    {
        $data = $request->validate([
            'petsitter_id' => ['required', 'integer', $this->bookablePetsitterRule()],
            'start_date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'entrance_hour' => ['nullable', 'date_format:H:i'],
            'exit_hour' => ['nullable', 'date_format:H:i'],
        ]);

        if (
            $data['start_date'] === $data['end_date'] &&
            ! empty($data['entrance_hour']) &&
            ! empty($data['exit_hour']) &&
            $data['exit_hour'] <= $data['entrance_hour']
        ) {
            throw ValidationException::withMessages([
                'exit_hour' => 'A hora de saída deve ser posterior à hora de entrada.',
            ]);
        }

        $available = ! $this->hasOverlappingBooking(
            (int) $data['petsitter_id'],
            $data['start_date'],
            $data['end_date'],
            $data['entrance_hour'] ?? null,
            $data['exit_hour'] ?? null,
        );

        return response()->json([
            'available' => $available,
            'message' => $available ? null : 'O petsitter já tem uma reserva que se sobrepõe a este período.',
        ]);
    }

    /**
     * Cria um novo registo após validação dos dados do pedido. Retorna o recurso criado com status 201.
     * Creates a new record after validating request data. Returns the created resource with status 201.
     */
    public function store(Request $request)
    {
        Gate::authorize('create', Booking::class);

        $user = $request->user();

        $data = $request->validate([
            'petsitter_id' => [
                'required', 'integer',
                // tem de existir, estar aprovado e ter a conta ativa (não suspensa nem banida)
                $this->bookablePetsitterRule(),
                // não podes reservar a ti próprio
                Rule::notIn([$user->id]),
            ],
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after_or_equal:start_date',
            'service_id' => [
                'required', 'integer',
                // o serviço tem de existir E ser do petsitter escolhido
                Rule::exists('petsitter_services', 'id')->where('petsitter_id', $request->input('petsitter_id')),
            ],
            'animal_ids' => 'required|array|min:1',
            // cada animal tem de existir E ser do utilizador autenticado
            'animal_ids.*' => ['integer', 'distinct', Rule::exists('animals', 'id')->where('user_id', $user->id)->whereNull('deleted_at')],
            'message' => ['nullable', 'string', 'max:500'],
            'zone' => ['nullable', 'string', 'max:255'],
            'entrance_hour' => ['nullable', 'date_format:H:i'],
            'exit_hour' => ['nullable', 'date_format:H:i'],
        ]);

        if (
            $data['start_date'] === $data['end_date'] &&
            ! empty($data['entrance_hour']) &&
            ! empty($data['exit_hour']) &&
            $data['exit_hour'] <= $data['entrance_hour']
        ) {
            return response()->json([
                'message' => 'A hora de saída deve ser posterior à hora de entrada.',
                'errors' => [
                    'exit_hour' => [
                        'A hora de saída deve ser posterior à hora de entrada.',
                    ],
                ],
            ], 422);
        }

        $petsitter = Petsitter::findOrFail($data['petsitter_id']);
        $service = PetsitterService::findOrFail($data['service_id']);
        $acceptedSizes = array_map(
            fn ($size) => strtolower((string) $size),
            $petsitter->accepted_sizes ?? [],
        );

        if ($acceptedSizes) {
            $incompatibleAnimals = Animal::whereIn('id', $data['animal_ids'])
                ->get(['name', 'size'])
                ->filter(fn (Animal $animal) => ! in_array(strtolower($animal->size), $acceptedSizes, true));

            if ($incompatibleAnimals->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'animal_ids' => 'O petsitter não aceita animais deste porte: '.$incompatibleAnimals->pluck('name')->join(', ').'.',
                ]);
            }
        }

        // o petsitter tem de trabalhar em todos os dias da semana do período
        $missingDays = $this->unavailableWeekdays($petsitter, $data['start_date'], $data['end_date']);

        if ($missingDays) {
            throw ValidationException::withMessages([
                'start_date' => 'O petsitter não está disponível à '.$this->joinWeekdays($missingDays).'.',
            ]);
        }

        // +1 porque os dois dias contam (1 a 3 dezembro = 3 dias)
        $days = (int) Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) + 1;
        $total = $service->price * $days;

        // transaction: ou grava a reserva E os animais E a notificação, ou não faz nada
        $booking = DB::transaction(function () use ($data, $user, $petsitter, $service, $total) {
            // Serializa pedidos para este petsitter e evita que dois pedidos simultâneos ocupem o mesmo horário.
            Petsitter::where('user_id', $petsitter->user_id)->lockForUpdate()->firstOrFail();

            if ($this->hasOverlappingBooking(
                $petsitter->user_id,
                $data['start_date'],
                $data['end_date'],
                $data['entrance_hour'] ?? null,
                $data['exit_hour'] ?? null,
            )) {
                throw ValidationException::withMessages([
                    'start_date' => 'O petsitter já tem uma reserva que se sobrepõe a este período.',
                ]);
            }

            $booking = Booking::create([
                'user_id' => $user->id,            // vem da sessão, não do pedido
                'petsitter_id' => $petsitter->user_id,
                'service_id' => $service->id,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'status' => 'pending',             // sempre pending ao criar
                'total_price' => $total, // calculado no servidor, com o preço do serviço
                'message' => $data['message'] ?? null,
                'zone' => $data['zone'] ?? null,
                'entrance_hour' => $data['entrance_hour'] ?? null,
                'exit_hour' => $data['exit_hour'] ?? null,
            ]);

            // escreve as linhas na tabela animal_bookings
            $booking->animals()->attach($data['animal_ids']);

            Notification::create([
                'user_id' => $petsitter->user_id,
                'type' => 'booking',
                'message' => 'Novo pedido de reserva',
                'booking_id' => $booking->id,
            ]);

            return $booking;
        });

        return (new BookingResource($booking->load('animals', 'service')))->response()->setStatusCode(201);
    }

    /** O petsitter_id tem de ser um petsitter reservável (Petsitter::scopeBookable). */
    private function bookablePetsitterRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_numeric($value) || ! Petsitter::query()->bookable()->whereKey((int) $value)->exists()) {
                $fail('Este petsitter não está disponível para reservas.');
            }
        };
    }

    private function hasOverlappingBooking(
        int $petsitterId,
        string $startDate,
        string $endDate,
        ?string $entranceHour,
        ?string $exitHour,
    ): bool {
        $requestedStart = $this->bookingStart($startDate, $entranceHour);
        $requestedEnd = $this->bookingEnd($endDate, $exitHour);

        return Booking::query()
            ->where('petsitter_id', $petsitterId)
            ->whereIn('status', ['pending', 'approved'])
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->get(['start_date', 'end_date', 'entrance_hour', 'exit_hour'])
            ->contains(function (Booking $booking) use ($requestedStart, $requestedEnd) {
                $existingStart = $this->bookingStart(
                    (string) $booking->start_date,
                    $booking->entrance_hour ? (string) $booking->entrance_hour : null,
                );
                $existingEnd = $this->bookingEnd(
                    (string) $booking->end_date,
                    $booking->exit_hour ? (string) $booking->exit_hour : null,
                );

                return $existingStart->lt($requestedEnd) && $existingEnd->gt($requestedStart);
            });
    }

    private function bookingStart(string $date, ?string $hour): Carbon
    {
        return Carbon::parse($date.' '.($hour ?? '00:00:00'));
    }

    private function bookingEnd(string $date, ?string $hour): Carbon
    {
        return $hour
            ? Carbon::parse($date.' '.$hour)
            : Carbon::parse($date)->addDay()->startOfDay();
    }

    /** Nomes dos dias da semana em português, pela chave guardada em availability_days. */
    private const WEEKDAYS_PT = [
        'monday' => 'segunda-feira',
        'tuesday' => 'terça-feira',
        'wednesday' => 'quarta-feira',
        'thursday' => 'quinta-feira',
        'friday' => 'sexta-feira',
        'saturday' => 'sábado',
        'sunday' => 'domingo',
    ];

    /**
     * Dias da semana do período em que o petsitter não trabalha (vazio = disponível em todos).
     * Basta ver os primeiros 7 dias: a partir daí os dias da semana repetem-se.
     * Weekdays in the period the petsitter does not work (empty = available on all of them).
     *
     * @return list<string>
     */
    private function unavailableWeekdays(Petsitter $petsitter, string $start, string $end): array
    {
        $available = $petsitter->availability_days ?? [];
        $first = Carbon::parse($start);
        $last = $first->copy()->addDays(6)->min(Carbon::parse($end));
        $missing = [];

        foreach (CarbonPeriod::create($first, $last) as $day) {
            $weekday = strtolower($day->englishDayOfWeek);

            if (! in_array($weekday, $available, true) && ! in_array($weekday, $missing, true)) {
                $missing[] = $weekday;
            }
        }

        return $missing;
    }

    /** "segunda-feira", "segunda-feira e terça-feira", "segunda-feira, terça-feira e sábado" */
    private function joinWeekdays(array $weekdays): string
    {
        $names = array_map(fn (string $day) => self::WEEKDAYS_PT[$day], $weekdays);
        $last = array_pop($names);

        return $names ? implode(', ', $names).' e '.$last : $last;
    }

    /**
     * Retorna os detalhes de um registo específico. Verifica permissão antes de exibir.
     * Returns details of a specific record. Checks permission before displaying.
     */
    public function show(Booking $booking)
    {
        Gate::authorize('view', $booking);

        // user e petsitter.user: nome, localidade e foto de cada um (detalhe da reserva e Pagamento Confirmado)
        return new BookingResource($booking->load('animals', 'service', 'review', 'user', 'petsitter.user', 'statusHistory.changedBy'));
    }

    // PATCH /api/bookings/{booking}/status
    /**
     * Altera o estado de uma reserva seguindo as transições permitidas (pending → approved/rejected, approved → completed).
     * Changes a booking's status following allowed transitions (pending → approved/rejected, approved → completed).
     */
    public function updateStatus(Request $request, Booking $booking)
    {
        // 403 se não for nem o dono nem o petsitter desta reserva
        Gate::authorize('updateStatus', $booking);

        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected', 'cancelled', 'completed'])],
        ]);

        // que papel tem quem faz o pedido nesta reserva?
        $who = $request->user()->id === $booking->petsitter_id ? 'petsitter' : 'owner';

        $oldStatus = $booking->status;
        $changedBy = $request->user()->id;

        // quem pode fazer esta mudança? (null se a mudança nem existe no mapa)
        $allowed = self::TRANSITIONS[$booking->status][$data['status']] ?? null;

        // 422: esta mudança de estado não existe (ex.: completed -> approved)
        if ($allowed === null) {
            return response()->json([
                'message' => "Não é possível passar de {$booking->status} para {$data['status']}.",
            ], 422);
        }

        // 403: a mudança existe, mas é do outro lado da reserva
        // (ex.: o dono a aceitar a própria reserva; só o petsitter aceita, recusa e conclui)
        if ($allowed !== $who) {
            return response()->json([
                'message' => $allowed === 'petsitter'
                    ? 'Só o petsitter desta reserva pode fazer esta alteração.'
                    : 'Só o dono desta reserva pode fazer esta alteração.',
            ], 403);
        }

        if (
            $data['status'] === 'completed' &&
            Carbon::parse($booking->end_date)->gt(Carbon::today())
        ) {
            return response()->json([
                'message' => 'A reserva só pode ser concluída após a data de fim.',
            ], 422);
        }

        DB::transaction(function () use ($booking, $data, $who, $oldStatus, $changedBy) {
            $booking->update(['status' => $data['status']]);

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'old_status' => $oldStatus,
                'new_status' => $data['status'],
                'changed_by' => $changedBy,
            ]);

            $messages = [
                'approved' => 'A reserva foi aceite.',
                'rejected' => 'A reserva foi recusada.',
                'cancelled' => 'A reserva foi cancelada.',
                'completed' => 'A reserva foi concluída.',
            ];

            Notification::create([
                'user_id' => $who === 'petsitter' ? $booking->user_id : $booking->petsitter_id,
                'type' => 'booking',
                'message' => $messages[$data['status']],
                'booking_id' => $booking->id,
            ]);
        });

        return new BookingResource($booking);
    }
}
