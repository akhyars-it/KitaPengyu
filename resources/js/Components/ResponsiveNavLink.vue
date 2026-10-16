<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps<{
    href: string;
    active?: boolean;
}>();

const classes = computed(() =>
    props.active
        ? 'block w-full rounded-xl bg-slate-900 px-4 py-3 text-start text-base font-semibold text-white'
        : 'block w-full rounded-xl px-4 py-3 text-start text-base font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900',
);
</script>

<template>
    <Link :href="href" :class="classes">
        <slot />
    </Link>
</template>
