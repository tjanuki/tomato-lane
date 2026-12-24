<?php

namespace App\Http\Middleware;

use App\Board\CardChoices;
use App\Board\Palette;
use App\Timer\Timer;
use Illuminate\Http\Request;
use Inertia\Inertia;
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

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
            ],
            // The timer is in the header of every page.
            'timer' => fn () => $user ? app(Timer::class)->snapshot($user) : null,
            'palette' => fn () => $user ? Palette::of($user->projects()->get()) : null,
            // Asked for when the form to add time opens on a page without the board.
            'cards' => Inertia::optional(fn () => $user ? CardChoices::of($user) : []),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
