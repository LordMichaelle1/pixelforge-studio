import { formatUsd, formatUsdExact, subtractNano } from '@/lib/money';
import type {
    EstimateBreakdownRow,
    EstimateResponse,
    EstimateView,
    TokenRange,
} from '@/types';

function tokens(range: TokenRange): string {
    const min = range.min.toLocaleString('en-US');

    return range.min === range.max
        ? min
        : `${min} to ${range.max.toLocaleString('en-US')}`;
}

function rows(response: EstimateResponse): EstimateBreakdownRow[] {
    const { input_text, input_image, output, reasoning } = response.tokens;
    const breakdown: EstimateBreakdownRow[] = [
        {
            label: 'Prompt',
            tokens: tokens(input_text),
            exact: input_text.min === input_text.max,
        },
        { label: 'Image output', tokens: tokens(output), exact: true },
        {
            label: 'Reasoning',
            tokens: tokens(reasoning),
            exact: reasoning.min === reasoning.max,
        },
    ];

    if (input_image.max > 0) {
        breakdown.splice(1, 0, {
            label: 'Reference images',
            tokens: tokens(input_image),
            exact: true,
        });
    }

    return breakdown;
}

/** Shapes the raw estimate into what the card shows. The maximum is also what gets reserved. */
export function toEstimateView(response: EstimateResponse): EstimateView {
    const upTo = formatUsd(response.charge_max_nano, 4, 'up');
    const balance = formatUsd(response.balance_nano, 4, 'down');

    return {
        upTo,
        asLowAs: formatUsd(response.charge_min_nano, 4, 'up'),
        exactMax: formatUsdExact(response.charge_max_nano),
        markup: `${response.markup_bps / 100}%`,
        rows: rows(response),
        affordable: response.affordable,
        balance,
        balanceAfter: formatUsd(
            subtractNano(response.balance_nano, response.charge_max_nano),
            4,
            'down',
        ),
        shortfallMessage: response.affordable
            ? null
            : `You need ${upTo} and you have ${balance}.`,
    };
}
