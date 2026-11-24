<script setup lang="ts">
import { computed } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    status?: string;
}>();

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <GuestLayout>
        <Head title="Email Verification" />

        <div class="mb-6">
            <div
                class="mb-4 inline-flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-[#14532D]"
                aria-hidden="true"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"
                    />
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="m9 12.75 1.5 1.5 3.75-4"
                    />
                </svg>
            </div>
            <h1 class="font-display text-2xl font-bold tracking-tight text-[#1C1917]">
                Check your inbox
            </h1>
            <p class="mt-1.5 text-sm leading-6 text-[#57534E]">
                We’ve sent a verification link to your email address. Click it to activate your account.
            </p>
        </div>

        <div
            v-if="verificationLinkSent"
            class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-800"
        >
            A new verification link has been sent to the email address you provided during registration.
        </div>

        <form class="space-y-3" @submit.prevent="submit">
            <PrimaryButton
                class="w-full"
                :class="{ 'opacity-50': form.processing }"
                :disabled="form.processing"
            >
                Resend verification email
            </PrimaryButton>

            <div class="pt-1 text-center">
                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="text-sm font-medium text-[#57534E] transition hover:text-[#1C1917]"
                >
                    Log out
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>
