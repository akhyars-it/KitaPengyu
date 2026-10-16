<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    status: 'unpaid' | 'pending_verification' | 'paid' | string;
}>();

const label = computed(() => {
    if (props.status === 'pending_verification') {
        return 'Pending Verification';
    }

    return props.status.replaceAll('_', ' ');
});

const classes = computed(() => {
    if (props.status === 'paid') {
        return 'bg-emerald-50 text-emerald-700 ring-emerald-200';
    }

    if (props.status === 'pending_verification') {
        return 'bg-amber-50 text-amber-700 ring-amber-200';
    }

    return 'bg-rose-50 text-rose-700 ring-rose-200';
});
</script>

<template>
    <span
        class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold capitalize ring-1"
        :class="classes"
    >
        {{ label }}
    </span>
</template>
