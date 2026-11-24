<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { initials } from '@/lib/avatar';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    mustVerifyEmail?: boolean;
    status?: string;
    pendingEmail?: string | null;
    profilePictureUrl?: string | null;
}>();

const emit = defineEmits<{
    saved: [];
    cancel: [];
}>();

const user = usePage().props.auth.user;
const fileInput = ref<HTMLInputElement | null>(null);
const previewUrl = ref<string | null>(null);

const form = useForm({
    name: user?.name ?? '',
    email: user?.email ?? '',
    profile_picture: null as File | null,
});

const displayAvatar = computed(
    () => previewUrl.value ?? props.profilePictureUrl ?? null,
);

watch(
    () => form.profile_picture,
    (file) => {
        if (previewUrl.value) {
            URL.revokeObjectURL(previewUrl.value);
            previewUrl.value = null;
        }

        if (file) {
            previewUrl.value = URL.createObjectURL(file);
        }
    },
);

const openFilePicker = () => {
    fileInput.value?.click();
};
</script>

<template>
    <form
        @submit.prevent="
            form.patch(route('profile.update'), {
                forceFormData: true,
                onSuccess: () => emit('saved'),
            })
        "
    >
        <div class="p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                <div class="shrink-0">
                    <img
                        v-if="displayAvatar"
                        :src="displayAvatar"
                        alt="Profile picture preview"
                        class="h-16 w-16 rounded-full object-cover ring-1 ring-stone-200"
                    />
                    <span
                        v-else
                        class="inline-flex h-16 w-16 items-center justify-center rounded-full bg-emerald-50 font-display text-lg font-bold text-[#14532D] ring-1 ring-emerald-600/15"
                    >
                        {{ initials(form.name || user?.name || '?') }}
                    </span>
                </div>
                <div class="min-w-0 flex-1">
                    <input
                        ref="fileInput"
                        type="file"
                        accept="image/jpeg,image/png,image/jpg,.jpg,.jpeg,.png"
                        class="sr-only"
                        @change="
                            form.profile_picture =
                                ($event.target as HTMLInputElement).files?.[0] ?? null
                        "
                    />
                    <button
                        type="button"
                        class="inline-flex cursor-pointer items-center rounded-xl border border-stone-200 bg-white px-3.5 py-2 text-xs font-semibold text-stone-700 transition hover:bg-stone-50"
                        @click="openFilePicker"
                    >
                        Change photo
                    </button>
                    <p
                        v-if="form.profile_picture"
                        class="mt-2 truncate text-xs font-medium text-emerald-700"
                    >
                        {{ form.profile_picture.name }}
                    </p>
                    <p class="mt-1.5 text-xs text-stone-500">
                        JPG or PNG. Square images work best.
                    </p>
                    <InputError :message="form.errors.profile_picture" />
                </div>
            </div>

            <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="name" value="Name" />
                    <TextInput
                        id="name"
                        type="text"
                        v-model="form.name"
                        required
                        autofocus
                        autocomplete="name"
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
                    />
                    <InputError :message="form.errors.email" />
                </div>
            </div>

            <div
                v-if="pendingEmail"
                class="mt-4 rounded-xl border border-amber-200/70 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800"
            >
                We sent a confirmation link to
                <span class="font-semibold">{{ pendingEmail }}</span>. Your email stays as
                {{ user?.email }} until you open it.
            </div>
            <div
                v-if="status === 'email-changed'"
                class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-800"
            >
                Your new email address is confirmed.
            </div>

            <div
                v-if="mustVerifyEmail && user?.email_verified_at === null"
                class="mt-4 rounded-xl border border-stone-200 bg-stone-50 px-3.5 py-2.5 text-xs text-stone-600"
            >
                Your email address is unverified.
                <Link
                    :href="route('verification.send')"
                    method="post"
                    as="button"
                    class="ms-1 font-semibold text-[#14532D] hover:underline"
                >
                    Re-send the verification email.
                </Link>
                <p
                    v-show="status === 'verification-link-sent'"
                    class="mt-2 font-medium text-emerald-700"
                >
                    A new verification link has been sent to your email address.
                </p>
            </div>
        </div>

        <div
            class="flex items-center justify-end gap-3 border-t border-stone-100 bg-stone-50/70 px-6 py-4"
        >
            <Transition
                enter-active-class="transition ease-in-out"
                enter-from-class="opacity-0"
                leave-active-class="transition ease-in-out"
                leave-to-class="opacity-0"
            >
                <p
                    v-if="form.recentlySuccessful"
                    class="me-auto text-xs font-medium text-emerald-700"
                >
                    Saved.
                </p>
            </Transition>
            <SecondaryButton type="button" @click="emit('cancel')">
                Cancel
            </SecondaryButton>
            <PrimaryButton :disabled="form.processing">
                Save changes
            </PrimaryButton>
        </div>
    </form>
</template>
