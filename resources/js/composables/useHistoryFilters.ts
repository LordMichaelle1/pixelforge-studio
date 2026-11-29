import { computed } from 'vue';
import { index } from '@/routes/generations';
import type { HistoryFilter } from '@/types';

export interface FilterLink {
    value: HistoryFilter;
    label: string;
    href: string;
    active: boolean;
}

const LABELS: Record<HistoryFilter, string> = {
    all: 'All',
    active: 'In progress',
    succeeded: 'Ready',
    failed: 'Failed',
};

/** Links for the server-side status filter; the list itself is always filtered in the query. */
export function useHistoryFilters(
    filters: () => HistoryFilter[],
    current: () => HistoryFilter,
) {
    const links = computed<FilterLink[]>(() =>
        filters().map((value) => ({
            value,
            label: LABELS[value],
            href: index.url(
                value === 'all' ? undefined : { query: { status: value } },
            ),
            active: value === current(),
        })),
    );

    const emptyMessage = computed(() =>
        current() === 'all'
            ? 'No generations yet.'
            : `No ${LABELS[current()].toLowerCase()} generations.`,
    );

    return { links, emptyMessage };
}
