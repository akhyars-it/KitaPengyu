<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps<{
    href: string;
    active?: boolean;
}>();

const classes = computed(() =>
    props.active
        ? 'block w-full rounded-xl bg-white px-4 py-3 text-start text-base font-semibold text-[#1C1917] shadow-sm ring-1 ring-stone-200/80'
        : 'block w-full rounded-xl px-4 py-3 text-start text-base font-medium text-stone-600 transition hover:bg-stone-200/40 hover:text-[#1C1917]',
);
</script>

<template>
    <Link :href="href" :class="classes">
        <slot />
    </Link>
</template>
