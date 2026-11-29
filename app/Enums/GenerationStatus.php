<?php

namespace App\Enums;

enum GenerationStatus: string
{
    /** Saved and paid for (held) here, not yet accepted by Pixelforge. */
    case Pending = 'pending';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    /**
     * Updates arrive out of order, so a status only ever moves to a higher rank. Both outcomes share the top rank:
     * once a generation has finished, nothing moves it again.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Pending => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed => 3,
        };
    }

    public function isTerminal(): bool
    {
        return $this->rank() === self::Succeeded->rank();
    }

    /**
     * @return list<self>
     */
    public static function unfinished(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => ! $status->isTerminal()));
    }
}
