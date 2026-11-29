<script setup lang="ts">
import type { Option } from '@/types';

defineProps<{
    options: Option[];
    label: string;
}>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <div
        role="radiogroup"
        :aria-label="label"
        class="inline-flex w-full rounded-lg bg-muted p-1"
    >
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="model === option.value"
            class="flex-1 rounded-md px-3 py-1.5 text-sm font-medium text-muted-foreground transition-all duration-200 hover:text-foreground active:scale-[0.97] aria-checked:bg-background aria-checked:text-foreground aria-checked:shadow-sm"
            @click="model = option.value"
        >
            {{ option.label }}
        </button>
    </div>
</template>
