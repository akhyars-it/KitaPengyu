<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';

defineProps<{
    mustVerifyEmail?: boolean;
    status?: string;
    pendingEmail?: string | null;
    profilePictureUrl?: string | null;
}>();

const emit = defineEmits<{
    saved: [];
}>();

const user = usePage().props.auth.user;

const form = useForm({
    name: user?.name ?? '',
    email: user?.email ?? '',
    profile_picture: null as File | null,
});
</script>

<template>
    <section>
        <header>
            <h2 class="text-lg font-medium text-gray-900">
                Profile Information
            </h2>

            <p class="mt-1 text-sm text-gray-600">
                Update your account's profile information and email address.
            </p>
        </header>

        <form
            @submit.prevent="
                form.patch(route('profile.update'), {
                    forceFormData: true,
                    onSuccess: () => emit('saved'),
                })
            "
            class="mt-6 space-y-6"
        >
            <div v-if="profilePictureUrl" class="mb-4">
                <img
                    :src="profilePictureUrl"
                    alt="Profile picture"
                    class="h-16 w-16 rounded-full object-cover"
                />
            </div>

            <div>
                <InputLabel for="profile_picture" value="Profile picture" />
                <input
                    id="profile_picture"
                    type="file"
                    accept="image/*"
                    class="mt-1 block w-full text-sm"
                    @input="
                        form.profile_picture =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
                <InputError class="mt-2" :message="form.errors.profile_picture" />
            </div>

            <div>
                <InputLabel for="name" value="Name" />

                <TextInput
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    v-model="form.name"
                    required
                    autofocus
                    autocomplete="name"
                />

                <InputError class="mt-2" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" value="Email" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    v-model="form.email"
                    required
                    autocomplete="username"
                />

                <InputError class="mt-2" :message="form.errors.email" />

                <p
                    v-if="pendingEmail"
                    class="mt-2 text-sm text-amber-700"
                >
                    We sent a confirmation link to
                    <span class="font-semibold">{{ pendingEmail }}</span>.
                    Your email stays as {{ user?.email }} until you open it.
                </p>
                <p
                    v-if="status === 'email-changed'"
                    class="mt-2 text-sm font-medium text-green-600"
                >
                    Your new email address is confirmed.
                </p>
            </div>

            <div v-if="mustVerifyEmail && user?.email_verified_at === null">
                <p class="mt-2 text-sm text-gray-800">
                    Your email address is unverified.
                    <Link
                        :href="route('verification.send')"
                        method="post"
                        as="button"
                        class="rounded-md text-sm text-gray-600 underline hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                    >
                        Click here to re-send the verification email.
                    </Link>
                </p>

                <div
                    v-show="status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-green-600"
                >
                    A new verification link has been sent to your email address.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <PrimaryButton :disabled="form.processing">Save</PrimaryButton>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-sm text-gray-600"
                    >
                        Saved.
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>
