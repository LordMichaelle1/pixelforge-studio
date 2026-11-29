<script setup lang="ts">
import { CircleAlert, CircleCheck } from '@lucide/vue';
import { computed } from 'vue';
import type { ReconciliationView } from '@/services/report.service';

const props = defineProps<{ reconciliation: ReconciliationView }>();

const badgeClass = computed(() =>
    props.reconciliation.ok
        ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
        : 'bg-red-500/10 text-red-700 dark:text-red-300',
);
</script>

<template>
    <section class="grid gap-3 rounded-xl border bg-card p-4">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-medium">Provider cost vs Pixelforge usage</h2>
            <span
                v-if="reconciliation.available"
                class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium transition-colors"
                :class="badgeClass"
            >
                <CircleCheck v-if="reconciliation.ok" class="size-3.5" />
                <CircleAlert v-else class="size-3.5" />
                {{ reconciliation.message }}
            </span>
        </header>

        <p
            v-if="!reconciliation.available"
            class="text-sm text-muted-foreground"
        >
            {{ reconciliation.message }}
        </p>

        <p v-else class="text-xs text-muted-foreground">
            All users, from GET /v1/usage for this deployment's API key. A day
            matches only when the count, every token type and the exact cost are
            equal.
        </p>

        <div v-if="reconciliation.available" class="overflow-x-auto">
            <table class="w-full min-w-[40rem] text-sm tabular-nums">
                <thead class="text-left text-xs text-muted-foreground">
                    <tr class="border-b">
                        <th class="py-2 pr-4 font-medium">Day</th>
                        <th class="py-2 pr-4 text-right font-medium">Ours</th>
                        <th class="py-2 pr-4 text-right font-medium">
                            Pixelforge
                        </th>
                        <th class="py-2 pr-4 text-right font-medium">
                            Our cost
                        </th>
                        <th class="py-2 pr-4 text-right font-medium">
                            Pixelforge cost
                        </th>
                        <th class="py-2 font-medium">Match</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="day in reconciliation.days"
                        :key="day.date"
                        class="border-b last:border-b-0"
                        :class="{ 'bg-red-500/5': !day.matches }"
                        :title="day.tokens"
                    >
                        <td class="py-2 pr-4">{{ day.date }}</td>
                        <td class="py-2 pr-4 text-right">
                            {{ day.oursCount }}
                        </td>
                        <td class="py-2 pr-4 text-right">
                            {{ day.theirsCount }}
                        </td>
                        <td class="py-2 pr-4 text-right">{{ day.oursCost }}</td>
                        <td class="py-2 pr-4 text-right">
                            {{ day.theirsCost }}
                        </td>
                        <td class="py-2">
                            <CircleCheck
                                v-if="day.matches"
                                class="size-4 text-emerald-600"
                                aria-label="Matches"
                            />
                            <CircleAlert
                                v-else
                                class="size-4 text-red-600"
                                :aria-label="day.tokens"
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
