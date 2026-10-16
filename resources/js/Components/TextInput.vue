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
        class="h-11 rounded-2xl border-slate-200 shadow-sm focus:border-slate-900 focus:ring-slate-900"
        v-model="model"
        ref="input"
    />
</template>
