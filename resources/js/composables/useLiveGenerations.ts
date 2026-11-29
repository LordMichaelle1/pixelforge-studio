import { usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { toast } from 'vue-sonner';
import { formatUsd } from '@/lib/money';
import { finishedSince, toGenerationView } from '@/services/generation.service';
import type { GenerationView } from '@/services/generation.service';
import type { Generation } from '@/types';

const POLL_MS = 2000;

/**
 * Keeps the History page live. Polls only while something on screen is still running, reloads just the
 * list and the balance, and announces each generation that finishes.
 */
export function useLiveGenerations(
    generations: () => Generation[] | undefined,
) {
    const views = computed<GenerationView[]>(() =>
        (generations() ?? []).map(toGenerationView),
    );
    const hasLive = computed(() => views.value.some((view) => view.live));

    const { start, stop } = usePoll(
        POLL_MS,
        { only: ['generations', 'billing'] },
        { autoStart: false, keepAlive: false },
    );

    watch(hasLive, (live) => (live ? start() : stop()), { immediate: true });

    watch(
        () => generations() ?? [],
        (current, previous) => {
            for (const generation of finishedSince(previous ?? [], current)) {
                if (
                    generation.status === 'succeeded' &&
                    generation.charge_nano !== null
                ) {
                    toast.success(
                        `Image ready. Charged ${formatUsd(generation.charge_nano)}.`,
                    );
                } else {
                    toast.error(`Generation failed. You were not charged.`);
                }
            }
        },
    );

    return { views, hasLive };
}
