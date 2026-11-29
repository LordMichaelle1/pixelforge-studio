<script setup lang="ts">
import { ImagePlus } from '@lucide/vue';
import { computed } from 'vue';
import ReferenceImageField from '@/components/generations/ReferenceImageField.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    canAdd: boolean;
    max: number;
    errors: Partial<Record<string, string>>;
}>();

const urls = defineModel<string[]>({ required: true });

const emit = defineEmits<{
    add: [];
    remove: [index: number];
}>();

const rows = computed(() =>
    urls.value.map((_, index) => ({
        index,
        error: props.errors[`reference_images.${index}`],
    })),
);
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-center justify-between">
            <span class="text-sm font-medium">Reference images</span>
            <span class="text-xs text-muted-foreground">
                Optional, up to {{ max }}. Each adds 765 image tokens.
            </span>
        </div>

        <ReferenceImageField
            v-for="row in rows"
            :key="row.index"
            v-model="urls[row.index]"
            :error="row.error"
            @remove="emit('remove', row.index)"
        />

        <Button
            v-if="canAdd"
            type="button"
            variant="outline"
            size="sm"
            class="w-fit"
            @click="emit('add')"
        >
            <ImagePlus />
            Add a reference image
        </Button>
    </div>
</template>
