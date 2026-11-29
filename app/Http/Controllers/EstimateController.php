<?php

namespace App\Http\Controllers;

use App\Http\Requests\Generations\EstimateRequest;
use App\Models\User;
use App\Pixelforge\PricingRepository;
use App\Pixelforge\PricingUnavailable;
use App\Pricing\CostEstimator;
use Illuminate\Http\JsonResponse;

/**
 * The live price on the Generate page. Computed here, never in the browser, so there is one
 * implementation of the money math; submitting recomputes it the same way.
 */
final class EstimateController extends Controller
{
    public function __invoke(EstimateRequest $request, PricingRepository $pricing, CostEstimator $estimator): JsonResponse
    {
        try {
            $estimate = $estimator->estimate($request->spec(), $pricing->current(), (int) config('pixelforge.markup_bps'));
        } catch (PricingUnavailable) {
            return response()->json(['message' => 'Pixelforge pricing is unavailable right now.'], 503);
        }

        /** @var User $user */
        $user = $request->user();
        $balance = $user->currentBalanceNano();

        return response()->json([
            'charge_min_nano' => (string) $estimate->chargeMin->nano,
            'charge_max_nano' => (string) $estimate->chargeMax->nano,
            'markup_bps' => $estimate->markupBps,
            'tokens' => [
                'input_text' => ['min' => $estimate->inputTextTokens->min, 'max' => $estimate->inputTextTokens->max],
                'input_image' => ['min' => $estimate->inputImageTokens, 'max' => $estimate->inputImageTokens],
                'output' => ['min' => $estimate->outputTokens, 'max' => $estimate->outputTokens],
                'reasoning' => ['min' => $estimate->reasoningTokens->min, 'max' => $estimate->reasoningTokens->max],
            ],
            'balance_nano' => (string) $balance,
            // The same rule CreateGeneration enforces: the whole maximum must fit.
            'affordable' => $balance >= $estimate->chargeMax->nano,
        ]);
    }
}
