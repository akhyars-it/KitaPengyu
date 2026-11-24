<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextArea from '@/Components/TextArea.vue';
import TextInput from '@/Components/TextInput.vue';
import { useAction } from '@/lib/useAction';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const action = useAction();

const props = defineProps<{
    houseSettings: {
        name: string;
        address: string | null;
        description: string | null;
        rental_due_date: string | null;
        number_of_rooms: number | null;
        payment_instructions: string | null;
        house_code: string;
        house_code_enabled: boolean;
    };
}>();

const copied = ref(false);
const isEditing = ref(false);

const form = useForm({
    name: props.houseSettings.name,
    address: props.houseSettings.address ?? '',
    description: props.houseSettings.description ?? '',
    rental_due_date: props.houseSettings.rental_due_date ?? '',
    number_of_rooms: props.houseSettings.number_of_rooms
        ? String(props.houseSettings.number_of_rooms)
        : '',
    payment_instructions: props.houseSettings.payment_instructions ?? '',
});

const copyCode = async () => {
    await navigator.clipboard.writeText(props.houseSettings.house_code);
    copied.value = true;
    setTimeout(() => {
        copied.value = false;
    }, 1500);
};

const cancelEdit = () => {
    form.defaults({
        name: props.houseSettings.name,
        address: props.houseSettings.address ?? '',
        description: props.houseSettings.description ?? '',
        rental_due_date: props.houseSettings.rental_due_date ?? '',
        number_of_rooms: props.houseSettings.number_of_rooms
            ? String(props.houseSettings.number_of_rooms)
            : '',
        payment_instructions: props.houseSettings.payment_instructions ?? '',
    });
    form.reset();
    isEditing.value = false;
};
</script>

<template>
    <Head title="House settings" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-3xl px-4 pt-8 pb-14 sm:px-6">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-500">
                House configuration
            </p>
            <h1 class="mt-1.5 font-display text-2xl font-extrabold tracking-tight text-[#1C1917] sm:text-3xl">
                House settings
            </h1>

            <section
                class="mt-6 rounded-2xl border border-stone-200 bg-white p-6 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                                House invite code
                            </h2>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset"
                                :class="
                                    houseSettings.house_code_enabled
                                        ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20'
                                        : 'bg-stone-100 text-stone-600 ring-stone-200'
                                "
                            >
                                <span
                                    class="h-1.5 w-1.5 rounded-full"
                                    :class="
                                        houseSettings.house_code_enabled
                                            ? 'bg-emerald-600'
                                            : 'bg-stone-400'
                                    "
                                    aria-hidden="true"
                                />
                                {{ houseSettings.house_code_enabled ? 'Active' : 'Disabled' }}
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-[#57534E]">
                            Share this code so housemates can join your house ledger.
                        </p>
                    </div>
                </div>

                <div
                    class="mt-5 flex flex-col justify-between gap-4 rounded-xl border border-stone-200/80 bg-stone-50/80 p-4 sm:flex-row sm:items-center"
                >
                    <p
                        class="select-all font-mono text-2xl font-bold tracking-[0.14em] text-[#1C1917]"
                    >
                        {{ houseSettings.house_code }}
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#14532D] px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-[#166534]"
                            @click="copyCode"
                        >
                            <svg
                                v-if="!copied"
                                class="h-3.5 w-3.5"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                aria-hidden="true"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M8 8V6a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2M6 20h8a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2Z"
                                />
                            </svg>
                            {{ copied ? 'Copied!' : 'Copy code' }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 py-2 text-xs font-medium text-stone-700 transition hover:bg-stone-50 disabled:opacity-50"
                            :disabled="action.processing.value"
                            @click="
                                action.run('post', route('house.code.regenerate'), {
                                    confirm:
                                        'Generate a new house code? The current code will stop working.',
                                })
                            "
                        >
                            <svg
                                class="h-3.5 w-3.5"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                aria-hidden="true"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182"
                                />
                            </svg>
                            Regenerate
                        </button>
                        <button
                            v-if="houseSettings.house_code_enabled"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-white px-3.5 py-2 text-xs font-medium text-rose-600 transition hover:bg-rose-50 disabled:opacity-50"
                            :disabled="action.processing.value"
                            @click="action.run('post', route('house.code.disable'))"
                        >
                            Disable
                        </button>
                        <button
                            v-else
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-white px-3.5 py-2 text-xs font-medium text-emerald-700 transition hover:bg-emerald-50 disabled:opacity-50"
                            :disabled="action.processing.value"
                            @click="action.run('post', route('house.code.enable'))"
                        >
                            Enable
                        </button>
                    </div>
                </div>
            </section>

            <section
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="flex items-center justify-between gap-3 border-b border-stone-100 px-6 py-4">
                    <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                        House details
                    </h2>
                    <button
                        v-if="!isEditing"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 py-2 text-xs font-semibold text-stone-700 transition hover:bg-stone-50"
                        @click="isEditing = true"
                    >
                        <svg
                            class="h-3.5 w-3.5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            aria-hidden="true"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125"
                            />
                        </svg>
                        Edit settings
                    </button>
                </div>

                <div v-if="!isEditing" class="space-y-6 p-6">
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-400">
                                House name
                            </p>
                            <p class="mt-1 text-sm font-semibold text-[#1C1917]">
                                {{ form.name }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-400">
                                Rental due date
                            </p>
                            <p class="mt-1 text-sm font-semibold tabular-nums text-[#1C1917]">
                                {{ form.rental_due_date || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-400">
                                Number of rooms
                            </p>
                            <p class="mt-1 text-sm font-semibold tabular-nums text-[#1C1917]">
                                {{ form.number_of_rooms || '—' }}
                            </p>
                        </div>
                    </div>

                    <div class="border-t border-stone-100 pt-4">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-400">
                            Address
                        </p>
                        <p class="mt-1 whitespace-pre-line text-sm font-semibold text-[#1C1917]">
                            {{ form.address || '—' }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-4 pt-2 sm:grid-cols-2">
                        <div class="rounded-xl border border-stone-200/70 bg-stone-50 p-4">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-400">
                                Description / House notes
                            </p>
                            <p class="mt-2 whitespace-pre-line text-sm text-[#1C1917]">
                                {{ form.description || '—' }}
                            </p>
                        </div>
                        <div class="rounded-xl border border-emerald-200/60 bg-emerald-50/40 p-4">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700/80">
                                Payment instructions
                            </p>
                            <p class="mt-2 whitespace-pre-line text-sm text-[#1C1917]">
                                {{ form.payment_instructions || '—' }}
                            </p>
                            <p class="mt-2 text-[11px] font-medium text-emerald-700/70">
                                Shown when paying bills
                            </p>
                        </div>
                    </div>
                </div>

                <form
                    v-else
                    @submit.prevent="
                        form.patch(route('house.update'), {
                            onSuccess: () => {
                                isEditing = false;
                            },
                        })
                    "
                >
                    <div class="space-y-5 p-6">
                        <div>
                            <InputLabel for="name" value="House name" />
                            <TextInput id="name" v-model="form.name" required />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div>
                            <InputLabel for="address" value="Address" />
                            <TextArea id="address" rows="2" v-model="form.address" />
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="rental_due_date" value="Rental due date" />
                                <TextInput
                                    id="rental_due_date"
                                    v-model="form.rental_due_date"
                                    placeholder="1st of every month"
                                />
                            </div>
                            <div>
                                <InputLabel for="number_of_rooms" value="Number of rooms" />
                                <TextInput
                                    id="number_of_rooms"
                                    class="tabular-nums"
                                    v-model="form.number_of_rooms"
                                />
                            </div>
                        </div>
                        <div>
                            <InputLabel for="description" value="Description" />
                            <TextArea id="description" rows="3" v-model="form.description" />
                        </div>
                        <div>
                            <InputLabel for="payment_instructions" value="Payment instructions" />
                            <TextArea
                                id="payment_instructions"
                                rows="3"
                                v-model="form.payment_instructions"
                            />
                            <p class="mt-1.5 text-xs text-stone-500">
                                Shown in the payment submission flow (bank account, DuitNow ID, or QR
                                note).
                            </p>
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-end gap-3 border-t border-stone-100 bg-stone-50/70 px-6 py-4"
                    >
                        <SecondaryButton type="button" @click="cancelEdit">
                            Cancel
                        </SecondaryButton>
                        <PrimaryButton :disabled="form.processing">
                            Save changes
                        </PrimaryButton>
                    </div>
                </form>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
