<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

withDefaults(
    defineProps<{
        asLink?: boolean;
        showWordmark?: boolean;
        size?: 'sm' | 'md';
    }>(),
    {
        asLink: true,
        showWordmark: true,
        size: 'md',
    },
);
</script>

<template>
    <component
        :is="asLink ? Link : 'div'"
        v-bind="asLink ? { href: '/' } : {}"
        class="inline-flex items-center gap-2.5"
    >
        <span
            class="inline-flex items-center justify-center rounded-xl bg-[#14532D] text-white shadow-sm"
            :class="size === 'sm' ? 'h-8 w-8' : 'h-9 w-9'"
            aria-hidden="true"
        >
            <svg
                :class="size === 'sm' ? 'h-4 w-4' : 'h-5 w-5'"
                viewBox="0 0 24 24"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <path
                    d="M4.5 10.5 12 4l7.5 6.5V20a1 1 0 0 1-1 1h-4.25v-5.25h-4.5V21H5.5a1 1 0 0 1-1-1v-9.5Z"
                    stroke="currentColor"
                    stroke-width="1.75"
                    stroke-linejoin="round"
                />
                <path
                    d="M9.25 11.75h5.5M9.25 14.25h3.25"
                    stroke="currentColor"
                    stroke-width="1.75"
                    stroke-linecap="round"
                />
            </svg>
        </span>
        <span
            v-if="showWordmark"
            class="font-display text-xl font-bold tracking-tight text-[#1C1917]"
        >
            Rumah
        </span>
    </component>
</template>
