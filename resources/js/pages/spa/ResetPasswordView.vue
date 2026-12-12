<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { toast } from 'vue-sonner';
import { api, apiErrorMessage } from '@/lib/api';

const route = useRoute();
const router = useRouter();

const token = ref(
    typeof route.query.token === 'string' ? route.query.token : '',
);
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
        const response = await api.post<{ message: string }>(
            '/reset-password',
            {
                token: token.value.trim(),
                email: email.value.trim(),
                password: password.value,
                password_confirmation: passwordConfirmation.value,
            },
        );
        toast.success(response.message);
        await router.push('/login');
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
                    Choose a new password
                </h1>
                <p class="mt-2 text-sm text-[#78716C]">
                    Set a new password for your Trellis account.
                </p>
            </div>

            <div
                class="rounded-2xl border border-[#E6E2DA] bg-white p-6 shadow-[0_12px_40px_rgba(59,40,116,0.08)] sm:p-8"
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
                        <label for="reset-email" class="text-sm font-medium">
                            Email address
                        </label>
                        <input
                            id="reset-email"
                            v-model="email"
                            type="email"
                            autocomplete="email"
                            required
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <div class="space-y-2">
                        <label for="reset-token" class="text-sm font-medium">
                            Reset token
                        </label>
                        <input
                            id="reset-token"
                            v-model="token"
                            type="text"
                            required
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 font-mono text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <div class="space-y-2">
                        <label for="reset-password" class="text-sm font-medium">
                            New password
                        </label>
                        <input
                            id="reset-password"
                            v-model="password"
                            type="password"
                            autocomplete="new-password"
                            required
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <div class="space-y-2">
                        <label
                            for="reset-password-confirmation"
                            class="text-sm font-medium"
                        >
                            Confirm new password
                        </label>
                        <input
                            id="reset-password-confirmation"
                            v-model="passwordConfirmation"
                            type="password"
                            autocomplete="new-password"
                            required
                            class="h-11 w-full rounded-xl border border-[#E6E2DA] bg-white px-3.5 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <button
                        type="submit"
                        :disabled="loading"
                        class="flex h-11 w-full items-center justify-center rounded-xl bg-[#D8CCF8] px-4 text-sm font-semibold text-[#3B2874] transition hover:bg-[#CBBBF3] disabled:opacity-60"
                    >
                        {{ loading ? 'Resetting…' : 'Reset password' }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>
