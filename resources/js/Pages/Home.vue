<script setup>
defineProps({
    appName: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <main class="flex min-h-screen items-center justify-center bg-slate-50 px-6 py-16 text-slate-900">
        <section class="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white p-8 shadow-sm sm:p-12">
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-indigo-600">Laravel · Inertia · Vue · Tailwind</p>
            <h1 class="mt-5 text-4xl font-bold tracking-tight sm:text-5xl">{{ appName }} is ready.</h1>
            <p class="mt-4 max-w-xl text-lg leading-8 text-slate-600">
                Your VILT application is connected. Build your first page in
                <code class="rounded bg-slate-100 px-1.5 py-0.5 text-base">resources/js/Pages</code>.
            </p>
            <div class="mt-8 flex flex-wrap gap-3 text-sm font-medium text-slate-700">
                <span class="rounded-full bg-slate-100 px-4 py-2">Laravel backend</span>
                <span class="rounded-full bg-slate-100 px-4 py-2">Inertia navigation</span>
                <span class="rounded-full bg-slate-100 px-4 py-2">Vue components</span>
                <span class="rounded-full bg-slate-100 px-4 py-2">Tailwind CSS</span>
            </div>
        </section>
    </main>
</template>
