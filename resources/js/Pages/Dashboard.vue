<script setup>
import { Head, router } from '@inertiajs/vue3';

defineProps({
    user: {
        type: Object,
        required: true,
    },
});
</script>

<template>
    <Head title="Dashboard" />

    <main class="min-h-screen bg-slate-50 text-slate-900">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
                <a href="/dashboard" class="flex items-center gap-3 font-semibold tracking-tight">
                    <span class="grid h-9 w-9 place-items-center rounded-xl bg-indigo-950 text-white">
                        <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5" aria-hidden="true">
                            <path d="M4 17.5 9.2 12l3.4 3.2L20 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            <path d="M15.5 7.5H20V12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </span>
                    Budget Planner
                </a>
                <div class="flex items-center gap-4">
                    <span class="hidden text-sm text-slate-600 sm:inline">{{ user.name }}</span>
                    <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="router.post('/logout')">
                        Sign out
                    </button>
                </div>
            </div>
        </header>
        <section class="mx-auto max-w-6xl px-6 py-16">
            <p class="text-sm font-medium text-indigo-700">Your account</p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight">Welcome, {{ user.name }}.</h1>
            <p class="mt-3 text-slate-600">You’re signed in as {{ user.email }}. Your budget workspace is ready.</p>
        </section>
    </main>
</template>
