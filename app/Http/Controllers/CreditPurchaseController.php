<?php

namespace App\Http\Controllers;

use App\Actions\PurchaseCredits;
use App\Billing\IdempotencyKeyReused;
use App\Http\Requests\PurchaseCreditsRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class CreditPurchaseController extends Controller
{
    public function store(PurchaseCreditsRequest $request, PurchaseCredits $purchase): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $purchase->handle($user, $request->pack(), (string) $request->validated('token'));
        } catch (IdempotencyKeyReused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'That purchase was already made. Refresh the page and try again.']);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added '.$request->pack()->amount()->format(2).' in credits.']);

        return back();
    }
}
