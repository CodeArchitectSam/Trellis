<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { apiErrorMessage } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const email = ref('');
const password = ref('');
const loading = ref(false);
const error = ref<string | null>(null);

async function submit(): Promise<void> {
    if (loading.value) {
        return;
    }

    loading.value = true;
    error.value = null;

    try {
        await auth.login(email.value.trim(), password.value);
        const redirect = route.query.redirect;
        const destination =
            typeof redirect === 'string' && redirect.startsWith('/')
                ? redirect
                : '/';
        await router.push(destination);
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
                    Welcome back
                </h1>
                <p class="mt-2 text-sm text-[#78716C]">
                    Log in to plan sprints and keep your projects moving.
                </p>
            </div>

            <div
                class="rounded-2xl border border-[#E6E2DA] bg-[#FFFFFF] p-6 shadow-[0_12px_40px_rgba(59,40,116,0.08)] sm:p-8"
            >
                <form class="space-y-5" @submit.prevent="submit">
                    <div
                        v-if="error"
                        class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
                        role="alert"
                    >
                        {{ error }}
                    </div>

                    <div class="space-y-2">
                        <label for="login-email" class="text-sm font-medium">
                            Email address
                        </label>
                        <input
                            id="login-email"
                            v-model="email"
                            type="email"
                            autocomplete="email"
                            required
                            autofocus
                            placeholder="you@example.com"
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 text-sm transition outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <label
                                for="login-password"
                                class="text-sm font-medium"
                            >
                                Password
                            </label>
                            <RouterLink
                                to="/auth/forgot-password"
                                class="text-xs font-medium text-[#5B4699] hover:underline"
                            >
                                Forgot password?
                            </RouterLink>
                        </div>
                        <input
                            id="login-password"
                            v-model="password"
                            type="password"
                            autocomplete="current-password"
                            required
                            placeholder="Your password"
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 text-sm transition outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <button
                        type="submit"
                        :disabled="loading"
                        class="flex h-11 w-full items-center justify-center rounded-xl bg-[#D8CCF8] px-4 text-sm font-semibold text-[#3B2874] transition hover:bg-[#CBBBF3] focus:ring-4 focus:ring-[#EDE8FC] focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        {{ loading ? 'Logging in…' : 'Log in' }}
                    </button>
                </form>
            </div>

            <p class="mt-6 text-center text-sm text-[#78716C]">
                New to Trellis?
                <RouterLink
                    to="/register"
                    class="font-semibold text-[#5B4699] hover:underline"
                >
                    Create an account
                </RouterLink>
            </p>
        </div>
    </div>
</template>
