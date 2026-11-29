<?php

namespace App\Http\Controllers;

use App\Accounts\AccountClosed;
use App\Actions\CreateGeneration;
use App\Billing\IdempotencyKeyReused;
use App\Billing\InsufficientCredits;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Http\Requests\Generations\GenerationRules;
use App\Http\Requests\Generations\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Models\User;
use App\Money\Usd;
use App\Pixelforge\PricingUnavailable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class GenerationController extends Controller
{
    /** History filters, applied in the query, never in the browser. */
    public const array FILTERS = ['all', 'active', 'succeeded', 'failed'];

    public function index(Request $request): Response
    {
        $filter = in_array($request->query('status'), self::FILTERS, true) ? (string) $request->query('status') : 'all';
        $user = $this->user($request);

        return Inertia::render('generations/Index', [
            'filter' => $filter,
            'filters' => self::FILTERS,
            // Deferred: the page paints with skeleton cards, then the list arrives.
            'generations' => Inertia::defer(fn () => GenerationResource::collection(
                $user->generations()
                    ->tap(fn (Builder $query) => $this->applyFilter($query, $filter))
                    ->orderByDesc('id')
                    ->paginate(12)
                    ->withQueryString(),
            )),
        ]);
    }

    public function create(Request $request): Response
    {
        $retry = $request->query('retry');
        $source = is_string($retry) ? $this->user($request)->generations()->where('uuid', $retry)->first() : null;

        return Inertia::render('generations/Create', [
            'sizes' => array_map(fn (ImageSize $size) => ['value' => $size->value, 'label' => $size->label()], ImageSize::cases()),
            'qualities' => array_map(fn (ImageQuality $quality) => ['value' => $quality->value, 'label' => $quality->label()], ImageQuality::cases()),
            'limits' => ['prompt' => GenerationRules::PROMPT_MAX, 'referenceImages' => GenerationRules::REFERENCE_IMAGES_MAX],
            // "Try again" on a failed generation opens the form with its settings.
            'prefill' => $source === null ? null : [
                'prompt' => $source->prompt,
                'size' => $source->size->value,
                'quality' => $source->quality->value,
                'reference_images' => $source->reference_images,
            ],
        ]);
    }

    public function store(StoreGenerationRequest $request, CreateGeneration $create): RedirectResponse
    {
        try {
            $generation = $create->handle(
                $this->user($request),
                (string) $request->validated('uuid'),
                (string) $request->validated('prompt'),
                $request->size(),
                $request->quality(),
                $request->referenceImages(),
            );
        } catch (InsufficientCredits $e) {
            throw ValidationException::withMessages([
                'balance' => "This can cost up to {$e->required->format(roundUp: true)} and your balance is {$e->available->format()}.",
            ]);
        } catch (IdempotencyKeyReused) {
            throw ValidationException::withMessages(['uuid' => 'This form was already used. Reload the page to start a new generation.']);
        } catch (AccountClosed) {
            abort(403, 'This account has been deleted.');
        } catch (PricingUnavailable) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Pixelforge pricing is unavailable right now. Please try again shortly.']);

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Generation submitted. Up to '.Usd::nano($generation->hold_nano)->format(roundUp: true).' is reserved until it finishes.',
        ]);

        return to_route('generations.index');
    }

    /**
     * @param  Builder<Generation>  $query
     */
    private function applyFilter(Builder $query, string $filter): void
    {
        match ($filter) {
            'active' => $query->whereIn('status', GenerationStatus::unfinished()),
            'succeeded' => $query->where('status', GenerationStatus::Succeeded),
            'failed' => $query->where('status', GenerationStatus::Failed),
            default => null,
        };
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
