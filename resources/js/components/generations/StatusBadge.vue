<script setup lang="ts">
import { computed } from 'vue';
import type { StatusTone } from '@/services/generation.service';

const props = defineProps<{
    label: string;
    tone: StatusTone;
}>();

const TONES: Record<StatusTone, string> = {
    waiting: 'bg-muted text-muted-foreground',
    working: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    success: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    danger: 'bg-red-500/10 text-red-700 dark:text-red-300',
};

const classes = computed(() => TONES[props.tone]);
const pulsing = computed(
    () => props.tone === 'waiting' || props.tone === 'working',
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium transition-colors duration-300"
        :class="classes"
    >
        <span class="relative flex size-1.5">
            <span
                v-if="pulsing"
                class="absolute inline-flex size-full animate-ping rounded-full bg-current opacity-60"
            />
            <span
                class="relative inline-flex size-1.5 rounded-full bg-current"
            />
        </span>
        {{ label }}
    </span>
</template>
