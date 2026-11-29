<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Wallet } from '@lucide/vue';
import { computed } from 'vue';
import { formatUsd, formatUsdExact } from '@/lib/money';

const page = usePage();
const nano = computed(() => page.props.billing?.balance_nano ?? '0');
const display = computed(() => formatUsd(nano.value, 4, 'down'));
const exact = computed(
    () =>
        `${formatUsdExact(nano.value)} available (reserves already taken out)`,
);
</script>

<template>
    <div
        class="inline-flex items-center gap-2 rounded-full border bg-card px-3 py-1 text-sm shadow-xs"
        :title="exact"
    >
        <Wallet class="size-4 text-muted-foreground" />
        <span class="sr-only">Balance</span>
        <Transition
            mode="out-in"
            enter-from-class="opacity-0 -translate-y-1"
            leave-to-class="opacity-0 translate-y-1"
            enter-active-class="transition-all duration-200"
            leave-active-class="transition-all duration-150"
        >
            <span :key="display" class="font-medium tabular-nums">{{
                display
            }}</span>
        </Transition>
    </div>
</template>
