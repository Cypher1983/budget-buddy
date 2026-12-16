<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';

defineProps({
    appName: {
        type: String,
        required: true,
    },
});

const showPassword = ref(false);
const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Sign in" />

    <main class="grid min-h-screen bg-white text-slate-900 lg:grid-cols-[1.05fr_0.95fr]">
        <section class="relative hidden overflow-hidden bg-indigo-950 px-12 py-10 text-white lg:flex lg:flex-col lg:justify-between xl:px-20">
            <div class="absolute -right-32 -top-28 h-96 w-96 rounded-full border border-white/10"></div>
            <div class="absolute -right-16 -top-12 h-64 w-64 rounded-full border border-white/10"></div>

            <a href="/" class="relative flex items-center gap-3 text-lg font-semibold tracking-tight">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-white text-indigo-950">
                    <svg viewBox="0 0 24 24" fill="none" class="h-6 w-6" aria-hidden="true">
                        <path d="M4 17.5 9.2 12l3.4 3.2L20 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        <path d="M15.5 7.5H20V12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </span>
                {{ appName }}
            </a>

            <div class="relative max-w-xl pb-8">
                <div class="mb-8 flex h-16 w-16 items-center justify-center rounded-2xl border border-white/15 bg-white/10">
                    <svg viewBox="0 0 24 24" fill="none" class="h-8 w-8" aria-hidden="true">
                        <path d="M4 19V5m0 14h16M8 15v-3m4 3V8m4 7v-5m4 5V6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </div>
                <p class="text-sm font-semibold uppercase tracking-[0.22em] text-indigo-200">A clearer view of your money</p>
                <h1 class="mt-4 text-4xl font-semibold leading-tight tracking-tight xl:text-5xl">Make room for what matters.</h1>
                <p class="mt-5 max-w-lg text-lg leading-8 text-indigo-100/75">
                    Sign in to see your budget, stay on top of spending, and keep your plans moving forward.
                </p>

                <div class="mt-10 rounded-2xl border border-white/15 bg-white/[0.07] p-5 backdrop-blur-sm">
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-indigo-100/80">Monthly overview</span>
                        <span class="rounded-full bg-emerald-300/15 px-2.5 py-1 text-xs font-medium text-emerald-200">On track</span>
                    </div>
                    <div class="mt-5 flex items-end justify-between">
                        <div>
                            <p class="text-xs text-indigo-100/60">Available to plan</p>
                            <p class="mt-1 text-2xl font-semibold">Your finances, in focus</p>
                        </div>
                        <svg viewBox="0 0 110 42" fill="none" class="h-10 w-24 text-indigo-200" aria-hidden="true">
                            <path d="M2 34 19 25l16 5 18-17 16 9 17-16 22 5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </div>
                    <div class="mt-5 h-1.5 overflow-hidden rounded-full bg-white/15">
                        <div class="h-full w-2/3 rounded-full bg-indigo-200"></div>
                    </div>
                </div>
            </div>

            <p class="relative text-sm text-indigo-200/60">A calmer way to plan your next step.</p>
        </section>

        <section class="flex min-h-screen items-center justify-center px-6 py-12 sm:px-10 lg:px-12">
            <div class="w-full max-w-md">
                <a href="/" class="mb-12 flex items-center gap-3 text-base font-semibold tracking-tight text-slate-900 lg:hidden">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-indigo-950 text-white">
                        <svg viewBox="0 0 24 24" fill="none" class="h-6 w-6" aria-hidden="true">
                            <path d="M4 17.5 9.2 12l3.4 3.2L20 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            <path d="M15.5 7.5H20V12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </span>
                    {{ appName }}
                </a>

                <div class="mb-9">
                    <p class="text-sm font-semibold text-indigo-700">Welcome back</p>
                    <h2 class="mt-2 text-3xl font-semibold tracking-tight text-slate-950">Sign in to your account</h2>
                    <p class="mt-3 text-sm leading-6 text-slate-500">Enter your details to continue to your budget.</p>
                </div>

                <form class="space-y-5" @submit.prevent="submit">
                    <div>
                        <label for="email" class="mb-2 block text-sm font-medium text-slate-700">Email address</label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            name="email"
                            autocomplete="username"
                            required
                            autofocus
                            :aria-invalid="Boolean(form.errors.email)"
                            aria-describedby="email-error"
                            class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-950 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10"
                            placeholder="you@example.com"
                        >
                        <p v-if="form.errors.email" id="email-error" class="mt-2 text-sm text-rose-600" role="alert">{{ form.errors.email }}</p>
                    </div>

                    <div>
                        <div class="mb-2 flex items-center justify-between">
                            <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
                        </div>
                        <div class="relative">
                            <input
                                id="password"
                                v-model="form.password"
                                :type="showPassword ? 'text' : 'password'"
                                name="password"
                                autocomplete="current-password"
                                required
                                :aria-invalid="Boolean(form.errors.password)"
                                aria-describedby="password-error"
                                class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 pr-16 text-sm text-slate-950 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10"
                                placeholder="Enter your password"
                            >
                            <button
                                type="button"
                                class="absolute inset-y-0 right-0 px-4 text-sm font-medium text-slate-500 hover:text-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600"
                                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                @click="showPassword = !showPassword"
                            >
                                {{ showPassword ? 'Hide' : 'Show' }}
                            </button>
                        </div>
                        <p v-if="form.errors.password" id="password-error" class="mt-2 text-sm text-rose-600" role="alert">{{ form.errors.password }}</p>
                    </div>

                    <label class="flex w-fit cursor-pointer items-center gap-2.5 text-sm text-slate-600">
                        <input v-model="form.remember" type="checkbox" name="remember" class="h-4 w-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600">
                        Remember me
                    </label>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-700 px-4 py-3.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-800 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-600/25 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        <svg v-if="form.processing" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" />
                            <path class="opacity-90" fill="currentColor" d="M12 3a9 9 0 0 1 9 9h-3a6 6 0 0 0-6-6V3Z" />
                        </svg>
                        {{ form.processing ? 'Signing in…' : 'Sign in' }}
                    </button>
                </form>

                <p class="mt-8 text-center text-xs leading-5 text-slate-400">Your financial information stays private and secure.</p>
            </div>
        </section>
    </main>
</template>
