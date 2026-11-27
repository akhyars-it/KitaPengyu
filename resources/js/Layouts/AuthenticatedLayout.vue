<script setup lang="ts">
import { computed, ref } from 'vue';
import ActionErrors from '@/Components/ActionErrors.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { router, usePage } from '@inertiajs/vue3';

const showingNavigationDropdown = ref(false);
const copied = ref(false);
const page = usePage();
const house = computed(() => page.props.house);
const user = computed(() => page.props.auth.user);
const status = computed(() => page.props.flash?.status);
const unreadNotifications = computed(() => page.props.unread_notifications ?? []);
const unreadCount = computed(
    () => page.props.unread_notifications_count ?? unreadNotifications.value.length,
);

const markAsRead = (id: string) => {
    router.post(route('notifications.read', id), {}, { preserveScroll: true });
};

const markAllAsRead = () => {
    router.post(route('notifications.read-all'), {}, { preserveScroll: true });
};

const copyHouseCode = async () => {
    if (!house.value?.house_code) {
        return;
    }

    await navigator.clipboard.writeText(house.value.house_code);
    copied.value = true;
    window.setTimeout(() => {
        copied.value = false;
    }, 1500);
};
</script>

<template>
    <div class="min-h-screen bg-[#FAF9F6]">
        <nav class="sticky top-0 z-30 border-b border-stone-200/80 bg-[#FAF9F6]/90 backdrop-blur-md">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="flex h-16 items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <ApplicationLogo
                            :show-wordmark="!house"
                            size="sm"
                            class="shrink-0"
                        />
                        <div v-if="house" class="min-w-0">
                            <div class="flex min-w-0 flex-wrap items-center gap-2">
                                <p
                                    class="truncate font-display text-sm font-bold tracking-tight text-[#1C1917]"
                                >
                                    {{ house.name }}
                                </p>
                                <span
                                    class="inline-flex items-center rounded-md px-2 py-0.5 text-[10px] font-semibold"
                                    :class="
                                        house.is_admin
                                            ? 'bg-emerald-50 text-[#14532D]'
                                            : 'bg-stone-100 text-stone-600'
                                    "
                                >
                                    {{ house.is_admin ? 'House Admin' : 'Member' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div v-if="house" class="hidden items-center gap-1 lg:flex">
                        <NavLink
                            :href="route('dashboard')"
                            :active="route().current('dashboard') || route().current('expenses.*')"
                        >
                            Dashboard
                        </NavLink>
                        <NavLink
                            :href="route('payments.index')"
                            :active="route().current('payments.*')"
                        >
                            Payments
                        </NavLink>
                        <NavLink
                            :href="route('recurring.index')"
                            :active="route().current('recurring.*')"
                        >
                            Recurring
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
                            Settings
                        </NavLink>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            v-if="house?.is_admin && house.house_code"
                            type="button"
                            class="hidden h-9 items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3 py-2 text-xs font-medium text-stone-700 transition hover:bg-stone-50 sm:inline-flex"
                            @click="copyHouseCode"
                        >
                            <svg
                                v-if="!copied"
                                class="h-3.5 w-3.5"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                aria-hidden="true"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M8 8V6a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2M6 20h8a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2Z"
                                />
                            </svg>
                            <span :class="copied ? 'text-emerald-700' : ''">
                                {{ copied ? 'Copied!' : 'Copy house code' }}
                            </span>
                        </button>

                        <details class="relative">
                            <summary
                                class="flex h-9 w-9 list-none items-center justify-center rounded-xl border border-stone-200 bg-white text-stone-700 transition marker:content-none hover:bg-stone-50 [&::-webkit-details-marker]:hidden"
                            >
                                <span class="sr-only">Notifications</span>
                                <svg
                                    class="h-4.5 w-4.5 h-[18px] w-[18px]"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"
                                    />
                                </svg>
                                <span
                                    v-if="unreadCount"
                                    class="absolute -right-1 -top-1 inline-flex h-4.5 min-w-4.5 items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold text-white"
                                >
                                    {{ unreadCount > 99 ? '99+' : unreadCount }}
                                </span>
                            </summary>
                            <div
                                class="absolute right-0 z-50 mt-2 w-[min(calc(100vw-2rem),22rem)] rounded-2xl border border-stone-200/90 bg-white p-3 shadow-[0_16px_40px_rgba(28,25,23,0.08)]"
                            >
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <p class="text-sm font-semibold text-[#1C1917]">
                                        Notifications
                                    </p>
                                    <button
                                        v-if="unreadNotifications.length"
                                        type="button"
                                        class="text-xs font-medium text-stone-500 hover:text-[#1C1917]"
                                        @click="markAllAsRead"
                                    >
                                        Mark all as read
                                    </button>
                                </div>
                                <ul
                                    v-if="unreadNotifications.length"
                                    class="max-h-80 space-y-2 overflow-y-auto"
                                >
                                    <li
                                        v-for="notification in unreadNotifications"
                                        :key="notification.id"
                                        class="rounded-xl bg-stone-50 p-3"
                                    >
                                        <p class="text-sm text-stone-800">
                                            {{ notification.message }}
                                        </p>
                                        <button
                                            type="button"
                                            class="mt-2 text-xs font-semibold text-[#14532D]"
                                            @click="markAsRead(notification.id)"
                                        >
                                            Mark as Read
                                        </button>
                                    </li>
                                </ul>
                                <p v-else class="px-1 py-6 text-center text-sm text-stone-500">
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
                                            class="inline-flex h-9 items-center rounded-xl border border-stone-200 bg-white px-3 text-sm font-medium text-stone-700 transition hover:bg-stone-50"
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
                                    <DropdownLink :href="route('profile.edit')">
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
                            class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-stone-200 bg-white text-stone-700 transition hover:bg-stone-50 lg:hidden"
                            @click="showingNavigationDropdown = !showingNavigationDropdown"
                        >
                            <svg class="h-5 w-5" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                                <path
                                    :class="{
                                        hidden: showingNavigationDropdown,
                                        'inline-flex': !showingNavigationDropdown,
                                    }"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M4 6h16M4 12h16M4 18h16"
                                />
                                <path
                                    :class="{
                                        hidden: !showingNavigationDropdown,
                                        'inline-flex': showingNavigationDropdown,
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
                class="border-t border-stone-200/80 lg:hidden"
            >
                <div v-if="house" class="space-y-1 px-4 pb-3 pt-2">
                    <ResponsiveNavLink
                        :href="route('dashboard')"
                        :active="route().current('dashboard') || route().current('expenses.*')"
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
                        :href="route('recurring.index')"
                        :active="route().current('recurring.*')"
                    >
                        Recurring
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
                        Settings
                    </ResponsiveNavLink>
                </div>

                <div class="border-t border-stone-200/80 px-4 pb-4 pt-4">
                    <div>
                        <div class="font-display text-base font-semibold text-[#1C1917]">
                            {{ user?.name }}
                        </div>
                        <div class="text-sm font-medium text-stone-500">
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

        <div v-if="$slots.header" class="mx-auto max-w-6xl px-4 pt-8 sm:px-6">
            <slot name="header" />
        </div>

        <div v-if="status" class="mx-auto max-w-6xl px-4 pt-4 sm:px-6">
            <p
                class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-800"
            >
                {{ status }}
            </p>
        </div>

        <ActionErrors />

        <main class="pb-12">
            <slot />
        </main>
    </div>
</template>
