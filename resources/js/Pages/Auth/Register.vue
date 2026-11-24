<script setup lang="ts">
import GoogleIcon from '@/Components/GoogleIcon.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Register" />

        <div class="mb-6">
            <h1 class="font-display text-2xl font-bold tracking-tight text-[#1C1917]">
                Create your account
            </h1>
            <p class="mt-1.5 text-sm text-[#57534E]">
                Start tracking rent and bills with your housemates.
            </p>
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
                <span class="bg-white px-3 text-stone-500">or register with email</span>
            </div>
        </div>

        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <InputLabel for="name" value="Name" />
                <TextInput
                    id="name"
                    type="text"
                    v-model="form.name"
                    required
                    autofocus
                    autocomplete="name"
                    placeholder="e.g. Amir Hakim"
                />
                <InputError :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" value="Email" />
                <TextInput
                    id="email"
                    type="email"
                    v-model="form.email"
                    required
                    autocomplete="username"
                    placeholder="you@example.com"
                />
                <InputError :message="form.errors.email" />
            </div>

            <div>
                <InputLabel for="password" value="Password" />
                <TextInput
                    id="password"
                    type="password"
                    v-model="form.password"
                    required
                    autocomplete="new-password"
                    placeholder="••••••••"
                />
                <InputError :message="form.errors.password" />
            </div>

            <div>
                <InputLabel for="password_confirmation" value="Confirm Password" />
                <TextInput
                    id="password_confirmation"
                    type="password"
                    v-model="form.password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="••••••••"
                />
                <InputError :message="form.errors.password_confirmation" />
            </div>

            <PrimaryButton
                class="w-full"
                :class="{ 'opacity-50': form.processing }"
                :disabled="form.processing"
            >
                Create account
            </PrimaryButton>
        </form>

        <template #footer>
            Already have an account?
            <Link
                :href="route('login')"
                class="font-semibold text-[#14532D] hover:underline"
            >
                Log in
            </Link>
        </template>
    </GuestLayout>
</template>
