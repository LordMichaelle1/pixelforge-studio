<script setup lang="ts">
import { X } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

defineProps<{ error?: string }>();

const url = defineModel<string>({ required: true });

const emit = defineEmits<{ remove: [] }>();
</script>

<template>
    <div class="grid animate-fade-up gap-1">
        <div class="flex gap-2">
            <Input
                v-model="url"
                type="url"
                placeholder="https://example.com/style.png"
                :aria-invalid="Boolean(error)"
            />
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label="Remove reference image"
                @click="emit('remove')"
            >
                <X />
            </Button>
        </div>
        <InputError :message="error" />
    </div>
</template>
