<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    status:
        | 'unpaid'
        | 'pending_verification'
        | 'paid'
        | 'not_included'
        | 'held'
        | 'refunded'
        | 'forfeited'
        | 'pending'
        | string;
}>();

const label = computed(() => {
    if (props.status === 'pending_verification') {
        return 'Pending Verification';
    }

    if (props.status === 'not_included') {
        return 'Not included';
    }

    if (props.status === 'unpaid') {
        return 'Unpaid';
    }

    return props.status.replaceAll('_', ' ');
});

const classes = computed(() => {
    if (['paid', 'held', 'refunded'].includes(props.status)) {
        return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20';
    }

    if (props.status === 'pending_verification') {
        return 'bg-sky-50 text-sky-700 ring-sky-600/20';
    }

    if (props.status === 'not_included') {
        return 'bg-stone-100 text-stone-500 ring-stone-200';
    }

    if (['unpaid', 'forfeited'].includes(props.status)) {
        return 'bg-rose-50 text-rose-700 ring-rose-600/20';
    }

    return 'bg-amber-50 text-amber-700 ring-amber-600/20';
});

const dotClasses = computed(() => {
    if (['paid', 'held', 'refunded'].includes(props.status)) {
        return 'bg-emerald-600';
    }

    if (props.status === 'pending_verification') {
        return 'bg-sky-600';
    }

    if (props.status === 'not_included') {
        return 'bg-stone-400';
    }

    if (['unpaid', 'forfeited'].includes(props.status)) {
        return 'bg-rose-600';
    }

    return 'bg-amber-500';
});
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold capitalize ring-1 ring-inset"
        :class="classes"
    >
        <span class="h-1.5 w-1.5 rounded-full" :class="dotClasses" aria-hidden="true" />
        {{ label }}
    </span>
</template>
