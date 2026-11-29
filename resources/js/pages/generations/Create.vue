<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import BuyCreditsMenu from '@/components/credits/BuyCreditsMenu.vue';
import CostEstimateCard from '@/components/generations/CostEstimateCard.vue';
import GenerationForm from '@/components/generations/GenerationForm.vue';
import { useCostEstimate } from '@/composables/useCostEstimate';
import { useGenerationForm } from '@/composables/useGenerationForm';
import { create } from '@/routes/generations';
import type { GenerationLimits, GenerationPrefill, Option } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Generate', href: create() }] },
});

const props = defineProps<{
    sizes: Option[];
    qualities: Option[];
    limits: GenerationLimits;
    prefill: GenerationPrefill | null;
}>();

const {
    form,
    promptCounter,
    promptTooLong,
    canAddReference,
    estimateRequest,
    addReference,
    removeReference,
    submit,
} = useGenerationForm(props);

const { estimate, loading, problem, refresh } =
    useCostEstimate(estimateRequest);

// Buying credits changes the balance the estimate compares against.
const page = usePage();
watch(
    () => page.props.billing?.balance_nano,
    () => void refresh(),
);

// Submitting is blocked, with the reason shown, until the price is known and affordable.
const blockedReason = computed(() => {
    if (promptTooLong.value) {
        return `Prompts can be at most ${props.limits.prompt.toLocaleString('en-US')} characters.`;
    }

    return estimate.value?.shortfallMessage ?? null;
});
const needsCredits = computed(() => estimate.value?.affordable === false);
</script>

<template>
    <Head title="Generate" />

    <div
        class="mx-auto grid w-full max-w-6xl gap-8 p-4 md:p-6 lg:grid-cols-[1fr_22rem]"
    >
        <div class="grid content-start gap-6">
            <Heading
                title="Generate an image"
                description="See the price before you submit. You only pay the actual cost."
            />
            <GenerationForm
                v-model="form"
                :sizes="sizes"
                :qualities="qualities"
                :max-references="limits.referenceImages"
                :can-add-reference="canAddReference"
                :prompt-counter="promptCounter"
                :prompt-too-long="promptTooLong"
                :processing="form.processing"
                :blocked-reason="blockedReason"
                :errors="form.errors"
                @submit="submit"
                @add-reference="addReference"
                @remove-reference="removeReference"
            />
        </div>

        <aside class="grid content-start gap-3 lg:sticky lg:top-6">
            <CostEstimateCard
                :estimate="estimate"
                :loading="loading"
                :problem="problem"
            />
            <Transition
                enter-from-class="opacity-0 translate-y-1"
                enter-active-class="transition-all duration-200"
            >
                <BuyCreditsMenu
                    v-if="needsCredits"
                    class="w-full"
                    label="Buy credits to continue"
                />
            </Transition>
        </aside>
    </div>
</template>
