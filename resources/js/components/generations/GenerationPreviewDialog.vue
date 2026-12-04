<script setup lang="ts">
import { ExternalLink } from '@lucide/vue';
import { ref, watch } from 'vue';
import StatusBadge from '@/components/generations/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import type { GenerationView } from '@/services/generation.service';

const props = defineProps<{ generation: GenerationView }>();

const open = defineModel<boolean>('open', { required: true });

const loaded = ref(false);

watch(
    () => props.generation.imageUrl,
    () => {
        loaded.value = false;
    },
);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="gap-0 overflow-hidden p-0 sm:max-w-3xl"
            @open-auto-focus.prevent
        >
            <div
                class="relative grid min-h-64 place-items-center bg-muted"
                :class="{ shimmer: !loaded }"
            >
                <img
                    v-if="generation.imageUrl"
                    :src="generation.imageUrl"
                    :alt="generation.prompt"
                    class="max-h-[65vh] w-auto max-w-full object-contain"
                    :class="loaded ? 'animate-image-in' : 'opacity-0'"
                    @load="loaded = true"
                />
            </div>

            <div class="grid min-w-0 gap-4 p-5">
                <div class="grid min-w-0 gap-1.5">
                    <div class="flex items-center gap-2">
                        <StatusBadge
                            :label="generation.statusLabel"
                            :tone="generation.tone"
                        />
                        <span class="text-xs text-muted-foreground">
                            {{ generation.meta }}
                        </span>
                    </div>
                    <DialogTitle class="sr-only">Generated image</DialogTitle>
                    <DialogDescription
                        class="max-h-28 overflow-y-auto text-sm [overflow-wrap:anywhere] text-foreground select-text"
                    >
                        {{ generation.prompt }}
                    </DialogDescription>
                </div>

                <dl class="grid gap-1.5 border-t pt-3 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Estimated</dt>
                        <dd class="tabular-nums">
                            {{ generation.estimateRange }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 font-medium">
                        <dt>{{ generation.costLabel }}</dt>
                        <dd class="tabular-nums" :title="generation.costExact">
                            {{ generation.costValue }}
                        </dd>
                    </div>
                </dl>

                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-t pt-3"
                >
                    <p class="text-xs text-muted-foreground">
                        Pixelforge keeps images for 24 hours.
                    </p>
                    <Button
                        v-if="generation.imageUrl"
                        as-child
                        variant="outline"
                        size="sm"
                        class="transition-transform active:scale-[0.98]"
                    >
                        <a
                            :href="generation.imageUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <ExternalLink />
                            Open full size
                        </a>
                    </Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
