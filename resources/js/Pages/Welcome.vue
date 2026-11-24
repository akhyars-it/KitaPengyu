<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { formatMyr } from '@/lib/money';

defineProps<{
    canLogin?: boolean;
    canRegister?: boolean;
}>();

type HousemateStatus = 'paid' | 'verify' | 'pending';

type PreviewHousemate = {
    id: string;
    name: string;
    initials: string;
    amountSen: number;
    status: HousemateStatus;
};

type PreviewMonth = {
    key: string;
    label: string;
    settlementLabel: string;
    totalSen: number;
    categories: string[];
    housemates: PreviewHousemate[];
};

const months: PreviewMonth[] = [
    {
        key: '2026-11',
        label: 'Nov 2026',
        settlementLabel: 'November Settlement',
        totalSen: 284000,
        categories: ['Rent', 'TNB', 'TIME Fibre', 'Water'],
        housemates: [
            {
                id: 'aisha',
                name: 'Aisha',
                initials: 'A',
                amountSen: 71000,
                status: 'paid',
            },
            {
                id: 'ben',
                name: 'Ben',
                initials: 'B',
                amountSen: 71000,
                status: 'verify',
            },
            {
                id: 'cara',
                name: 'Cara',
                initials: 'C',
                amountSen: 71000,
                status: 'paid',
            },
            {
                id: 'dan',
                name: 'Dan',
                initials: 'D',
                amountSen: 71000,
                status: 'pending',
            },
        ],
    },
    {
        key: '2026-10',
        label: 'Oct 2026',
        settlementLabel: 'October Settlement',
        totalSen: 271500,
        categories: ['Rent', 'TNB', 'TIME Fibre', 'Water'],
        housemates: [
            {
                id: 'aisha',
                name: 'Aisha',
                initials: 'A',
                amountSen: 67875,
                status: 'paid',
            },
            {
                id: 'ben',
                name: 'Ben',
                initials: 'B',
                amountSen: 67875,
                status: 'paid',
            },
            {
                id: 'cara',
                name: 'Cara',
                initials: 'C',
                amountSen: 67875,
                status: 'paid',
            },
            {
                id: 'dan',
                name: 'Dan',
                initials: 'D',
                amountSen: 67875,
                status: 'verify',
            },
        ],
    },
];

const activeMonthKey = ref(months[0].key);
const verifiedIds = ref<Set<string>>(new Set());

const activeMonth = computed(
    () => months.find((month) => month.key === activeMonthKey.value) ?? months[0],
);

const resolvedHousemates = computed(() =>
    activeMonth.value.housemates.map((housemate) => {
        if (
            housemate.status === 'verify' &&
            verifiedIds.value.has(`${activeMonthKey.value}:${housemate.id}`)
        ) {
            return { ...housemate, status: 'paid' as const };
        }

        return housemate;
    }),
);

const collectedSen = computed(() =>
    resolvedHousemates.value
        .filter((housemate) => housemate.status === 'paid')
        .reduce((sum, housemate) => sum + housemate.amountSen, 0),
);

const progressPercent = computed(() => {
    if (activeMonth.value.totalSen === 0) {
        return 0;
    }

    return Math.round((collectedSen.value / activeMonth.value.totalSen) * 100);
});

function selectMonth(key: string): void {
    activeMonthKey.value = key;
}

function verifySlip(housemateId: string): void {
    const next = new Set(verifiedIds.value);
    next.add(`${activeMonthKey.value}:${housemateId}`);
    verifiedIds.value = next;
}
</script>

<template>
    <Head title="Welcome" />

    <div class="min-h-screen bg-canvas text-stone-900">
        <header class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 py-5 sm:py-6">
            <ApplicationLogo />

            <nav v-if="canLogin" class="flex items-center gap-2 text-sm sm:gap-3">
                <Link
                    v-if="$page.props.auth.user"
                    :href="route('dashboard')"
                    class="rounded-xl bg-pine px-4 py-2.5 font-semibold text-white transition hover:bg-pine-hover"
                >
                    Open dashboard
                </Link>
                <template v-else>
                    <Link
                        :href="route('login')"
                        class="px-3 py-2 font-medium text-stone-600 transition hover:text-stone-900"
                    >
                        Log in
                    </Link>
                    <Link
                        v-if="canRegister"
                        :href="route('register')"
                        class="rounded-xl bg-pine px-4 py-2.5 font-semibold text-white transition hover:bg-pine-hover"
                    >
                        Create account
                    </Link>
                </template>
            </nav>
        </header>

        <main class="mx-auto max-w-6xl px-6 pb-20 pt-4 sm:pt-8">
            <section class="grid grid-cols-1 items-center gap-12 lg:grid-cols-12 lg:gap-10">
                <div class="lg:col-span-5">
                    <div
                        class="inline-flex items-center gap-2 rounded-full border border-stone-200 bg-white px-3 py-1.5 text-sm text-stone-600 shadow-sm"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-600" aria-hidden="true" />
                        Built for shared rental houses
                    </div>

                    <h1
                        class="mt-5 font-display text-4xl font-extrabold leading-[1.08] tracking-[-0.02em] text-stone-900 sm:text-5xl"
                    >
                        Know who owes what—and who’s already paid.
                    </h1>

                    <p class="mt-5 max-w-md text-base leading-7 text-stone-600 sm:text-lg">
                        A shared monthly ledger for housemates. Track rent, utilities, and payment
                        receipts in one calm place, without moving money through the app.
                    </p>

                    <div class="mt-8 flex flex-col items-start gap-3">
                        <Link
                            :href="route('register')"
                            class="inline-flex items-center justify-center rounded-xl bg-pine px-5 py-3 text-sm font-semibold text-white transition hover:bg-pine-hover"
                        >
                            Create your house
                        </Link>
                        <p class="text-sm text-stone-500">
                            Free for housemates · No bank linking
                        </p>
                    </div>

                    <div class="mt-8 border-t border-stone-200 pt-6">
                        <ul class="grid grid-cols-3 gap-3 text-sm">
                            <li class="text-stone-700">
                                <span class="block font-semibold text-stone-900">Split once</span>
                                Fair shares by month
                            </li>
                            <li class="text-stone-700">
                                <span class="block font-semibold text-stone-900">Receipt proof</span>
                                Upload and verify
                            </li>
                            <li class="text-stone-700">
                                <span class="block font-semibold text-stone-900">Zero custody</span>
                                Money stays with you
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="relative lg:col-span-7">
                    <div
                        class="absolute inset-0 -z-10 rounded-[2rem] opacity-70"
                        style="
                            background-image: radial-gradient(
                                    circle at 1px 1px,
                                    rgba(120, 113, 108, 0.22) 1px,
                                    transparent 0
                                ),
                                radial-gradient(
                                    ellipse 70% 60% at 50% 40%,
                                    rgba(250, 249, 246, 0) 40%,
                                    #faf9f6 100%
                                );
                            background-size:
                                18px 18px,
                                100% 100%;
                        "
                        aria-hidden="true"
                    />

                    <div
                        class="relative rounded-2xl border border-stone-200 bg-white p-5 pb-10 shadow-soft sm:p-6 sm:pb-12"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <p class="text-sm font-medium text-stone-500">
                                    Unit B-12-04 · {{ activeMonth.settlementLabel }}
                                </p>
                                <p
                                    class="mt-1 font-display text-xl font-bold tracking-[-0.02em] text-stone-900"
                                >
                                    Monthly house ledger
                                </p>
                            </div>

                            <div
                                class="inline-flex rounded-xl border border-stone-200 bg-stone-50 p-1"
                                role="tablist"
                                aria-label="Settlement month"
                            >
                                <button
                                    v-for="month in months"
                                    :key="month.key"
                                    type="button"
                                    role="tab"
                                    :aria-selected="activeMonthKey === month.key"
                                    class="rounded-lg px-3 py-1.5 text-sm font-medium transition"
                                    :class="
                                        activeMonthKey === month.key
                                            ? 'bg-white text-stone-900 shadow-sm'
                                            : 'text-stone-500 hover:text-stone-800'
                                    "
                                    @click="selectMonth(month.key)"
                                >
                                    {{ month.label }}
                                </button>
                            </div>
                        </div>

                        <div class="mt-6 grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs font-medium uppercase tracking-wide text-stone-500">
                                    Total due
                                </p>
                                <p
                                    class="mt-1 font-display text-2xl font-bold tracking-[-0.02em] text-stone-900 tabular-nums"
                                >
                                    {{ formatMyr(activeMonth.totalSen) }}
                                </p>
                            </div>
                            <div>
                                <p class="text-xs font-medium uppercase tracking-wide text-stone-500">
                                    Collected
                                </p>
                                <p
                                    class="mt-1 font-display text-2xl font-bold tracking-[-0.02em] text-stone-900 tabular-nums"
                                >
                                    {{ formatMyr(collectedSen) }}
                                </p>
                            </div>
                        </div>

                        <div class="mt-4">
                            <div class="mb-2 flex items-center justify-between text-xs text-stone-500">
                                <span>Settlement progress</span>
                                <span class="tabular-nums font-medium text-stone-700">
                                    {{ progressPercent }}%
                                </span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-stone-100">
                                <div
                                    class="h-full rounded-full bg-pine transition-all duration-500 ease-out"
                                    :style="{ width: `${progressPercent}%` }"
                                />
                            </div>
                        </div>

                        <div class="mt-5 flex flex-wrap gap-2">
                            <span
                                v-for="category in activeMonth.categories"
                                :key="category"
                                class="rounded-full border border-stone-200 bg-stone-50 px-3 py-1 text-xs font-medium text-stone-600"
                            >
                                {{ category }}
                            </span>
                        </div>

                        <ul class="mt-6 divide-y divide-stone-100 border-t border-stone-100">
                            <li
                                v-for="housemate in resolvedHousemates"
                                :key="housemate.id"
                                class="flex items-center justify-between gap-3 py-3.5"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <span
                                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-stone-100 text-sm font-semibold text-stone-700"
                                    >
                                        {{ housemate.initials }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-stone-900">
                                            {{ housemate.name }}
                                        </p>
                                        <p class="text-sm tabular-nums text-stone-500">
                                            {{ formatMyr(housemate.amountSen) }}
                                        </p>
                                    </div>
                                </div>

                                <span
                                    v-if="housemate.status === 'paid'"
                                    class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700"
                                >
                                    Paid
                                </span>
                                <button
                                    v-else-if="housemate.status === 'verify'"
                                    type="button"
                                    class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700 transition hover:bg-sky-100"
                                    @click="verifySlip(housemate.id)"
                                >
                                    Verify slip
                                </button>
                                <span
                                    v-else
                                    class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700"
                                >
                                    Pending
                                </span>
                            </li>
                        </ul>

                        <div
                            class="absolute -bottom-3 left-4 z-10 max-w-[14rem] rounded-xl border border-stone-200 bg-white px-3 py-2 shadow-soft sm:left-6"
                        >
                            <p class="text-xs font-semibold text-stone-900">Batch receipt uploads</p>
                            <p class="mt-0.5 text-xs leading-snug text-stone-500">
                                Drop slips once—everyone stays aligned.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="mt-24 border-t border-stone-200 pt-12 sm:mt-28">
                <div class="mb-8 max-w-xl">
                    <h2 class="font-display text-2xl font-bold tracking-[-0.02em] text-stone-900">
                        How it works
                    </h2>
                    <p class="mt-2 text-stone-600">
                        Three quiet steps from shared bills to a settled month.
                    </p>
                </div>

                <ol class="grid grid-cols-1 gap-8 sm:grid-cols-3 sm:gap-0">
                    <li class="sm:border-r sm:border-stone-200 sm:pr-8">
                        <p class="font-display text-sm font-bold tracking-[-0.02em] text-stone-400">
                            01
                        </p>
                        <h3 class="mt-2 font-display text-lg font-bold tracking-[-0.02em] text-stone-900">
                            Log once
                        </h3>
                        <p class="mt-2 text-sm leading-6 text-stone-600">
                            Add rent and utilities for the month. Rumah splits shares across
                            housemates automatically.
                        </p>
                    </li>
                    <li class="sm:border-r sm:border-stone-200 sm:px-8">
                        <p class="font-display text-sm font-bold tracking-[-0.02em] text-stone-400">
                            02
                        </p>
                        <h3 class="mt-2 font-display text-lg font-bold tracking-[-0.02em] text-stone-900">
                            Upload proof
                        </h3>
                        <p class="mt-2 text-sm leading-6 text-stone-600">
                            Housemates pay outside the app, then upload receipts so everyone can
                            verify settlement.
                        </p>
                    </li>
                    <li class="sm:pl-8">
                        <p class="font-display text-sm font-bold tracking-[-0.02em] text-stone-400">
                            03
                        </p>
                        <h3 class="mt-2 font-display text-lg font-bold tracking-[-0.02em] text-stone-900">
                            Stay aligned
                        </h3>
                        <p class="mt-2 text-sm leading-6 text-stone-600">
                            See who’s paid, who’s pending, and what’s left—without chasing
                            spreadsheets or group chats.
                        </p>
                    </li>
                </ol>
            </section>
        </main>
    </div>
</template>
