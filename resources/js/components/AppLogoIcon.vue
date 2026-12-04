<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        aria-hidden="true"
        :class="className"
        v-bind="$attrs"
    >
        <path
            fill="currentColor"
            d="M10.7 1.7h2.6v2.6h-2.6zM19.7 1.7h2.6v2.6h-2.6zM10.7 4.7h2.6v2.6h-2.6zM7.7 7.7h2.6v2.6h-2.6zM10.7 7.7h2.6v2.6h-2.6zM13.7 7.7h2.6v2.6h-2.6zM1.7 10.7h2.6v2.6h-2.6zM4.7 10.7h2.6v2.6h-2.6zM7.7 10.7h2.6v2.6h-2.6zM10.7 10.7h2.6v2.6h-2.6zM13.7 10.7h2.6v2.6h-2.6zM16.7 10.7h2.6v2.6h-2.6zM19.7 10.7h2.6v2.6h-2.6zM7.7 13.7h2.6v2.6h-2.6zM10.7 13.7h2.6v2.6h-2.6zM13.7 13.7h2.6v2.6h-2.6zM10.7 16.7h2.6v2.6h-2.6zM10.7 19.7h2.6v2.6h-2.6z"
        />
    </svg>
</template>
