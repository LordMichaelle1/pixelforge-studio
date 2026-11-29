<?php

namespace App\Http\Middleware;

use App\Enums\CreditPack;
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
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'can' => ['viewAdminReport' => $request->user()?->can('view-admin-report') ?? false],
            ],
            // Shared so the header balance updates on every visit and every poll. A string of nanodollars,
            // so JavaScript never rounds it.
            'billing' => fn () => $request->user() === null ? null : [
                'balance_nano' => (string) $request->user()->currentBalanceNano(),
                'credit_packs' => array_map(fn (CreditPack $pack) => [
                    'value' => $pack->value,
                    'label' => $pack->amount()->format(0),
                ], CreditPack::cases()),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
