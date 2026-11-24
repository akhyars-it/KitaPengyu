<script setup lang="ts">
import { computed, ref } from 'vue';
import ActionErrors from '@/Components/ActionErrors.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { Link, router, usePage } from '@inertiajs/vue3';

const showingNavigationDropdown = ref(false);
const page = usePage();
const house = computed(() => page.props.house);
const user = computed(() => page.props.auth.user);
const status = computed(() => page.props.flash?.status);
const unreadNotifications = computed(() => page.props.unread_notifications ?? []);
const unreadCount = computed(() => page.props.unread_notifications_count ?? unreadNotifications.value.length);

const markAsRead = (id: string) => {
    router.post(route('notifications.read', id), {}, { preserveScroll: true });
};

const markAllAsRead = () => {
    router.post(route('notifications.read-all'), {}, { preserveScroll: true });
};
</script>

<template>
    <div>
        <div class="min-h-screen bg-slate-50">
            <nav class="border-b border-slate-100 bg-white/90 backdrop-blur">
                <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div class="flex h-16 items-center justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <Link
                                :href="
                                    house
                                        ? route('dashboard')
                                        : route('onboarding')
                                "
                                class="flex shrink-0 items-center"
                            >
                                <ApplicationLogo
                                    class="block h-8 w-auto fill-current text-slate-900"
                                />
                            </Link>
                            <div v-if="house" class="min-w-0">
                                <p class="truncate text-sm font-semibold text-slate-900">
                                    {{ house.name }}
                                </p>
                                <span
                                    class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600"
                                >
                                    {{ house.is_admin ? 'House Admin' : 'Housemate' }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="house"
                            class="hidden items-center gap-1 lg:flex"
                        >
                            <NavLink
                                :href="route('dashboard')"
                                :active="route().current('dashboard')"
                            >
                                Dashboard
                            </NavLink>
                            <NavLink
                                :href="route('dashboard')"
                                :active="route().current('expenses.*')"
                            >
                                Expenses
                            </NavLink>
                            <NavLink
                                :href="route('payments.index')"
                                :active="route().current('payments.*')"
                            >
                                Payments
                            </NavLink>
                            <NavLink
                                :href="route('deposits.index')"
                                :active="route().current('deposits.*')"
                            >
                                Deposits
                            </NavLink>
                            <NavLink
                                :href="route('housemates.index')"
                                :active="route().current('housemates.*')"
                            >
                                Housemates
                            </NavLink>
                            <NavLink
                                v-if="house.is_admin"
                                :href="route('house.settings')"
                                :active="route().current('house.settings')"
                            >
                                House Settings
                            </NavLink>
                        </div>

                        <div class="flex items-center gap-2">
                            <Link
                                v-if="house?.is_admin"
                                :href="route('house.settings')"
                                class="hidden h-11 items-center rounded-full border border-slate-100 bg-white px-3 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 sm:inline-flex"
                            >
                                Copy house code
                            </Link>

                            <details class="relative">
                                <summary
                                    class="flex h-11 w-11 list-none items-center justify-center rounded-2xl border border-slate-100 bg-white text-slate-700 shadow-sm marker:content-none [&::-webkit-details-marker]:hidden"
                                >
                                    <span class="sr-only">Notifications</span>
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                                    </svg>
                                    <span
                                        v-if="unreadCount"
                                        class="absolute -right-1 -top-1 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold text-white"
                                    >
                                        {{ unreadCount > 99 ? '99+' : unreadCount }}
                                    </span>
                                </summary>
                                <div
                                    class="absolute right-0 z-50 mt-2 w-[min(calc(100vw-2rem),22rem)] rounded-2xl border border-slate-100 bg-white p-3 shadow-sm"
                                >
                                    <div class="mb-2 flex items-center justify-between gap-2">
                                        <p class="text-sm font-semibold text-slate-900">Notifications</p>
                                        <button
                                            v-if="unreadNotifications.length"
                                            type="button"
                                            class="text-xs font-medium text-slate-500 hover:text-slate-900"
                                            @click="markAllAsRead"
                                        >
                                            Mark all as read
                                        </button>
                                    </div>
                                    <ul v-if="unreadNotifications.length" class="max-h-80 space-y-2 overflow-y-auto">
                                        <li
                                            v-for="notification in unreadNotifications"
                                            :key="notification.id"
                                            class="rounded-xl bg-slate-50 p-3"
                                        >
                                            <p class="text-sm text-slate-800">
                                                {{ notification.message }}
                                            </p>
                                            <button
                                                type="button"
                                                class="mt-2 text-xs font-semibold text-slate-900"
                                                @click="markAsRead(notification.id)"
                                            >
                                                Mark as Read
                                            </button>
                                        </li>
                                    </ul>
                                    <p v-else class="px-1 py-6 text-center text-sm text-slate-500">
                                        You're all caught up.
                                    </p>
                                </div>
                            </details>

                            <div class="hidden sm:block">
                                <Dropdown align="right" width="48">
                                    <template #trigger>
                                        <span class="inline-flex">
                                            <button
                                                type="button"
                                                class="inline-flex h-11 items-center rounded-2xl border border-slate-100 bg-white px-3 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50"
                                            >
                                                {{ user?.name }}
                                                <svg
                                                    class="-me-0.5 ms-2 h-4 w-4"
                                                    xmlns="http://www.w3.org/2000/svg"
                                                    viewBox="0 0 20 20"
                                                    fill="currentColor"
                                                >
                                                    <path
                                                        fill-rule="evenodd"
                                                        d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                        clip-rule="evenodd"
                                                    />
                                                </svg>
                                            </button>
                                        </span>
                                    </template>
                                    <template #content>
                                        <DropdownLink
                                            :href="route('profile.edit')"
                                        >
                                            My Profile
                                        </DropdownLink>
                                        <DropdownLink
                                            :href="route('logout')"
                                            method="post"
                                            as="button"
                                        >
                                            Log Out
                                        </DropdownLink>
                                    </template>
                                </Dropdown>
                            </div>

                            <button
                                class="inline-flex h-11 w-11 items-center justify-center rounded-2xl border border-slate-100 bg-white text-slate-500 shadow-sm lg:hidden"
                                @click="
                                    showingNavigationDropdown =
                                        !showingNavigationDropdown
                                "
                            >
                                <svg
                                    class="h-6 w-6"
                                    stroke="currentColor"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        :class="{
                                            hidden: showingNavigationDropdown,
                                            'inline-flex':
                                                !showingNavigationDropdown,
                                        }"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M4 6h16M4 12h16M4 18h16"
                                    />
                                    <path
                                        :class="{
                                            hidden: !showingNavigationDropdown,
                                            'inline-flex':
                                                showingNavigationDropdown,
                                        }"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12"
                                    />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <div
                    :class="{
                        block: showingNavigationDropdown,
                        hidden: !showingNavigationDropdown,
                    }"
                    class="lg:hidden"
                >
                    <div v-if="house" class="space-y-1 px-4 pb-3 pt-2">
                        <ResponsiveNavLink
                            :href="route('dashboard')"
                            :active="route().current('dashboard')"
                        >
                            Dashboard
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            :href="route('payments.index')"
                            :active="route().current('payments.*')"
                        >
                            Payments
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            :href="route('deposits.index')"
                            :active="route().current('deposits.*')"
                        >
                            Deposits
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            :href="route('housemates.index')"
                            :active="route().current('housemates.*')"
                        >
                            Housemates
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="house.is_admin"
                            :href="route('house.settings')"
                            :active="route().current('house.settings')"
                        >
                            House Settings
                        </ResponsiveNavLink>
                    </div>

                    <div class="border-t border-slate-100 px-4 pb-4 pt-4">
                        <div>
                            <div class="text-base font-semibold text-slate-900">
                                {{ user?.name }}
                            </div>
                            <div class="text-sm font-medium text-slate-500">
                                {{ user?.email }}
                            </div>
                        </div>
                        <div class="mt-3 space-y-1">
                            <ResponsiveNavLink :href="route('profile.edit')">
                                My Profile
                            </ResponsiveNavLink>
                            <ResponsiveNavLink
                                :href="route('logout')"
                                method="post"
                                as="button"
                            >
                                Log Out
                            </ResponsiveNavLink>
                        </div>
                    </div>
                </div>
            </nav>

            <header class="bg-white" v-if="$slots.header">
                <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                    <slot name="header" />
                </div>
            </header>

            <div
                v-if="status"
                class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8"
            >
                <p
                    class="rounded-2xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ status }}
                </p>
            </div>

            <ActionErrors />

            <main>
                <slot />
            </main>
        </div>
    </div>
</template>
