<script setup lang="ts">
import { Filter } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { computed } from 'vue';
import type { ReportUser } from '@/types';

const props = defineProps<{
    users: ReportUser[];
    applying: boolean;
    errors: Partial<Record<string, string>>;
}>();

const filters = defineModel<{ from: string; to: string; user: string }>({
    required: true,
});

const emit = defineEmits<{ apply: [] }>();

const userOptions = computed(() =>
    props.users.map((user) => ({ value: String(user.id), label: user.email })),
);
const error = computed(
    () => props.errors.from ?? props.errors.to ?? props.errors.user,
);
</script>

<template>
    <form
        class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4"
        @submit.prevent="emit('apply')"
    >
        <div class="grid gap-1.5">
            <Label for="from">From (UTC)</Label>
            <Input id="from" v-model="filters.from" type="date" class="w-40" />
        </div>
        <div class="grid gap-1.5">
            <Label for="to">To (UTC)</Label>
            <Input id="to" v-model="filters.to" type="date" class="w-40" />
        </div>
        <div class="grid gap-1.5">
            <Label for="user">User</Label>
            <select
                id="user"
                v-model="filters.user"
                class="h-9 w-64 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
            >
                <option value="">All users</option>
                <option
                    v-for="option in userOptions"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
        </div>
        <Button
            type="submit"
            :disabled="applying"
            class="transition-transform active:scale-[0.98]"
        >
            <Spinner v-if="applying" />
            <Filter v-else />
            Apply
        </Button>
        <InputError class="basis-full" :message="error" />
    </form>
</template>
