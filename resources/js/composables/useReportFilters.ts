import { router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { report } from '@/routes/admin';
import type { ReportFilters } from '@/types';

/**
 * The report's date range and user. Applying them reloads the page with new query parameters; all
 * filtering happens in the query on the server.
 */
export function useReportFilters(initial: ReportFilters) {
    const filters = reactive({
        from: initial.from,
        to: initial.to,
        user: initial.user === null ? '' : String(initial.user),
    });
    const applying = ref(false);

    function apply(): void {
        router.get(
            report.url(),
            {
                from: filters.from,
                to: filters.to,
                ...(filters.user === '' ? {} : { user: filters.user }),
            },
            {
                preserveScroll: true,
                onStart: () => (applying.value = true),
                onFinish: () => (applying.value = false),
            },
        );
    }

    return { filters, applying, apply };
}
