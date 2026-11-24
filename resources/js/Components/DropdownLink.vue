<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    href: string;
}>();
</script>

<template>
    <Link
        :href="href"
        class="block w-full rounded-lg px-3 py-2 text-start text-sm font-medium text-[#1C1917] transition-colors hover:bg-stone-100/80 focus:bg-stone-100/80 focus:outline-none"
    >
        <slot />
    </Link>
</template>
