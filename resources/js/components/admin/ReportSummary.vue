<script setup lang="ts">
import type { TotalsView } from '@/services/report.service';

defineProps<{ totals: TotalsView }>();
</script>

<template>
    <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="animate-fade-up rounded-xl border bg-card p-4">
            <dt class="text-sm text-muted-foreground">Generations billed</dt>
            <dd class="mt-1 text-2xl font-semibold tabular-nums">
                {{ totals.generations }}
            </dd>
        </div>
        <div class="animate-fade-up rounded-xl border bg-card p-4">
            <dt class="text-sm text-muted-foreground">
                Credit spend (charged to users)
            </dt>
            <dd
                class="mt-1 text-2xl font-semibold tabular-nums"
                :title="totals.charge.display"
            >
                {{ totals.charge.short }}
            </dd>
        </div>
        <div class="animate-fade-up rounded-xl border bg-card p-4">
            <dt class="text-sm text-muted-foreground">
                Provider cost (Pixelforge)
            </dt>
            <dd
                class="mt-1 text-2xl font-semibold tabular-nums"
                :title="totals.cost.display"
            >
                {{ totals.cost.short }}
            </dd>
        </div>
        <div class="animate-fade-up rounded-xl border bg-card p-4">
            <dt class="text-sm text-muted-foreground">Profit</dt>
            <dd
                class="mt-1 text-2xl font-semibold tabular-nums"
                :class="{ 'text-red-600': totals.profit.negative }"
                :title="totals.profit.display"
            >
                {{ totals.profit.short }}
            </dd>
        </div>
    </dl>
</template>
