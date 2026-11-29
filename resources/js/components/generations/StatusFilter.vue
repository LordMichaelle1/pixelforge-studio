<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { FilterLink } from '@/composables/useHistoryFilters';

defineProps<{ links: FilterLink[] }>();
</script>

<template>
    <nav
        aria-label="Filter by status"
        class="inline-flex rounded-lg bg-muted p-1"
    >
        <Link
            v-for="link in links"
            :key="link.value"
            :href="link.href"
            preserve-scroll
            :aria-current="link.active ? 'page' : undefined"
            class="rounded-md px-3 py-1.5 text-sm font-medium text-muted-foreground transition-all duration-200 hover:text-foreground aria-[current=page]:bg-background aria-[current=page]:text-foreground aria-[current=page]:shadow-sm"
        >
            {{ link.label }}
        </Link>
    </nav>
</template>
