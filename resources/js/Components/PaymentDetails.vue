<script setup lang="ts">
import { computed, ref } from 'vue';
import Modal from '@/Components/Modal.vue';

const props = withDefaults(
    defineProps<{
        instructions?: string | null;
        qrUrl?: string | null;
        collapsible?: boolean;
        initiallyOpen?: boolean;
    }>(),
    {
        instructions: null,
        qrUrl: null,
        collapsible: false,
        initiallyOpen: false,
    },
);

const open = ref(props.initiallyOpen);
const enlarging = ref(false);

const hasContent = computed(
    () =>
        (props.instructions !== null && props.instructions.trim() !== '') ||
        (props.qrUrl !== null && props.qrUrl !== ''),
);

const downloadUrl = computed(() =>
    props.qrUrl ? `${props.qrUrl}${props.qrUrl.includes('?') ? '&' : '?'}download=1` : null,
);
</script>

<template>
    <div v-if="hasContent">
        <button
            v-if="collapsible"
            type="button"
            class="inline-flex items-center gap-1.5 text-sm font-semibold text-[#14532D] transition hover:text-[#166534]"
            @click="open = !open"
        >
            <svg
                class="h-4 w-4 transition"
                :class="{ 'rotate-90': open }"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                aria-hidden="true"
            >
                <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
            </svg>
            {{ open ? 'Hide payment details & QR' : 'View payment details & QR' }}
        </button>

        <div
            v-show="!collapsible || open"
            class="rounded-xl border border-emerald-200/70 bg-emerald-50/40 p-4"
            :class="{ 'mt-3': collapsible }"
        >
            <p class="text-xs font-semibold uppercase tracking-wide text-emerald-800">
                Payment details
            </p>

            <p
                v-if="instructions && instructions.trim() !== ''"
                class="mt-2 whitespace-pre-line text-sm text-[#1C1917]"
            >
                {{ instructions }}
            </p>
            <p v-else class="mt-2 text-sm text-stone-500">
                No written instructions — scan the QR below.
            </p>

            <div v-if="qrUrl" class="mt-4 flex flex-wrap items-end gap-3">
                <button
                    type="button"
                    class="inline-block rounded-xl border border-stone-200 bg-white p-3 text-left transition hover:border-[#14532D]/40"
                    @click="enlarging = true"
                >
                    <img
                        :src="qrUrl"
                        alt="House payment QR code"
                        class="h-28 w-28 object-contain"
                    />
                </button>
                <a
                    v-if="downloadUrl"
                    :href="downloadUrl"
                    download="payment-qr.png"
                    class="inline-flex items-center rounded-lg border border-stone-200 bg-white px-3 py-1.5 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                >
                    Download QR
                </a>
            </div>
        </div>

        <Modal :show="enlarging" max-width="sm" @close="enlarging = false">
            <div class="p-6 text-center">
                <h3 class="font-display text-lg font-bold tracking-tight text-[#1C1917]">
                    Payment QR
                </h3>
                <img
                    v-if="qrUrl"
                    :src="qrUrl"
                    alt="House payment QR code enlarged"
                    class="mx-auto mt-4 max-h-80 w-auto rounded-xl border border-stone-200 bg-white p-3"
                />
                <div class="mt-5 flex justify-center gap-2">
                    <a
                        v-if="downloadUrl"
                        :href="downloadUrl"
                        download="payment-qr.png"
                        class="inline-flex items-center rounded-lg border border-stone-200 bg-white px-3 py-1.5 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                    >
                        Download QR
                    </a>
                    <button
                        type="button"
                        class="inline-flex items-center rounded-lg border border-stone-200 bg-white px-3 py-1.5 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                        @click="enlarging = false"
                    >
                        Close
                    </button>
                </div>
            </div>
        </Modal>
    </div>
</template>
