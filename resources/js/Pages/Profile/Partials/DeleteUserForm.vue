<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';

const props = defineProps<{
    hasPassword: boolean;
    canConfirmWithGoogle: boolean;
    recentlyConfirmed: boolean;
}>();

const needsGoogleConfirmation = computed(() => !props.hasPassword && !props.recentlyConfirmed);
const googleError = computed(
    () => (usePage().props.errors as Record<string, string>).google_confirmation,
);

const confirmingUserDeletion = ref(false);
const passwordInput = ref<HTMLInputElement | null>(null);

const form = useForm({
    password: '',
});

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true;

    nextTick(() => passwordInput.value?.focus());
};

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => passwordInput.value?.focus(),
        onFinish: () => {
            form.reset();
        },
    });
};

const closeModal = () => {
    confirmingUserDeletion.value = false;

    form.clearErrors();
    form.reset();
};
</script>

<template>
    <section
        class="flex flex-col gap-4 rounded-2xl border border-rose-200/80 bg-rose-50/25 p-6 sm:flex-row sm:items-center sm:justify-between"
    >
        <div class="min-w-0">
            <h2 class="font-display text-base font-bold tracking-tight text-rose-950">
                Delete account
            </h2>
            <p class="mt-1 text-sm text-rose-900/70">
                Permanently delete your account and personal access. This action cannot be undone.
            </p>
        </div>

        <button
            type="button"
            class="shrink-0 rounded-xl border border-rose-300 bg-white px-4 py-2.5 text-xs font-semibold text-rose-700 transition hover:border-rose-600 hover:bg-rose-600 hover:text-white"
            @click="confirmUserDeletion"
        >
            Delete account
        </button>

        <Modal :show="confirmingUserDeletion" max-width="md" @close="closeModal">
            <div class="p-6">
                <h2 class="font-display text-lg font-bold tracking-tight text-[#1C1917]">
                    Are you sure you want to delete your account?
                </h2>

                <p class="mt-2 text-sm text-[#57534E]">
                    Once your account is deleted, all of its resources and data will be permanently
                    deleted.
                    <template v-if="hasPassword">
                        Please enter your password to confirm you would like to permanently delete
                        your account.
                    </template>
                    <template v-else>
                        Confirm with Google first, then delete.
                    </template>
                </p>

                <div v-if="needsGoogleConfirmation" class="mt-6">
                    <a
                        v-if="canConfirmWithGoogle"
                        :href="route('auth.google.confirm')"
                        class="inline-flex h-11 items-center rounded-xl bg-[#14532D] px-4 text-sm font-semibold text-white transition hover:bg-[#166534]"
                    >
                        Confirm with Google
                    </a>
                    <InputError :message="googleError || form.errors.password" />
                </div>

                <div v-else-if="hasPassword" class="mt-6">
                    <InputLabel for="password" value="Password" />
                    <TextInput
                        id="password"
                        ref="passwordInput"
                        v-model="form.password"
                        type="password"
                        placeholder="Enter your password"
                        @keyup.enter="deleteUser"
                    />
                    <InputError :message="form.errors.password" />
                </div>

                <InputError
                    v-if="!hasPassword && !needsGoogleConfirmation"
                    :message="form.errors.password"
                    class="mt-6"
                />

                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton @click="closeModal">
                        Cancel
                    </SecondaryButton>

                    <button
                        v-if="!needsGoogleConfirmation"
                        type="button"
                        class="inline-flex h-11 items-center justify-center rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white transition hover:bg-rose-700 disabled:opacity-50"
                        :disabled="form.processing"
                        @click="deleteUser"
                    >
                        Delete account
                    </button>
                </div>
            </div>
        </Modal>
    </section>
</template>
