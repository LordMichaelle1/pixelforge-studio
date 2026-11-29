import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import { uuid } from '@/lib/uuid';
import { store } from '@/routes/generations';
import type {
    EstimateRequest,
    GenerationFormData,
    GenerationLimits,
    GenerationPrefill,
    Option,
} from '@/types';

/**
 * The Generate form. Its uuid is made once when the form opens: submitting twice (a double click, a retry
 * after a timeout) creates one generation and one reserve, because the server dedupes on it.
 */
export function useGenerationForm(options: {
    sizes: Option[];
    qualities: Option[];
    limits: GenerationLimits;
    prefill: GenerationPrefill | null;
}) {
    const form = useForm<GenerationFormData>({
        uuid: uuid(),
        prompt: options.prefill?.prompt ?? '',
        size: options.prefill?.size ?? options.sizes[0].value,
        quality: options.prefill?.quality ?? 'medium',
        reference_images: [...(options.prefill?.reference_images ?? [])],
    });

    // Code points on purpose, not graphemes: Pixelforge and the server (mb_strlen) count Unicode
    // characters this way, so the counter agrees with the 4,000 limit the server enforces.
    const promptLength = computed(() => Array.from(form.prompt).length);
    const promptCounter = computed(
        () =>
            `${promptLength.value.toLocaleString('en-US')} / ${options.limits.prompt.toLocaleString('en-US')}`,
    );
    const promptTooLong = computed(
        () => promptLength.value > options.limits.prompt,
    );
    const canAddReference = computed(
        () => form.reference_images.length < options.limits.referenceImages,
    );
    const estimateRequest = (): EstimateRequest => ({
        prompt: form.prompt,
        size: form.size,
        quality: form.quality,
        reference_images: form.reference_images.filter(
            (url) => url.trim() !== '',
        ),
    });

    function addReference(): void {
        if (canAddReference.value) {
            form.reference_images.push('');
        }
    }

    function removeReference(index: number): void {
        form.reference_images.splice(index, 1);
    }

    function submit(): void {
        form.transform((data) => ({
            ...data,
            reference_images: estimateRequest().reference_images,
        })).post(store.url(), {
            preserveScroll: true,
            onError: (errors) => {
                // Field errors show inline; say so once in case they are off screen.
                const first = Object.values(errors)[0];
                toast.error(first ?? 'Please check the form.');
            },
        });
    }

    return {
        form,
        promptCounter,
        promptTooLong,
        canAddReference,
        estimateRequest,
        addReference,
        removeReference,
        submit,
    };
}
