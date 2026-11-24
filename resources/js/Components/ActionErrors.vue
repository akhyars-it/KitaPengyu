<script setup lang="ts">
import { actionErrors } from '@/lib/actionErrors';
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const page = usePage();
const dismissed = ref(false);

const messages = computed(() =>
    actionErrors(page.props.errors as Record<string, string> | undefined),
);

// A new response with errors re-opens the banner.
watch(
    () => page.props.errors,
    () => {
        dismissed.value = false;
    },
);
</script>

<template>
    <div
        v-if="messages.length > 0 && !dismissed"
        role="alert"
        class="mx-auto mt-4 flex max-w-7xl items-start justify-between gap-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 sm:px-6 lg:px-8"
        data-testid="action-errors"
    >
        <ul class="space-y-1">
            <li v-for="message in messages" :key="message">{{ message }}</li>
        </ul>
        <button
            type="button"
            class="shrink-0 font-semibold text-rose-700 hover:text-rose-900"
            aria-label="Dismiss"
            @click="dismissed = true"
        >
            ✕
        </button>
    </div>
</template>
