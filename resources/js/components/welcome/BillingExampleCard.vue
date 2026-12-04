<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { BillingExampleRow } from '@/lib/billingExample';

defineProps<{
    rows: BillingExampleRow[];
}>();

const ROW_DELAYS = ['0ms', '90ms', '180ms', '270ms'];
</script>

<template>
    <section
        class="rounded-xl border bg-card p-6 shadow-xs transition-shadow duration-300 hover:shadow-md"
        aria-label="Example of how one generation is billed"
    >
        <div class="flex items-center justify-between gap-4">
            <h2 class="text-sm font-medium text-muted-foreground">
                One generation, start to finish
            </h2>
            <Badge variant="secondary">Example</Badge>
        </div>

        <dl class="mt-5 grid gap-3 text-sm">
            <div
                v-for="(row, position) in rows"
                :key="row.label"
                class="flex animate-fade-up items-baseline justify-between gap-4 motion-reduce:animate-none"
                :class="{
                    'border-t pt-3 text-base font-semibold': row.emphasis,
                }"
                :style="{ animationDelay: ROW_DELAYS[position] }"
            >
                <dt :class="{ 'text-muted-foreground': !row.emphasis }">
                    {{ row.label }}
                </dt>
                <dd class="tabular-nums">{{ row.amount }}</dd>
            </div>
        </dl>

        <p class="mt-5 text-xs text-muted-foreground">
            The real charge can never go above what was reserved.
        </p>
    </section>
</template>
