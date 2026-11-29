<script setup lang="ts">
import { ImageOff, TriangleAlert } from '@lucide/vue';
import { ref } from 'vue';

defineProps<{
    url: string | null;
    alt: string;
    live: boolean;
    failed: boolean;
    note: string | null;
}>();

const loaded = ref(false);
</script>

<template>
    <div class="relative aspect-[4/3] overflow-hidden rounded-lg bg-muted">
        <div v-if="live" class="absolute inset-0 shimmer" />

        <img
            v-if="url"
            :src="url"
            :alt="alt"
            loading="lazy"
            class="absolute inset-0 size-full object-cover"
            :class="loaded ? 'animate-image-in' : 'opacity-0'"
            @load="loaded = true"
        />

        <div
            v-else-if="failed || note"
            class="absolute inset-0 flex flex-col items-center justify-center gap-2 p-4 text-center text-xs text-muted-foreground"
        >
            <TriangleAlert v-if="failed" class="size-5" />
            <ImageOff v-else class="size-5" />
            <span v-if="note">{{ note }}</span>
        </div>
    </div>
</template>
