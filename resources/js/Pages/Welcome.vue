<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    canLogin?: boolean;
    canRegister?: boolean;
}>();
</script>

<template>
    <Head title="Welcome" />

    <div class="min-h-screen bg-slate-50 text-slate-900">
        <header class="mx-auto flex max-w-5xl items-center justify-between px-6 py-6">
            <span class="text-lg font-semibold tracking-tight">Rumah</span>
            <nav v-if="canLogin" class="flex items-center gap-3 text-sm">
                <Link
                    v-if="$page.props.auth.user"
                    :href="route('dashboard')"
                    class="rounded-md bg-slate-900 px-4 py-2 font-medium text-white"
                >
                    Open dashboard
                </Link>
                <template v-else>
                    <Link :href="route('login')" class="px-3 py-2 text-slate-600">
                        Log in
                    </Link>
                    <Link
                        v-if="canRegister"
                        :href="route('register')"
                        class="rounded-md bg-slate-900 px-4 py-2 font-medium text-white"
                    >
                        Create account
                    </Link>
                </template>
            </nav>
        </header>

        <main class="mx-auto max-w-5xl px-6 pb-16 pt-8 sm:pt-16">
            <p class="text-sm font-medium uppercase tracking-wide text-slate-500">
                Shared rental houses
            </p>
            <h1 class="mt-3 max-w-2xl text-4xl font-semibold tracking-tight sm:text-5xl">
                Who needs to pay what, and has it been paid?
            </h1>
            <p class="mt-5 max-w-xl text-base leading-7 text-slate-600">
                Rumah is a transparent dashboard for housemates. Track rent, utilities, and
                household bills by month — without collecting money inside the app.
            </p>
            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <Link
                    :href="route('register')"
                    class="inline-flex justify-center rounded-md bg-slate-900 px-5 py-3 text-sm font-medium text-white"
                >
                    Get started
                </Link>
                <Link
                    :href="route('login')"
                    class="inline-flex justify-center rounded-md border border-slate-300 bg-white px-5 py-3 text-sm font-medium text-slate-700"
                >
                    I already have an account
                </Link>
            </div>
        </main>
    </div>
</template>
