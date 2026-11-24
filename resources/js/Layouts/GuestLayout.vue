<script setup lang="ts">
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
</script>

<template>
    <div class="relative flex min-h-screen flex-col items-center justify-center bg-[#FAF9F6] px-4 py-10">
        <div
            class="pointer-events-none absolute inset-0 opacity-70"
            style="
                background-image:
                    radial-gradient(circle at 1px 1px, rgba(120, 113, 108, 0.18) 1px, transparent 0),
                    radial-gradient(ellipse 55% 45% at 50% 42%, rgba(250, 249, 246, 0) 35%, #faf9f6 100%);
                background-size:
                    18px 18px,
                    100% 100%;
            "
            aria-hidden="true"
        />

        <div class="relative z-10 w-full max-w-[420px]">
            <div class="mb-7 flex justify-center">
                <ApplicationLogo />
            </div>

            <div
                class="w-full rounded-2xl border border-stone-200/90 bg-white p-7 shadow-[0_16px_40px_rgba(28,25,23,0.06)] sm:p-8"
            >
                <slot />
            </div>

            <div v-if="$slots.footer" class="mt-6 text-center text-sm text-[#57534E]">
                <slot name="footer" />
            </div>
        </div>
    </div>
</template>
