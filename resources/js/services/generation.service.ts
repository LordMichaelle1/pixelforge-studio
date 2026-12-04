import { formatUsd, formatUsdExact } from '@/lib/money';
import { create } from '@/routes/generations';
import type { Generation, GenerationStatus } from '@/types';

export type StatusTone = 'waiting' | 'working' | 'success' | 'danger';

/** Everything a history card shows, worked out once here so templates only print it. */
export interface GenerationView {
    uuid: string;
    prompt: string;
    meta: string;
    status: GenerationStatus;
    statusLabel: string;
    statusHint: string | null;
    tone: StatusTone;
    live: boolean;
    costLabel: string;
    costValue: string;
    costExact: string;
    /** "$0.0582 to $0.0864", what the form quoted before submitting. */
    estimateRange: string;
    imageUrl: string | null;
    imageNote: string | null;
    failed: boolean;
    failureMessage: string | null;
    /** "Try again" opens the form with this generation's settings. */
    retryUrl: string | null;
    createdAt: string;
    createdAtTitle: string;
}

const STATUS: Record<
    GenerationStatus,
    { label: string; hint: string | null; tone: StatusTone }
> = {
    pending: {
        label: 'Queued',
        hint: 'Waiting for a free slot at Pixelforge',
        tone: 'waiting',
    },
    queued: {
        label: 'Queued',
        hint: 'Accepted, waiting to start',
        tone: 'waiting',
    },
    processing: {
        label: 'Generating',
        hint: 'Usually 5 to 30 seconds',
        tone: 'working',
    },
    succeeded: { label: 'Ready', hint: null, tone: 'success' },
    failed: { label: 'Failed', hint: null, tone: 'danger' },
};

const relative = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });

export function relativeTime(iso: string, now: number = Date.now()): string {
    const seconds = Math.round((new Date(iso).getTime() - now) / 1000);
    const units: [Intl.RelativeTimeFormatUnit, number][] = [
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];

    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) {
            return relative.format(Math.round(seconds / size), unit);
        }
    }

    return 'just now';
}

function cost(
    generation: Generation,
): Pick<GenerationView, 'costLabel' | 'costValue' | 'costExact'> {
    if (generation.charge_nano !== null) {
        return {
            costLabel: 'Charged',
            costValue: formatUsd(generation.charge_nano),
            costExact: formatUsdExact(generation.charge_nano),
        };
    }

    if (generation.status === 'failed') {
        return {
            costLabel: 'Not charged',
            costValue: '$0.0000',
            costExact: 'Failed generations are free',
        };
    }

    return {
        costLabel: 'Reserved',
        costValue: formatUsd(generation.estimated_charge_max_nano),
        costExact: `${formatUsdExact(generation.estimated_charge_max_nano)} reserved until it finishes`,
    };
}

function imageNote(generation: Generation): string | null {
    if (generation.image_expired) {
        return 'Image expired. Pixelforge keeps images for 24 hours.';
    }

    return generation.status === 'succeeded' && generation.image_url === null
        ? 'No image returned.'
        : null;
}

export function toGenerationView(generation: Generation): GenerationView {
    const status = STATUS[generation.status];
    const references = generation.reference_images.length;

    return {
        uuid: generation.uuid,
        prompt: generation.prompt,
        meta: [
            generation.size_label,
            generation.quality_label,
            references > 0
                ? `${references} reference${references === 1 ? '' : 's'}`
                : null,
        ]
            .filter(Boolean)
            .join(' · '),
        status: generation.status,
        statusLabel: status.label,
        statusHint: status.hint,
        tone: status.tone,
        live: !generation.finished,
        ...cost(generation),
        estimateRange: `${formatUsd(generation.estimated_charge_min_nano)} to ${formatUsd(generation.estimated_charge_max_nano)}`,
        imageUrl: generation.image_url,
        imageNote: imageNote(generation),
        failed: generation.status === 'failed',
        failureMessage: generation.failure_message,
        retryUrl:
            generation.status === 'failed'
                ? create.url({ query: { retry: generation.uuid } })
                : null,
        createdAt: relativeTime(generation.created_at),
        createdAtTitle: new Date(generation.created_at).toLocaleString(),
    };
}

/** Status changes between two polls, for "image ready" and "failed" toasts. */
export function finishedSince(
    previous: Generation[],
    current: Generation[],
): Generation[] {
    const before = new Map(previous.map((g) => [g.uuid, g.finished]));

    return current.filter((g) => g.finished && before.get(g.uuid) === false);
}
