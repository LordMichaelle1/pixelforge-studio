<script setup lang="ts">
import { Deferred, Head, Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, ImagePlus } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import GenerationCard from '@/components/generations/GenerationCard.vue';
import GenerationCardSkeleton from '@/components/generations/GenerationCardSkeleton.vue';
import StatusFilter from '@/components/generations/StatusFilter.vue';
import { Button } from '@/components/ui/button';
import { useHistoryFilters } from '@/composables/useHistoryFilters';
import { useLiveGenerations } from '@/composables/useLiveGenerations';
import { create, index } from '@/routes/generations';
import type { Generation, HistoryFilter, Paginated } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'History', href: index() }] },
});

const props = defineProps<{
    filter: HistoryFilter;
    filters: HistoryFilter[];
    generations?: Paginated<Generation>;
}>();

const { views } = useLiveGenerations(() => props.generations?.data);
const { links, emptyMessage } = useHistoryFilters(
    () => props.filters,
    () => props.filter,
);

const isEmpty = computed(() => views.value.length === 0);
const page = computed(() => props.generations?.meta);
const pageLabel = computed(() =>
    page.value
        ? `Page ${page.value.current_page} of ${page.value.last_page}`
        : '',
);
const hasPages = computed(() => (page.value?.last_page ?? 1) > 1);
const previousUrl = computed(() => props.generations?.links.prev ?? null);
const nextUrl = computed(() => props.generations?.links.next ?? null);
</script>

<template>
    <Head title="History" />

    <div class="mx-auto grid w-full max-w-6xl gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <Heading
                title="History"
                description="Every generation, its estimate and what it actually cost."
            />
            <Button as-child class="transition-transform active:scale-[0.98]">
                <Link :href="create()"><ImagePlus /> New generation</Link>
            </Button>
        </div>

        <StatusFilter :links="links" />

        <Deferred data="generations">
            <template #fallback>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <GenerationCardSkeleton v-for="n in 6" :key="n" />
                </div>
            </template>

            <div
                v-if="isEmpty"
                class="grid place-items-center gap-3 rounded-xl border border-dashed p-12 text-center"
            >
                <p class="text-muted-foreground">{{ emptyMessage }}</p>
                <Button as-child variant="outline">
                    <Link :href="create()">Generate your first image</Link>
                </Button>
            </div>

            <TransitionGroup
                v-else
                tag="div"
                class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
                enter-from-class="opacity-0 translate-y-2"
                enter-active-class="transition-all duration-300"
                move-class="transition-transform duration-300"
            >
                <GenerationCard
                    v-for="view in views"
                    :key="view.uuid"
                    :generation="view"
                />
            </TransitionGroup>

            <nav
                v-if="hasPages"
                class="flex items-center justify-between"
                aria-label="Pages"
            >
                <Button v-if="previousUrl" variant="outline" size="sm" as-child>
                    <Link :href="previousUrl" preserve-scroll
                        ><ChevronLeft /> Newer</Link
                    >
                </Button>
                <Button v-else variant="outline" size="sm" disabled
                    ><ChevronLeft /> Newer</Button
                >
                <span class="text-sm text-muted-foreground">{{
                    pageLabel
                }}</span>
                <Button v-if="nextUrl" variant="outline" size="sm" as-child>
                    <Link :href="nextUrl" preserve-scroll
                        >Older <ChevronRight
                    /></Link>
                </Button>
                <Button v-else variant="outline" size="sm" disabled
                    >Older <ChevronRight
                /></Button>
            </nav>
        </Deferred>
    </div>
</template>
