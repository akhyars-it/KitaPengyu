<script setup lang="ts">
withDefaults(
    defineProps<{
        rows?: number | string;
    }>(),
    {
        rows: 4,
    },
);

const model = defineModel<string | null>({ default: '' });
</script>

<template>
    <textarea
        class="w-full rounded-xl border-stone-300 bg-white text-sm text-[#1C1917] placeholder:text-stone-400 shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
        :rows="Number(rows)"
        v-model="model"
    />
</template>
