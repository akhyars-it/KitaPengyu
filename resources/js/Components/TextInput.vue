<script setup lang="ts">
import { onMounted, ref } from 'vue';

const model = defineModel<string>({ required: true });

const input = ref<HTMLInputElement | null>(null);

onMounted(() => {
    if (input.value?.hasAttribute('autofocus')) {
        input.value?.focus();
    }
});

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <input
        class="h-11 w-full rounded-xl border-stone-300 bg-white text-sm text-[#1C1917] placeholder:text-stone-400 shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
        v-model="model"
        ref="input"
    />
</template>
