<script setup lang="ts">
import { Sparkles } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import SegmentedControl from '@/components/SegmentedControl.vue';
import ReferenceImageFields from '@/components/generations/ReferenceImageFields.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { GenerationFormData, Option } from '@/types';

defineProps<{
    sizes: Option[];
    qualities: Option[];
    maxReferences: number;
    canAddReference: boolean;
    promptCounter: string;
    promptTooLong: boolean;
    processing: boolean;
    blockedReason: string | null;
    errors: Partial<Record<string, string>>;
}>();

const form = defineModel<GenerationFormData>({ required: true });

const emit = defineEmits<{
    submit: [];
    addReference: [];
    removeReference: [index: number];
}>();
</script>

<template>
    <form class="grid gap-6" @submit.prevent="emit('submit')">
        <div class="grid gap-2">
            <div class="flex items-end justify-between">
                <Label for="prompt">Prompt</Label>
                <span
                    class="text-xs tabular-nums transition-colors"
                    :class="
                        promptTooLong ? 'text-red-600' : 'text-muted-foreground'
                    "
                >
                    {{ promptCounter }}
                </span>
            </div>
            <textarea
                id="prompt"
                v-model="form.prompt"
                v-focus
                rows="5"
                placeholder="A lighthouse on a cliff at dawn, oil painting"
                :aria-invalid="Boolean(errors.prompt) || promptTooLong"
                class="w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30"
            />
            <InputError :message="errors.prompt" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label>Size</Label>
                <SegmentedControl
                    v-model="form.size"
                    :options="sizes"
                    label="Size"
                />
                <InputError :message="errors.size" />
            </div>
            <div class="grid gap-2">
                <Label>Quality</Label>
                <SegmentedControl
                    v-model="form.quality"
                    :options="qualities"
                    label="Quality"
                />
                <InputError :message="errors.quality" />
            </div>
        </div>

        <ReferenceImageFields
            v-model="form.reference_images"
            :can-add="canAddReference"
            :max="maxReferences"
            :errors="errors"
            @add="emit('addReference')"
            @remove="emit('removeReference', $event)"
        />

        <div class="grid gap-2">
            <Button
                type="submit"
                size="lg"
                class="w-full transition-transform active:scale-[0.98] sm:w-fit"
                :disabled="processing || blockedReason !== null"
            >
                <Spinner v-if="processing" />
                <Sparkles v-else />
                {{ processing ? 'Submitting' : 'Generate' }}
            </Button>
            <InputError
                :message="
                    errors.balance ?? errors.uuid ?? blockedReason ?? undefined
                "
            />
        </div>
    </form>
</template>
