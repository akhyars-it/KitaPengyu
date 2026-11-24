<script setup lang="ts">
import Checkbox from '@/Components/Checkbox.vue';
import GoogleIcon from '@/Components/GoogleIcon.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps<{
    canResetPassword?: boolean;
    status?: string;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => {
            form.reset('password');
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Log in" />

        <div class="mb-6">
            <h1 class="font-display text-2xl font-bold tracking-tight text-[#1C1917]">
                Welcome back
            </h1>
            <p class="mt-1.5 text-sm text-[#57534E]">
                Sign in to check your house ledger.
            </p>
        </div>

        <div
            v-if="status"
            class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-800"
        >
            {{ status }}
        </div>

        <a
            href="/auth/google"
            class="inline-flex h-11 w-full items-center justify-center gap-2.5 rounded-xl border border-stone-300 bg-white text-sm font-medium text-[#1C1917] shadow-sm transition hover:bg-stone-50"
        >
            <GoogleIcon />
            Continue with Google
        </a>

        <div class="relative my-6">
            <div class="absolute inset-0 flex items-center" aria-hidden="true">
                <div class="w-full border-t border-stone-200" />
            </div>
            <div class="relative flex justify-center text-xs">
                <span class="bg-white px-3 text-stone-500">or continue with email</span>
            </div>
        </div>

        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <InputLabel for="email" value="Email" />
                <TextInput
                    id="email"
                    type="email"
                    v-model="form.email"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="you@example.com"
                />
                <InputError :message="form.errors.email" />
            </div>

            <div>
                <div class="mb-1.5 flex items-center justify-between gap-3">
                    <label for="password" class="text-xs font-semibold text-stone-700">
                        Password
                    </label>
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="text-xs font-medium text-[#14532D] hover:underline"
                    >
                        Forgot password?
                    </Link>
                </div>
                <TextInput
                    id="password"
                    type="password"
                    v-model="form.password"
                    required
                    autocomplete="current-password"
                    placeholder="••••••••"
                />
                <InputError :message="form.errors.password" />
            </div>

            <div class="pt-1">
                <label class="inline-flex items-center gap-2">
                    <Checkbox name="remember" v-model:checked="form.remember" />
                    <span class="text-sm text-[#57534E]">Remember me</span>
                </label>
            </div>

            <PrimaryButton
                class="w-full"
                :class="{ 'opacity-50': form.processing }"
                :disabled="form.processing"
            >
                Log in
            </PrimaryButton>
        </form>

        <template #footer>
            New to Rumah?
            <Link
                :href="route('register')"
                class="font-semibold text-[#14532D] hover:underline"
            >
                Create an account
            </Link>
        </template>
    </GuestLayout>
</template>
