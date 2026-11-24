<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { initials } from '@/lib/avatar';
import { Head, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

const page = usePage();
const house = page.props.house;
const user = page.props.auth.user;
const isEditing = ref(false);

const props = defineProps<{
    mustVerifyEmail?: boolean;
    status?: string;
    pendingEmail?: string | null;
    hasPassword: boolean;
    canConfirmWithGoogle: boolean;
    recentlyConfirmed: boolean;
    profilePictureUrl?: string | null;
    tenant?: {
        name: string;
        house_address: string | null;
        room_type: string | null;
        residence_start_date: string | null;
        contract_end_date: string | null;
        parking_lot_number: string | null;
    } | null;
}>();

const residencePeriod = (): string => {
    const start = props.tenant?.residence_start_date;
    const end = props.tenant?.contract_end_date;

    if (!start || !end) {
        return '—';
    }

    const startDate = new Date(start);
    const endDate = new Date(end);
    const months =
        (endDate.getFullYear() - startDate.getFullYear()) * 12 +
        (endDate.getMonth() - startDate.getMonth());

    if (months <= 0) {
        return '—';
    }

    return months === 1 ? '1 Month' : `${months} Months`;
};

const displayDate = (value: string | null | undefined): string => {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString('en-MY', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
};
</script>

<template>
    <Head title="My Profile" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-3xl px-4 pt-8 pb-14 sm:px-6">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-500">
                Account & tenancy
            </p>
            <h1 class="mt-1.5 font-display text-2xl font-extrabold tracking-tight text-[#1C1917] sm:text-3xl">
                My profile
            </h1>

            <section
                v-if="tenant"
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="flex items-center justify-between gap-3 border-b border-stone-100 px-6 py-4">
                    <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                        Residence
                    </h2>
                    <span
                        class="rounded-full bg-stone-100 px-2.5 py-1 text-[11px] font-medium text-stone-500"
                    >
                        Managed by House Admin
                    </span>
                </div>

                <div class="space-y-5 p-6">
                    <div class="rounded-xl border border-stone-200/70 bg-stone-50/80 p-4">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-400">
                            House address
                        </p>
                        <p class="mt-1 text-sm font-semibold text-[#1C1917]">
                            {{ tenant.house_address || '—' }}
                        </p>
                        <div
                            v-if="house?.description"
                            class="mt-2 border-t border-stone-200/60 pt-2"
                        >
                            <p class="flex items-start gap-1.5 text-xs text-stone-500">
                                <svg
                                    class="mt-0.5 h-3.5 w-3.5 shrink-0"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                    aria-hidden="true"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"
                                    />
                                </svg>
                                <span class="whitespace-pre-line">{{ house.description }}</span>
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-5 sm:grid-cols-3">
                        <div>
                            <p class="text-[11px] font-medium text-stone-400">Tenant name</p>
                            <p class="mt-0.5 text-xs font-semibold text-[#1C1917]">
                                {{ tenant.name }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-medium text-stone-400">Room type</p>
                            <p class="mt-0.5 text-xs font-semibold text-[#1C1917]">
                                {{ tenant.room_type || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-medium text-stone-400">Parking lot</p>
                            <p class="mt-0.5 text-xs font-semibold tabular-nums text-[#1C1917]">
                                {{ tenant.parking_lot_number || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-medium text-stone-400">Residence start</p>
                            <p class="mt-0.5 text-xs font-semibold tabular-nums text-[#1C1917]">
                                {{ displayDate(tenant.residence_start_date) }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-medium text-stone-400">Contract end</p>
                            <p class="mt-0.5 text-xs font-semibold tabular-nums text-[#1C1917]">
                                {{ displayDate(tenant.contract_end_date) }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-medium text-stone-400">Tenancy period</p>
                            <p class="mt-0.5 text-xs font-semibold tabular-nums text-[#1C1917]">
                                {{ residencePeriod() }}
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <section
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="flex items-start justify-between gap-3 border-b border-stone-100 px-6 py-4">
                    <div>
                        <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                            Profile information
                        </h2>
                        <p class="mt-1 text-sm text-[#57534E]">
                            Your personal account details and profile photo.
                        </p>
                    </div>
                    <button
                        v-if="!isEditing"
                        type="button"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 py-2 text-xs font-semibold text-stone-700 transition hover:bg-stone-50"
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
                        Edit profile
                    </button>
                </div>

                <div v-if="!isEditing" class="flex items-center gap-4 p-6">
                    <img
                        v-if="profilePictureUrl"
                        :src="profilePictureUrl"
                        alt="Profile picture"
                        class="h-14 w-14 rounded-full object-cover ring-1 ring-emerald-600/15"
                    />
                    <span
                        v-else
                        class="inline-flex h-14 w-14 items-center justify-center rounded-full bg-emerald-50 font-display text-lg font-bold text-[#14532D] ring-1 ring-emerald-600/15"
                    >
                        {{ initials(user?.name || '?') }}
                    </span>
                    <div class="min-w-0">
                        <p class="font-display text-lg font-bold tracking-tight text-[#1C1917]">
                            {{ user?.name }}
                        </p>
                        <p class="text-sm text-stone-500">{{ user?.email }}</p>
                    </div>
                </div>

                <UpdateProfileInformationForm
                    v-else
                    :must-verify-email="mustVerifyEmail"
                    :status="status"
                    :pending-email="pendingEmail"
                    :profile-picture-url="profilePictureUrl"
                    @saved="isEditing = false"
                    @cancel="isEditing = false"
                />
            </section>

            <div class="mt-6">
                <UpdatePasswordForm
                    :has-password="hasPassword"
                    :can-confirm-with-google="canConfirmWithGoogle"
                    :recently-confirmed="recentlyConfirmed"
                />
            </div>

            <div class="mt-6">
                <DeleteUserForm
                    :has-password="hasPassword"
                    :can-confirm-with-google="canConfirmWithGoogle"
                    :recently-confirmed="recentlyConfirmed"
                />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
