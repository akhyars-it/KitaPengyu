<script setup lang="ts">
withDefaults(
    defineProps<{
        type?: 'button' | 'submit' | 'reset';
    }>(),
    {
        type: 'button',
    },
);
</script>

<template>
    <button
        :type="type"
        class="inline-flex h-11 items-center justify-center rounded-xl border border-stone-300 bg-white px-4 text-sm font-semibold text-[#1C1917] shadow-sm transition-all hover:bg-stone-50 focus:outline-none focus:ring-2 focus:ring-[#14532D]/20 focus:ring-offset-2 disabled:opacity-40"
    >
        <slot />
    </button>
</template>
