<?php

namespace App\Http\Middleware;

use App\Models\MenuItem;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'is_admin' => $user ? (bool) $user->is_admin : false,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error'   => fn () => $request->session()->get('error'),
            ],
            'usdRate' => fn () => $user ? $user->usdRate() : 1200,
            'menuItems' => fn () => MenuItem::where('is_active', true)->orderBy('position')->get(),
            'plan' => fn () => $user
                ? app(\App\Services\PlanService::class)->summary($user->families()->first())
                : null,
        ];
    }
}
