<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRequest;
use App\Models\User;
use App\Pixelforge\PixelforgeApiException;
use App\Pixelforge\UsageRepository;
use App\Reports\ProfitReport;
use App\Reports\UsageReconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use UnexpectedValueException;

/**
 * For operators: credit spend, provider cost and profit per day and user, checked against what
 * Pixelforge says it billed.
 */
final class ReportController extends Controller
{
    public function __invoke(ReportRequest $request, ProfitReport $report, UsageReconciliation $reconciliation, UsageRepository $usage): Response
    {
        $from = $request->from();
        $to = $request->to();

        return Inertia::render('admin/Report', [
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'user' => $request->userId(),
            ],
            'users' => User::query()->orderBy('email')->limit(500)->get(['id', 'email'])
                ->map(fn (User $user) => ['id' => $user->id, 'email' => $user->email]),
            'report' => $report->build($from, $to, $request->userId()),
            // Deferred: the report paints from our own database while Pixelforge is asked for its numbers.
            'reconciliation' => Inertia::defer(fn () => $this->reconcile($from, $to, $reconciliation, $usage)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function reconcile(CarbonImmutable $from, CarbonImmutable $to, UsageReconciliation $reconciliation, UsageRepository $usage): array
    {
        try {
            return ['available' => true, ...$reconciliation->compare($from, $to, $usage->between($from, $to))];
        } catch (ConnectionException|PixelforgeApiException|UnexpectedValueException $e) {
            Log::warning('Could not load Pixelforge usage for the admin report.', ['error' => $e->getMessage()]);

            return ['available' => false, 'message' => 'Pixelforge usage is unavailable right now, so the comparison is missing. Our own numbers above are complete.'];
        }
    }
}
