import { formatUsd } from '@/lib/money';

/**
 * The worked example on the landing page. Only the provider amounts are made up; the reserve and the
 * charge use the same rule as the real ledger (markup once on the total, rounded up), so the page can
 * never show a markup the app doesn't charge. The amounts are picked so every line is exact at four
 * places at the default 25%, which keeps the displayed rows adding up.
 */
const EXAMPLE_MAX_PROVIDER_NANO = 373_920_000n;
const EXAMPLE_ACTUAL_PROVIDER_NANO = 312_000_000n;

export type BillingExampleRow = {
    label: string;
    amount: string;
    emphasis?: boolean;
};

export type BillingExample = {
    markup: string;
    rows: BillingExampleRow[];
};

function withMarkup(providerNano: bigint, markupBps: number): bigint {
    const factor = 10_000n + BigInt(markupBps);

    return (providerNano * factor + 9_999n) / 10_000n;
}

export function billingExample(markupBps: number): BillingExample {
    const markup = `${markupBps / 100}%`;
    const reserved = withMarkup(EXAMPLE_MAX_PROVIDER_NANO, markupBps);
    const charged = withMarkup(EXAMPLE_ACTUAL_PROVIDER_NANO, markupBps);

    return {
        markup,
        rows: [
            { label: 'Reserved when you submit', amount: formatUsd(reserved) },
            {
                label: "Pixelforge's actual cost",
                amount: formatUsd(EXAMPLE_ACTUAL_PROVIDER_NANO),
            },
            {
                label: `You pay (cost + ${markup})`,
                amount: formatUsd(charged),
                emphasis: true,
            },
            {
                label: 'Back to your balance',
                amount: formatUsd(reserved - charged, 4, 'down'),
            },
        ],
    };
}
