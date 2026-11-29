<script setup lang="ts">
import type { ReportDayView, TotalsView } from '@/services/report.service';

defineProps<{
    days: ReportDayView[];
    total: TotalsView;
}>();
</script>

<template>
    <div class="overflow-x-auto rounded-xl border bg-card">
        <table class="w-full min-w-[46rem] text-sm">
            <thead
                class="border-b bg-muted/40 text-left text-xs text-muted-foreground"
            >
                <tr>
                    <th class="px-4 py-2 font-medium">Day (UTC) / user</th>
                    <th class="px-4 py-2 text-right font-medium">
                        Generations
                    </th>
                    <th class="px-4 py-2 text-right font-medium">
                        Credit spend
                    </th>
                    <th class="px-4 py-2 text-right font-medium">
                        Provider cost
                    </th>
                    <th class="px-4 py-2 text-right font-medium">Profit</th>
                </tr>
            </thead>
            <tbody
                v-for="day in days"
                :key="day.date"
                class="border-b last:border-b-0"
            >
                <tr>
                    <th
                        colspan="5"
                        class="bg-muted/20 px-4 py-2 text-left font-medium"
                    >
                        {{ day.label }}
                        <span
                            v-if="day.empty"
                            class="ml-2 font-normal text-muted-foreground"
                        >
                            Nothing billed
                        </span>
                    </th>
                </tr>
                <tr
                    v-for="row in day.rows"
                    :key="row.key"
                    class="tabular-nums transition-colors hover:bg-muted/30"
                    :class="{ 'font-medium': row.isTotal }"
                >
                    <td class="px-4 py-2" :class="{ 'pl-8': !row.isTotal }">
                        {{ row.label }}
                    </td>
                    <td class="px-4 py-2 text-right">{{ row.generations }}</td>
                    <td class="px-4 py-2 text-right">
                        {{ row.charge.display }}
                    </td>
                    <td class="px-4 py-2 text-right">{{ row.cost.display }}</td>
                    <td
                        class="px-4 py-2 text-right"
                        :class="{ 'text-red-600': row.profit.negative }"
                    >
                        {{ row.profit.display }}
                    </td>
                </tr>
            </tbody>
            <tfoot class="border-t-2 font-semibold tabular-nums">
                <tr>
                    <td class="px-4 py-3">Total</td>
                    <td class="px-4 py-3 text-right">
                        {{ total.generations }}
                    </td>
                    <td class="px-4 py-3 text-right">
                        {{ total.charge.display }}
                    </td>
                    <td class="px-4 py-3 text-right">
                        {{ total.cost.display }}
                    </td>
                    <td
                        class="px-4 py-3 text-right"
                        :class="{ 'text-red-600': total.profit.negative }"
                    >
                        {{ total.profit.display }}
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</template>
