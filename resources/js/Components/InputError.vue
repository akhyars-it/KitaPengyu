<script setup lang="ts">
defineProps<{
    message?: string;
}>();
</script>

<template>
    <div v-show="message">
        <p class="mt-1.5 text-xs text-rose-600">
            {{ message }}
        </p>
    </div>
</template>
