<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    category: string;
}>();

const tone = computed(() => {
    const value = props.category.toLowerCase();

    if (value.includes('rent') || value.includes('house')) {
        return {
            wrap: 'bg-emerald-50 text-emerald-700',
            kind: 'house' as const,
        };
    }

    if (
        value.includes('wifi') ||
        value.includes('internet') ||
        value.includes('fibre') ||
        value.includes('fiber') ||
        value.includes('time')
    ) {
        return {
            wrap: 'bg-sky-50 text-sky-700',
            kind: 'wifi' as const,
        };
    }

    if (
        value.includes('electric') ||
        value.includes('tnb') ||
        value.includes('power') ||
        value.includes('utility')
    ) {
        return {
            wrap: 'bg-amber-50 text-amber-700',
            kind: 'bolt' as const,
        };
    }

    if (value.includes('water') || value.includes('air')) {
        return {
            wrap: 'bg-cyan-50 text-cyan-700',
            kind: 'droplet' as const,
        };
    }

    if (value.includes('park') || value.includes('car')) {
        return {
            wrap: 'bg-stone-100 text-stone-600',
            kind: 'car' as const,
        };
    }

    return {
        wrap: 'bg-stone-100 text-stone-600',
        kind: 'tag' as const,
    };
});
</script>

<template>
    <span
        class="inline-flex h-[38px] w-[38px] shrink-0 items-center justify-center rounded-xl"
        :class="tone.wrap"
        aria-hidden="true"
    >
        <svg v-if="tone.kind === 'house'" class="h-4.5 w-4.5 h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5Z" />
        </svg>
        <svg v-else-if="tone.kind === 'wifi'" class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8.29 14.71a5 5 0 0 1 7.42 0M5.64 12.05a9 9 0 0 1 12.72 0M3 9.4a13 13 0 0 1 18 0M12 18h.01" />
        </svg>
        <svg v-else-if="tone.kind === 'bolt'" class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M13 2 4 14h7l-1 8 9-12h-7l1-8Z" />
        </svg>
        <svg v-else-if="tone.kind === 'droplet'" class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3s6 6.2 6 10.2A6 6 0 1 1 6 13.2C6 9.2 12 3 12 3Z" />
        </svg>
        <svg v-else-if="tone.kind === 'car'" class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.5 5.2 8.6A2 2 0 0 1 7 7.5h10a2 2 0 0 1 1.8 1.1L21 13.5M5 17.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Zm14 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM3.5 14.5h17" />
        </svg>
        <svg v-else class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M20.6 13.4 12.7 21.3a1 1 0 0 1-1.4 0l-8.2-8.2a2 2 0 0 1 0-2.8L11.7 1.7a1 1 0 0 1 .7-.3H19a2 2 0 0 1 2 2v6.6a1 1 0 0 1-.3.7ZM16 7h.01" />
        </svg>
    </span>
</template>
