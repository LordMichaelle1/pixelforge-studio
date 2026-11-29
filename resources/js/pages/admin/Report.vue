<script setup lang="ts">
import { Deferred, Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import ReconciliationPanel from '@/components/admin/ReconciliationPanel.vue';
import ReportFilterBar from '@/components/admin/ReportFilterBar.vue';
import ReportSummary from '@/components/admin/ReportSummary.vue';
import ReportTable from '@/components/admin/ReportTable.vue';
import { useReportFilters } from '@/composables/useReportFilters';
import { report as reportRoute } from '@/routes/admin';
import {
    toReconciliationView,
    toReportDays,
    toTotalsView,
} from '@/services/report.service';
import type {
    ProfitReportData,
    Reconciliation,
    ReportFilters,
    ReportUser,
} from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Admin report', href: reportRoute() }] },
});

const props = defineProps<{
    filters: ReportFilters;
    users: ReportUser[];
    report: ProfitReportData;
    reconciliation?: Reconciliation;
}>();

const { filters, applying, apply } = useReportFilters(props.filters);
const page = usePage();
const errors = computed(
    () => page.props.errors as Partial<Record<string, string>>,
);

const totals = computed(() => toTotalsView(props.report.total));
const days = computed(() => toReportDays(props.report));
const reconciliationView = computed(() =>
    props.reconciliation ? toReconciliationView(props.reconciliation) : null,
);
</script>

<template>
    <Head title="Admin report" />

    <div class="mx-auto grid w-full max-w-6xl gap-6 p-4 md:p-6">
        <Heading
            title="Admin report"
            description="What users were charged, what Pixelforge charged us, and the profit, per UTC billing day."
        />

        <ReportFilterBar
            v-model="filters"
            :users="users"
            :applying="applying"
            :errors="errors"
            @apply="apply"
        />

        <ReportSummary :totals="totals" />

        <Deferred data="reconciliation">
            <template #fallback>
                <div
                    class="grid gap-3 rounded-xl border bg-card p-4"
                    aria-hidden="true"
                >
                    <div class="h-5 w-64 shimmer rounded" />
                    <div class="h-24 w-full shimmer rounded-md" />
                </div>
            </template>
            <ReconciliationPanel
                v-if="reconciliationView"
                :reconciliation="reconciliationView"
            />
        </Deferred>

        <ReportTable :days="days" :total="totals" />
    </div>
</template>
