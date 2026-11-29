<?php

namespace App\Money;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * An exact US dollar amount in nanodollars (1e-9 USD), the precision Pixelforge reports.
 */
final readonly class Usd implements JsonSerializable, Stringable
{
    public const int NANO_PER_DOLLAR = 1_000_000_000;

    private const string DECIMAL_PATTERN = '/^(-?)(\d{1,9})(?:\.(\d{1,9}))?$/';

    private function __construct(public int $nano) {}

    public static function nano(int $nano): self
    {
        return new self($nano);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Parses an exact decimal such as "0.046125000" or "12.50". Floats and scientific notation are rejected.
     */
    public static function fromDecimalString(string $value): self
    {
        if (preg_match(self::DECIMAL_PATTERN, $value, $parts) !== 1) {
            throw new InvalidArgumentException("[{$value}] is not a decimal dollar amount with at most 9 places.");
        }

        $nano = (int) $parts[2] * self::NANO_PER_DOLLAR + (int) str_pad($parts[3] ?? '', 9, '0');

        return new self($parts[1] === '-' ? -$nano : $nano);
    }

    public function toDecimalString(): string
    {
        $absolute = abs($this->nano);

        return sprintf(
            '%s%d.%09d',
            $this->nano < 0 ? '-' : '',
            intdiv($absolute, self::NANO_PER_DOLLAR),
            $absolute % self::NANO_PER_DOLLAR,
        );
    }

    /**
     * Rounded for display only, never for storage. Costs round up so a price is never understated;
     * balances round down so nobody is shown credit they don't have.
     */
    public function format(int $places = 4, bool $roundUp = false): string
    {
        $step = 10 ** (9 - $places);
        $absolute = abs($this->nano);
        $units = $roundUp === ($this->nano >= 0) ? intdiv($absolute + $step - 1, $step) : intdiv($absolute, $step);
        $sign = $this->nano < 0 && $units > 0 ? '-' : '';
        $whole = intdiv($units, 10 ** $places);
        $fraction = $units % (10 ** $places);

        return $places === 0
            ? sprintf('%s$%d', $sign, $whole)
            : sprintf('%s$%d.%0'.$places.'d', $sign, $whole, $fraction);
    }

    public function plus(self $other): self
    {
        return new self($this->nano + $other->nano);
    }

    public function minus(self $other): self
    {
        return new self($this->nano - $other->nano);
    }

    public function negate(): self
    {
        return new self(-$this->nano);
    }

    public function isNegative(): bool
    {
        return $this->nano < 0;
    }

    public function isZero(): bool
    {
        return $this->nano === 0;
    }

    public function compare(self $other): int
    {
        return $this->nano <=> $other->nano;
    }

    public function greaterThan(self $other): bool
    {
        return $this->nano > $other->nano;
    }

    public function equals(self $other): bool
    {
        return $this->nano === $other->nano;
    }

    /**
     * Nanodollars as a string, so JavaScript never loses precision past 2^53.
     */
    public function jsonSerialize(): string
    {
        return (string) $this->nano;
    }

    public function __toString(): string
    {
        return $this->toDecimalString();
    }
}
