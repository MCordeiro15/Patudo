<?php

/**
 * Middleware que configura os dados partilhados enviados para o front-end Vue via Inertia. Adiciona dados do utilizador, flash messages e configuração de aparência.
 * Middleware that configures shared data sent to the Vue front-end via Inertia. Adds user data, flash messages, and appearance settings.
 */

namespace App\Http\Middleware;

use App\Http\Controllers\UserAvatarController;
use App\Models\Petsitter;
use App\Models\SupportTicket;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $authUser = $user?->toArray();
        if ($user && $authUser) {
            $authUser['is_petsitter'] = $user->isPetsitter();
            $authUser['avatar_url'] = UserAvatarController::urlFor($user);
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $authUser,
                'isAdmin' => $request->user()?->isAdmin() ?? false,
            ],
            'unreadNotificationCount' => fn () => $user
                ? $user->notifications()->withinRetention()->whereNull('read_at')->count()
                : 0,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // Números das bolinhas do menu de admin. A closure só corre quando a prop é enviada
            // (um router.reload({ only: ['adminCounts'] }) pede só esta); para quem não é admin é null, sem consultas.
            'adminCounts' => fn () => $request->user()?->isAdmin() ? [
                'pending_petsitters' => Petsitter::where('approval_status', 'pending')->count(),
                'open_reports' => SupportTicket::where('type', 'complaint')->where('status', 'open')->count(),
                'open_support' => SupportTicket::where('type', 'help')->where('status', 'open')->count(),
            ] : null,
        ];
    }
}
