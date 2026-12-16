<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    appName: {
        type: String,
        required: true,
    },
});

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const fields = [
    { id: 'current_password', label: 'Current password', autocomplete: 'current-password' },
    { id: 'password', label: 'New password', autocomplete: 'new-password', hint: 'At least 12 characters. Passwords found in known data breaches are rejected.' },
    { id: 'password_confirmation', label: 'Confirm new password', autocomplete: 'new-password' },
];

function submit() {
    form.put('/account/password', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head title="Change password" />

    <main class="min-h-screen bg-[#0a2540] text-white">
        <div class="mx-auto max-w-md px-4 py-10 sm:px-6">
            <Link href="/dashboard" class="text-sm text-[#a9c1dc] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8fd3ff]">
                &larr; Back to {{ appName }}
            </Link>

            <h1 class="mt-6 text-3xl font-light tracking-tight">Change password</h1>
            <p class="mt-2 text-sm text-[#a9c1dc]">
                Other devices that used "Remember me" will be signed out.
            </p>

            <p
                v-if="form.recentlySuccessful"
                class="mt-6 rounded-xl border border-emerald-300/40 bg-emerald-950/40 p-4 text-sm text-emerald-100"
                role="status"
            >
                Password updated.
            </p>

            <form class="mt-8 space-y-5" @submit.prevent="submit">
                <div v-for="field in fields" :key="field.id">
                    <label :for="field.id" class="mb-2 block text-sm font-medium text-[#a9c1dc]">{{ field.label }}</label>
                    <input
                        :id="field.id"
                        v-model="form[field.id]"
                        type="password"
                        :name="field.id"
                        :autocomplete="field.autocomplete"
                        required
                        :aria-invalid="Boolean(form.errors[field.id])"
                        :aria-describedby="[field.hint ? `${field.id}-help` : null, form.errors[field.id] ? `${field.id}-error` : null].filter(Boolean).join(' ') || undefined"
                        class="block h-11 w-full rounded-lg border border-[#24497a] bg-[#10305a] px-3 text-white focus:border-[#8fd3ff] focus:outline-none"
                    >
                    <p v-if="field.hint" :id="`${field.id}-help`" class="mt-2 text-xs text-[#a9c1dc]">{{ field.hint }}</p>
                    <p v-if="form.errors[field.id]" :id="`${field.id}-error`" class="mt-2 text-sm text-rose-300" role="alert">
                        {{ form.errors[field.id] }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="h-11 w-full rounded-lg bg-[#8fd3ff] px-4 text-sm font-semibold text-[#0a2540] hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:opacity-60"
                >
                    {{ form.processing ? 'Saving…' : 'Update password' }}
                </button>
            </form>
        </div>
    </main>
</template>
