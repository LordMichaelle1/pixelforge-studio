<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { CreditCard } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { useBuyCredits } from '@/composables/useBuyCredits';

// Attributes such as class go to the button, not the menu wrapper.
defineOptions({ inheritAttrs: false });

withDefaults(defineProps<{ label?: string }>(), { label: 'Buy credits' });

const page = usePage();
const packs = computed(() => page.props.billing?.credit_packs ?? []);
const { buying, buy } = useBuyCredits();
const isBuying = computed(() => buying.value !== null);
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button variant="outline" :disabled="isBuying" v-bind="$attrs">
                <Spinner v-if="isBuying" />
                <CreditCard v-else />
                {{ label }}
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-56">
            <DropdownMenuLabel>
                Add credits
                <span class="block text-xs font-normal text-muted-foreground">
                    Demo only, no payment is taken.
                </span>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuItem
                v-for="pack in packs"
                :key="pack.value"
                class="justify-between"
                @select="buy(pack.value)"
            >
                {{ pack.label }}
                <Spinner v-if="buying === pack.value" />
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
