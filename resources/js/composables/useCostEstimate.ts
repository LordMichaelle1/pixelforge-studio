import { onBeforeUnmount, ref, watch } from 'vue';
import type { Ref } from 'vue';
import { toast } from 'vue-sonner';
import { fetchEstimate } from '@/api/estimate.api';
import { ApiError, getApiErrorMessage, isAbortError } from '@/lib/errors';
import { toEstimateView } from '@/services/estimate.service';
import type { EstimateRequest, EstimateView } from '@/types';

const DEBOUNCE_MS = 300;

/**
 * The live price for the form. Waits for typing to pause, cancels any request a newer one replaces,
 * and keeps showing the last good estimate (dimmed) while the next one loads.
 */
export function useCostEstimate(request: () => EstimateRequest) {
    const estimate: Ref<EstimateView | null> = ref(null);
    const loading = ref(false);
    const problem = ref<string | null>(null);

    let timer: ReturnType<typeof setTimeout> | undefined;
    let inFlight: AbortController | undefined;

    async function refresh(): Promise<void> {
        inFlight?.abort();
        const controller = new AbortController();
        inFlight = controller;
        loading.value = true;

        try {
            estimate.value = toEstimateView(
                await fetchEstimate(request(), controller.signal),
            );
            problem.value = null;
        } catch (error) {
            if (isAbortError(error)) {
                return;
            }

            // A field the server rejects (a bad URL, say) is shown on the card; anything else gets a toast.
            problem.value = getApiErrorMessage(
                error,
                'Could not price this generation.',
            );

            if (!(error instanceof ApiError && error.status === 422)) {
                toast.error(problem.value);
            }
        } finally {
            if (inFlight === controller) {
                loading.value = false;
            }
        }
    }

    function schedule(): void {
        clearTimeout(timer);
        loading.value = true;
        timer = setTimeout(refresh, DEBOUNCE_MS);
    }

    watch(request, schedule, { deep: true, immediate: true });

    onBeforeUnmount(() => {
        clearTimeout(timer);
        inFlight?.abort();
    });

    return { estimate, loading, problem, refresh };
}
