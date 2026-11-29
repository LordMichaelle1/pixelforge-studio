import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { uuid } from '@/lib/uuid';
import { store } from '@/routes/credits';

/**
 * The fake Buy credits button. Each click carries its own token, so a double click buys once; the
 * success toast comes from the server's flash.
 */
export function useBuyCredits() {
    const buying = ref<number | null>(null);

    function buy(pack: number): void {
        if (buying.value !== null) {
            return;
        }

        buying.value = pack;
        router.post(
            store.url(),
            { pack, token: uuid() },
            {
                preserveScroll: true,
                onError: () =>
                    toast.error('Could not add credits. Please try again.'),
                onFinish: () => (buying.value = null),
            },
        );
    }

    return { buying, buy };
}
