<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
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
        <template #header>
            <h2
                class="text-xl font-semibold tracking-tight text-slate-900"
            >
                My Profile
            </h2>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <section
                    v-if="tenant"
                    class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm sm:p-8"
                >
                    <h3 class="text-lg font-semibold text-slate-900">Residence</h3>
                    <div class="mt-6 grid gap-6 sm:grid-cols-2">
                        <div>
                            <p class="text-sm text-slate-500">Name</p>
                            <p class="mt-1 font-medium text-slate-900">{{ tenant.name }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">House address</p>
                            <p class="mt-1 font-medium text-slate-900">
                                {{ tenant.house_address || '—' }}
                            </p>
                            <p
                                v-if="house?.description"
                                class="mt-2 whitespace-pre-line text-sm text-slate-500"
                            >
                                {{ house.description }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">Room type</p>
                            <p class="mt-1 font-medium text-slate-900">
                                {{ tenant.room_type || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">Parking lot number</p>
                            <p class="mt-1 font-medium text-slate-900">
                                {{ tenant.parking_lot_number || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">Residence start date</p>
                            <p class="mt-1 font-medium text-slate-900">
                                {{ displayDate(tenant.residence_start_date) }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">House contract period</p>
                            <p class="mt-1 font-medium text-slate-900">
                                {{ displayDate(tenant.contract_end_date) }}
                            </p>
                        </div>
                        <div class="sm:col-span-2">
                            <p class="text-sm text-slate-500">Residence period</p>
                            <p class="mt-1 font-medium text-slate-900">
                                {{ residencePeriod() }}
                            </p>
                        </div>
                    </div>
                </section>

                <div
                    class="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm sm:p-8"
                >
                    <div v-if="!isEditing" class="max-w-xl space-y-5">
                        <div>
                            <p class="text-sm text-slate-500">Name</p>
                            <p class="mt-1 font-medium text-slate-900">
                                {{ user?.name }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">Email</p>
                            <p class="mt-1 font-medium text-slate-900">
                                {{ user?.email }}
                            </p>
                        </div>
                        <img
                            v-if="profilePictureUrl"
                            :src="profilePictureUrl"
                            alt="Profile picture"
                            class="h-16 w-16 rounded-full object-cover"
                        />
                        <button
                            type="button"
                            class="inline-flex h-11 items-center rounded-2xl bg-slate-900 px-4 text-sm font-semibold text-white shadow-sm hover:bg-slate-800"
                            @click="isEditing = true"
                        >
                            Edit Profile
                        </button>
                    </div>
                    <UpdateProfileInformationForm
                        v-else
                        :must-verify-email="mustVerifyEmail"
                        :status="status"
                        :pending-email="pendingEmail"
                        :profile-picture-url="profilePictureUrl"
                        class="max-w-xl"
                        @saved="isEditing = false"
                    />
                </div>

                <div
                    class="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm sm:p-8"
                >
                    <UpdatePasswordForm
                        class="max-w-xl"
                        :has-password="hasPassword"
                        :can-confirm-with-google="canConfirmWithGoogle"
                        :recently-confirmed="recentlyConfirmed"
                    />
                </div>

                <div
                    class="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm sm:p-8"
                >
                    <DeleteUserForm
                        class="max-w-xl"
                        :has-password="hasPassword"
                        :can-confirm-with-google="canConfirmWithGoogle"
                        :recently-confirmed="recentlyConfirmed"
                    />
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
