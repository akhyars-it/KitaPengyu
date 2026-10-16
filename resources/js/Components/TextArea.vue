<script setup lang="ts">
const model = defineModel<string | null>({ default: '' });
</script>

<template>
    <textarea
        class="rounded-2xl border-slate-200 shadow-sm focus:border-slate-900 focus:ring-slate-900"
        v-model="model"
        rows="4"
    />
</template>
