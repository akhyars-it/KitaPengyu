<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps<{
    href: string;
    active?: boolean;
}>();

const classes = computed(() =>
    props.active
        ? 'inline-flex items-center rounded-xl bg-white px-3.5 py-2 text-sm font-semibold text-[#1C1917] shadow-sm ring-1 ring-stone-200/80'
        : 'inline-flex items-center rounded-xl px-3.5 py-2 text-sm font-medium text-stone-500 transition hover:bg-stone-200/40 hover:text-[#1C1917]',
);
</script>

<template>
    <Link :href="href" :class="classes">
        <slot />
    </Link>
</template>
