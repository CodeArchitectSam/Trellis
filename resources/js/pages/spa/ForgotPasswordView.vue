<script setup lang="ts">
import { ref } from 'vue';
import { api, apiErrorMessage } from '@/lib/api';

const email = ref('');
const loading = ref(false);
const error = ref<string | null>(null);
const sentMessage = ref<string | null>(null);

async function submit(): Promise<void> {
    if (loading.value) {
        return;
    }

    loading.value = true;
    error.value = null;
    sentMessage.value = null;

    try {
        const response = await api.post<{ message: string }>(
            '/forgot-password',
            { email: email.value.trim() },
        );
        sentMessage.value = response.message;
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div
        class="flex min-h-screen items-center justify-center bg-[#FAF9F6] px-4 py-12 text-[#292524]"
    >
        <div class="w-full max-w-md">
            <div class="mb-8 text-center">
                <div
                    class="mx-auto mb-4 flex size-12 items-center justify-center rounded-2xl bg-[#D8CCF8] text-xl font-semibold text-[#3B2874]"
                >
                    T
                </div>
                <h1
                    class="text-2xl font-semibold tracking-tight text-[#3B2874]"
                >
                    Forgot your password?
                </h1>
                <p class="mt-2 text-sm text-[#78716C]">
                    Enter your email and we’ll send you a reset link.
                </p>
            </div>

            <div
                class="rounded-2xl border border-[#E6E2DA] bg-white p-6 shadow-[0_12px_40px_rgba(59,40,116,0.08)] sm:p-8"
            >
                <form class="space-y-5" @submit.prevent="submit">
                    <div
                        v-if="error"
                        class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
                        role="alert"
                    >
                        {{ error }}
                    </div>

                    <div
                        v-if="sentMessage"
                        class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"
                        role="status"
                    >
                        {{ sentMessage }}
                    </div>

                    <div class="space-y-2">
                        <label for="forgot-email" class="text-sm font-medium">
                            Email address
                        </label>
                        <input
                            id="forgot-email"
                            v-model="email"
                            type="email"
                            autocomplete="email"
                            required
                            autofocus
                            placeholder="you@example.com"
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 text-sm transition outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <button
                        type="submit"
                        :disabled="loading"
                        class="flex h-11 w-full items-center justify-center rounded-xl bg-[#D8CCF8] px-4 text-sm font-semibold text-[#3B2874] transition hover:bg-[#CBBBF3] disabled:opacity-60"
                    >
                        {{ loading ? 'Sending…' : 'Send reset link' }}
                    </button>
                </form>
            </div>

            <p class="mt-6 text-center text-sm text-[#78716C]">
                Remembered it?
                <RouterLink
                    to="/login"
                    class="font-semibold text-[#5B4699] hover:underline"
                >
                    Back to log in
                </RouterLink>
            </p>
        </div>
    </div>
</template>
