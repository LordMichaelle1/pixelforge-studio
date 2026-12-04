<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { RotateCcw } from '@lucide/vue';
import { ref } from 'vue';
import GenerationImage from '@/components/generations/GenerationImage.vue';
import GenerationPreviewDialog from '@/components/generations/GenerationPreviewDialog.vue';
import StatusBadge from '@/components/generations/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import type { GenerationView } from '@/services/generation.service';

defineProps<{ generation: GenerationView }>();

const previewOpen = ref(false);
</script>

<template>
    <article
        class="flex flex-col gap-3 rounded-xl border bg-card p-3 shadow-xs transition-shadow hover:shadow-md"
    >
        <button
            v-if="generation.imageUrl"
            type="button"
            class="group cursor-zoom-in rounded-lg outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card"
            aria-label="View the full image"
            @click="previewOpen = true"
        >
            <GenerationImage
                :url="generation.imageUrl"
                :alt="generation.prompt"
                :live="generation.live"
                :failed="generation.failed"
                :note="generation.imageNote"
                zoomable
            />
        </button>
        <GenerationImage
            v-else
            :url="generation.imageUrl"
            :alt="generation.prompt"
            :live="generation.live"
            :failed="generation.failed"
            :note="generation.imageNote"
        />

        <div class="flex items-center justify-between gap-2">
            <StatusBadge
                :label="generation.statusLabel"
                :tone="generation.tone"
            />
            <time
                class="text-xs text-muted-foreground"
                :title="generation.createdAtTitle"
            >
                {{ generation.createdAt }}
            </time>
        </div>

        <p
            class="line-clamp-2 text-sm [overflow-wrap:anywhere]"
            :title="generation.prompt"
        >
            {{ generation.prompt }}
        </p>
        <p class="text-xs text-muted-foreground">{{ generation.meta }}</p>

        <p v-if="generation.statusHint" class="text-xs text-muted-foreground">
            {{ generation.statusHint }}
        </p>

        <div
            v-if="generation.failureMessage"
            class="grid gap-2 rounded-md bg-red-500/5 p-2 text-xs"
        >
            <p class="text-red-700 dark:text-red-300">
                {{ generation.failureMessage }}
            </p>
            <p class="text-muted-foreground">You were not charged.</p>
        </div>

        <dl class="mt-auto grid gap-1.5 border-t pt-3 text-sm">
            <div class="flex items-center justify-between gap-4">
                <dt class="text-muted-foreground">Estimated</dt>
                <dd class="text-muted-foreground tabular-nums">
                    {{ generation.estimateRange }}
                </dd>
            </div>
            <div class="flex items-center justify-between gap-4">
                <dt class="text-muted-foreground">
                    {{ generation.costLabel }}
                </dt>
                <Transition
                    mode="out-in"
                    enter-from-class="opacity-0 translate-y-1"
                    leave-to-class="opacity-0 -translate-y-1"
                    enter-active-class="transition-all duration-200"
                    leave-active-class="transition-all duration-150"
                >
                    <dd
                        :key="generation.costValue"
                        class="font-medium tabular-nums"
                        :title="generation.costExact"
                    >
                        {{ generation.costValue }}
                    </dd>
                </Transition>
            </div>
        </dl>

        <Button v-if="generation.retryUrl" variant="outline" size="sm" as-child>
            <Link :href="generation.retryUrl">
                <RotateCcw />
                Try again
            </Link>
        </Button>

        <GenerationPreviewDialog
            v-if="generation.imageUrl"
            v-model:open="previewOpen"
            :generation="generation"
        />
    </article>
</template>
