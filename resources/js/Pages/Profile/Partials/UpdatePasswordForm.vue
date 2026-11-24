<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    hasPassword: boolean;
    canConfirmWithGoogle: boolean;
    recentlyConfirmed: boolean;
}>();

const needsGoogleConfirmation = computed(() => !props.hasPassword && !props.recentlyConfirmed);
const googleError = computed(
    () => (usePage().props.errors as Record<string, string>).google_confirmation,
);

const passwordInput = ref<HTMLInputElement | null>(null);
const currentPasswordInput = ref<HTMLInputElement | null>(null);

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updatePassword = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
        },
        onError: () => {
            if (form.errors.password) {
                form.reset('password', 'password_confirmation');
                passwordInput.value?.focus();
            }
            if (form.errors.current_password) {
                form.reset('current_password');
                currentPasswordInput.value?.focus();
            }
        },
    });
};
</script>

<template>
    <section class="overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]">
        <div class="border-b border-stone-100 px-6 py-4">
            <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                {{ hasPassword ? 'Update password' : 'Set a password' }}
            </h2>
            <p class="mt-1 text-sm text-[#57534E]">
                <template v-if="hasPassword">
                    Use a long, random password to keep your account secure.
                </template>
                <template v-else>
                    You sign in with Google. Add a password to also sign in with your email.
                </template>
            </p>
        </div>

        <div v-if="needsGoogleConfirmation" class="space-y-3 p-6">
            <a
                v-if="canConfirmWithGoogle"
                :href="route('auth.google.confirm')"
                class="inline-flex h-11 items-center rounded-xl bg-[#14532D] px-4 text-sm font-semibold text-white transition hover:bg-[#166534]"
            >
                Confirm with Google to continue
            </a>
            <p v-else class="text-sm text-[#57534E]">
                Use “Forgot your password?” on the login page to set one by email.
            </p>
            <InputError :message="googleError" />
        </div>

        <form v-else @submit.prevent="updatePassword">
            <div class="max-w-lg space-y-4 p-6">
                <div v-if="hasPassword">
                    <InputLabel for="current_password" value="Current password" />
                    <TextInput
                        id="current_password"
                        ref="currentPasswordInput"
                        v-model="form.current_password"
                        type="password"
                        autocomplete="current-password"
                    />
                    <InputError :message="form.errors.current_password" />
                </div>

                <div>
                    <InputLabel for="password" value="New password" />
                    <TextInput
                        id="password"
                        ref="passwordInput"
                        v-model="form.password"
                        type="password"
                        autocomplete="new-password"
                    />
                    <InputError :message="form.errors.password" />
                </div>

                <div>
                    <InputLabel for="password_confirmation" value="Confirm password" />
                    <TextInput
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        type="password"
                        autocomplete="new-password"
                    />
                    <InputError :message="form.errors.password_confirmation" />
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
                <PrimaryButton :disabled="form.processing">
                    Update password
                </PrimaryButton>
            </div>
        </form>
    </section>
</template>
