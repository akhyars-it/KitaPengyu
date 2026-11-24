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
        class="mx-auto max-w-6xl px-4 pt-4 sm:px-6"
    >
        <div
            role="alert"
            class="flex items-start justify-between gap-3 rounded-2xl border border-rose-200/90 bg-rose-50/90 px-4 py-3.5 text-sm text-rose-800 shadow-2xs"
            data-testid="action-errors"
        >
            <div class="flex min-w-0 items-start gap-3">
                <svg
                    class="mt-0.5 h-[18px] w-[18px] shrink-0 text-rose-600"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    aria-hidden="true"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M12 9v3.75m0 3.75h.008v.008H12v-.008ZM21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"
                    />
                </svg>
                <ul class="space-y-1">
                    <li v-for="message in messages" :key="message">{{ message }}</li>
                </ul>
            </div>
            <button
                type="button"
                class="shrink-0 rounded-lg p-1 text-rose-600 transition hover:bg-rose-100 hover:text-rose-800"
                aria-label="Dismiss"
                @click="dismissed = true"
            >
                <svg
                    class="h-4 w-4"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    aria-hidden="true"
                >
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>
</template>
