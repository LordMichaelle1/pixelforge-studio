/**
 * Money arrives as strings of nanodollars (1e-9 USD) and is formatted with BigInt, so the browser
 * never rounds a balance or a charge through a float. Display rounding only: costs round up so a
 * price is never understated, balances round down so nobody sees credit they don't have.
 */
const NANO_DIGITS = 9;

export type Rounding = 'up' | 'down';

export function formatUsd(
    nano: string | bigint,
    places = 4,
    rounding: Rounding = 'up',
): string {
    const value = BigInt(nano);
    const negative = value < 0n;
    const absolute = negative ? 0n - value : value;
    const step = 10n ** BigInt(NANO_DIGITS - places);
    const awayFromZero = (rounding === 'up') === !negative;
    const units = awayFromZero
        ? (absolute + step - 1n) / step
        : absolute / step;
    const scale = 10n ** BigInt(places);
    const whole = (units / scale).toLocaleString('en-US');
    const fraction = (units % scale).toString().padStart(places, '0');
    const sign = negative && units > 0n ? '-' : '';

    return places === 0 ? `${sign}$${whole}` : `${sign}$${whole}.${fraction}`;
}

/** The exact amount, all nine places, for tooltips. */
export function formatUsdExact(nano: string | bigint): string {
    return formatUsd(nano, NANO_DIGITS);
}

export function subtractNano(a: string, b: string): string {
    return (BigInt(a) - BigInt(b)).toString();
}
