import { formatUsd, formatUsdExact } from '@/lib/money';
import type {
    ProfitReportData,
    Reconciliation,
    ReconciliationDay,
    ReportTotals,
} from '@/types';

export interface MoneyCell {
    display: string;
    short: string;
    negative: boolean;
}

export interface TotalsView {
    generations: string;
    charge: MoneyCell;
    cost: MoneyCell;
    profit: MoneyCell;
}

export interface ReportRowView extends TotalsView {
    key: string;
    label: string;
    isTotal: boolean;
}

export interface ReportDayView {
    date: string;
    label: string;
    empty: boolean;
    rows: ReportRowView[];
}

export interface ReconciliationDayView {
    date: string;
    oursCount: string;
    theirsCount: string;
    oursCost: string;
    theirsCost: string;
    tokens: string;
    matches: boolean;
}

export interface ReconciliationView {
    available: boolean;
    message: string;
    ok: boolean;
    days: ReconciliationDayView[];
}

const dayFormat = new Intl.DateTimeFormat('en-GB', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});

/**
 * Operators compare these with Pixelforge's exact strings, so the table shows all nine places; the
 * summary cards show four places, with the exact value in the tooltip.
 */
function money(nano: string): MoneyCell {
    return {
        display: formatUsdExact(nano),
        short: formatUsd(nano, 4, 'down'),
        negative: BigInt(nano) < 0n,
    };
}

export function toTotalsView(totals: ReportTotals): TotalsView {
    return {
        generations: totals.generations.toLocaleString('en-US'),
        charge: money(totals.charge_nano),
        cost: money(totals.provider_cost_nano),
        profit: money(totals.profit_nano),
    };
}

export function dayLabel(date: string): string {
    return dayFormat.format(new Date(`${date}T00:00:00Z`));
}

export function toReportDays(report: ProfitReportData): ReportDayView[] {
    return report.days.map((day) => ({
        date: day.date,
        label: dayLabel(day.date),
        empty: day.rows.length === 0,
        rows: [
            ...day.rows.map((row) => ({
                key: `${day.date}-${row.user_id}`,
                label: row.email,
                isTotal: false,
                ...toTotalsView(row),
            })),
            ...(day.rows.length > 1
                ? [
                      {
                          key: `${day.date}-total`,
                          label: 'Day total',
                          isTotal: true,
                          ...toTotalsView(day.total),
                      },
                  ]
                : []),
        ],
    }));
}

function tokens(day: ReconciliationDay): string {
    const theirs = day.pixelforge;

    if (theirs === null) {
        return 'Pixelforge returned no row for this day';
    }

    const keys = [
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
    ] as const;
    const differ = keys.filter((key) => day.ours[key] !== theirs[key]);

    return differ.length === 0
        ? 'Tokens match'
        : `Token counts differ: ${differ.map((key) => key.replace(/_/g, ' ')).join(', ')}`;
}

export function toReconciliationView(
    reconciliation: Reconciliation,
): ReconciliationView {
    if (!reconciliation.available) {
        return {
            available: false,
            message: reconciliation.message,
            ok: false,
            days: [],
        };
    }

    const n = reconciliation.mismatched_days;

    return {
        available: true,
        ok: reconciliation.matches,
        message: reconciliation.matches
            ? `All ${reconciliation.days.length} days match Pixelforge exactly.`
            : `${n} day${n === 1 ? '' : 's'} differ from Pixelforge.`,
        days: reconciliation.days.map((day) => ({
            date: dayLabel(day.date),
            oursCount: day.ours.generations.toLocaleString('en-US'),
            theirsCount:
                day.pixelforge?.generations.toLocaleString('en-US') ?? 'none',
            oursCost: `$${day.ours.cost_usd}`,
            theirsCost: day.pixelforge ? `$${day.pixelforge.cost_usd}` : 'none',
            tokens: tokens(day),
            matches: day.matches,
        })),
    };
}
