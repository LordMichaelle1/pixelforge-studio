<script setup lang="ts">
import { Info } from '@lucide/vue';
import { Spinner } from '@/components/ui/spinner';
import type { EstimateView } from '@/types';

defineProps<{
    estimate: EstimateView | null;
    loading: boolean;
    problem: string | null;
}>();
</script>

<template>
    <section aria-live="polite" class="rounded-xl border bg-card p-5 shadow-xs">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-medium text-muted-foreground">
                Estimated cost
            </h2>
            <Spinner v-if="loading" class="text-muted-foreground" />
        </div>

        <div v-if="!estimate" class="mt-3 grid gap-2">
            <div class="h-9 w-40 shimmer rounded-md" />
            <div class="h-4 w-28 shimmer rounded" />
            <div class="mt-3 h-16 w-full shimmer rounded-md" />
        </div>

        <div
            v-else
            class="mt-2 transition-opacity duration-200"
            :class="{ 'opacity-60': loading }"
        >
            <Transition
                mode="out-in"
                enter-from-class="opacity-0 translate-y-1"
                leave-to-class="opacity-0 -translate-y-1"
                enter-active-class="transition-all duration-200"
                leave-active-class="transition-all duration-150"
            >
                <p
                    :key="estimate.upTo"
                    class="text-3xl font-semibold tracking-tight tabular-nums"
                    :title="estimate.exactMax"
                >
                    Up to {{ estimate.upTo }}
                </p>
            </Transition>
            <p class="text-sm text-muted-foreground tabular-nums">
                As low as {{ estimate.asLowAs }}
            </p>

            <dl class="mt-4 grid gap-1.5 border-t pt-3 text-sm">
                <div
                    v-for="row in estimate.rows"
                    :key="row.label"
                    class="flex justify-between gap-4"
                >
                    <dt class="text-muted-foreground">{{ row.label }}</dt>
                    <dd class="tabular-nums">{{ row.tokens }} tokens</dd>
                </div>
            </dl>

            <dl class="mt-3 grid gap-1.5 border-t pt-3 text-sm">
                <div class="flex justify-between">
                    <dt class="text-muted-foreground">Your balance</dt>
                    <dd class="tabular-nums">{{ estimate.balance }}</dd>
                </div>
                <div v-if="estimate.affordable" class="flex justify-between">
                    <dt class="text-muted-foreground">After reserving</dt>
                    <dd class="tabular-nums">{{ estimate.balanceAfter }}</dd>
                </div>
            </dl>

            <p class="mt-4 flex gap-2 text-xs text-muted-foreground">
                <Info class="mt-0.5 size-3.5 shrink-0" />
                We reserve the maximum while it runs, then charge only the
                actual cost plus {{ estimate.markup }}. Failed generations are
                free.
            </p>
        </div>

        <p v-if="problem" class="mt-3 text-sm text-red-600 dark:text-red-500">
            {{ problem }}
        </p>
    </section>
</template>
