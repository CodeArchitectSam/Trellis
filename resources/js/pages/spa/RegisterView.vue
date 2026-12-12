<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { apiErrorMessage } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const name = ref('');
const email = ref(
    typeof route.query.email === 'string' ? route.query.email : '',
);
const password = ref('');
const passwordConfirmation = ref('');
const loading = ref(false);
const error = ref<string | null>(null);

async function submit(): Promise<void> {
    if (loading.value) {
        return;
    }

    loading.value = true;
    error.value = null;

    try {
        await auth.register(
            name.value.trim(),
            email.value.trim(),
            password.value,
            passwordConfirmation.value,
        );
        await router.push('/');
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
                    Create your workspace
                </h1>
                <p class="mt-2 text-sm text-[#78716C]">
                    Start with an account. We’ll create your first workspace
                    automatically.
                </p>
            </div>

            <div
                class="rounded-2xl border border-[#E6E2DA] bg-[#FFFFFF] p-6 shadow-[0_12px_40px_rgba(59,40,116,0.08)] sm:p-8"
            >
                <form class="space-y-4" @submit.prevent="submit">
                    <div
                        v-if="error"
                        class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
                        role="alert"
                    >
                        {{ error }}
                    </div>

                    <div class="space-y-2">
                        <label for="register-name" class="text-sm font-medium">
                            Full name
                        </label>
                        <input
                            id="register-name"
                            v-model="name"
                            type="text"
                            autocomplete="name"
                            required
                            autofocus
                            placeholder="Alex Morgan"
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 text-sm transition outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <div class="space-y-2">
                        <label for="register-email" class="text-sm font-medium">
                            Email address
                        </label>
                        <input
                            id="register-email"
                            v-model="email"
                            type="email"
                            autocomplete="email"
                            required
                            placeholder="you@example.com"
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 text-sm transition outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <div class="space-y-2">
                        <label
                            for="register-password"
                            class="text-sm font-medium"
                        >
                            Password
                        </label>
                        <input
                            id="register-password"
                            v-model="password"
                            type="password"
                            autocomplete="new-password"
                            required
                            placeholder="Choose a secure password"
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 text-sm transition outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <div class="space-y-2">
                        <label
                            for="register-password-confirmation"
                            class="text-sm font-medium"
                        >
                            Confirm password
                        </label>
                        <input
                            id="register-password-confirmation"
                            v-model="passwordConfirmation"
                            type="password"
                            autocomplete="new-password"
                            required
                            placeholder="Repeat your password"
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 text-sm transition outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <button
                        type="submit"
                        :disabled="loading"
                        class="flex h-11 w-full items-center justify-center rounded-xl bg-[#D8CCF8] px-4 text-sm font-semibold text-[#3B2874] transition hover:bg-[#CBBBF3] focus:ring-4 focus:ring-[#EDE8FC] focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        {{ loading ? 'Creating account…' : 'Create account' }}
                    </button>
                </form>
            </div>

            <p class="mt-6 text-center text-sm text-[#78716C]">
                Already have an account?
                <RouterLink
                    to="/login"
                    class="font-semibold text-[#5B4699] hover:underline"
                >
                    Log in
                </RouterLink>
            </p>
        </div>
    </div>
</template>
