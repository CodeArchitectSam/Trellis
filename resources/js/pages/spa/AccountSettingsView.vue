<script setup lang="ts">
import { ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { KeyRound, Save, Trash2, UserCog } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import { useAuthStore, type AuthUser } from '@/stores/auth';

const auth = useAuthStore();
const router = useRouter();

const deleteOpen = ref(false);
const deletePassword = ref('');
const deletingAccount = ref(false);
const deleteError = ref<string | null>(null);

const profileForm = ref({
    name: auth.user?.name ?? '',
    email: auth.user?.email ?? '',
});
const savingProfile = ref(false);
const profileError = ref<string | null>(null);

const passwordForm = ref({
    current_password: '',
    password: '',
    password_confirmation: '',
});
const savingPassword = ref(false);
const passwordError = ref<string | null>(null);

watch(
    () => auth.user,
    (user) => {
        if (user !== null) {
            profileForm.value = {
                name: user.name,
                email: user.email,
            };
        }
    },
    { immediate: true },
);

async function saveProfile(): Promise<void> {
    if (savingProfile.value) {
        return;
    }

    savingProfile.value = true;
    profileError.value = null;

    try {
        const response = await api.patch<{ data: AuthUser }>('/user', {
            name: profileForm.value.name.trim(),
            email: profileForm.value.email.trim(),
        });

        auth.user = response.data;
        toast.success('Profile updated');
    } catch (caught) {
        profileError.value = apiErrorMessage(caught);
    } finally {
        savingProfile.value = false;
    }
}

async function savePassword(): Promise<void> {
    if (savingPassword.value) {
        return;
    }

    savingPassword.value = true;
    passwordError.value = null;

    try {
        await api.put('/user/password', {
            current_password: passwordForm.value.current_password,
            password: passwordForm.value.password,
            password_confirmation: passwordForm.value.password_confirmation,
        });

        passwordForm.value = {
            current_password: '',
            password: '',
            password_confirmation: '',
        };
        toast.success('Password updated');
    } catch (caught) {
        passwordError.value = apiErrorMessage(caught);
    } finally {
        savingPassword.value = false;
    }
}

async function confirmDeleteAccount(): Promise<void> {
    if (deletingAccount.value || deletePassword.value === '') {
        return;
    }

    deletingAccount.value = true;
    deleteError.value = null;

    try {
        await api.delete('/user', { password: deletePassword.value });
        deleteOpen.value = false;
        auth.clear();
        toast.success('Account deleted');
        await router.replace('/login');
    } catch (caught) {
        deleteError.value = apiErrorMessage(caught);
    } finally {
        deletingAccount.value = false;
    }
}
</script>

<template>
    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 p-4 sm:p-6">
        <div>
            <h1 class="text-xl font-semibold text-[#3B2874]">
                Account settings
            </h1>
            <p class="mt-1 text-sm text-[#78716C]">
                Manage your personal profile and password across all workspaces.
            </p>
        </div>

        <section class="rounded-2xl border border-[#E6E2DA] bg-white">
            <div class="border-b border-[#E6E2DA] px-5 py-4">
                <div class="flex items-center gap-2">
                    <UserCog class="size-4 text-[#5B4699]" />
                    <h2 class="font-semibold text-[#3B2874]">
                        Profile information
                    </h2>
                </div>
                <p class="mt-1 text-sm text-[#78716C]">
                    Update the display name and email address shown to your
                    team.
                </p>
            </div>

            <form class="space-y-4 p-5" @submit.prevent="saveProfile">
                <p
                    v-if="profileError"
                    class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700"
                    role="alert"
                >
                    {{ profileError }}
                </p>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label for="account-name" class="text-xs font-medium">
                            Full name
                        </label>
                        <Input
                            id="account-name"
                            v-model="profileForm.name"
                            required
                            maxlength="255"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <label for="account-email" class="text-xs font-medium">
                            Email address
                        </label>
                        <Input
                            id="account-email"
                            v-model="profileForm.email"
                            type="email"
                            required
                            maxlength="255"
                        />
                    </div>
                </div>

                <div class="flex justify-end">
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="
                            savingProfile ||
                            profileForm.name.trim() === '' ||
                            profileForm.email.trim() === ''
                        "
                    >
                        <Spinner v-if="savingProfile" class="size-3.5" />
                        <Save v-else class="size-3.5" />
                        Save profile
                    </Button>
                </div>
            </form>
        </section>

        <section class="rounded-2xl border border-[#E6E2DA] bg-white">
            <div class="border-b border-[#E6E2DA] px-5 py-4">
                <div class="flex items-center gap-2">
                    <KeyRound class="size-4 text-[#5B4699]" />
                    <h2 class="font-semibold text-[#3B2874]">
                        Change password
                    </h2>
                </div>
                <p class="mt-1 text-sm text-[#78716C]">
                    Use a strong, unique password to keep your account secure.
                </p>
            </div>

            <form class="space-y-4 p-5" @submit.prevent="savePassword">
                <p
                    v-if="passwordError"
                    class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700"
                    role="alert"
                >
                    {{ passwordError }}
                </p>

                <div class="space-y-1.5">
                    <label
                        for="account-current-password"
                        class="text-xs font-medium"
                    >
                        Current password
                    </label>
                    <Input
                        id="account-current-password"
                        v-model="passwordForm.current_password"
                        type="password"
                        autocomplete="current-password"
                        required
                    />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label
                            for="account-new-password"
                            class="text-xs font-medium"
                        >
                            New password
                        </label>
                        <Input
                            id="account-new-password"
                            v-model="passwordForm.password"
                            type="password"
                            autocomplete="new-password"
                            required
                        />
                    </div>
                    <div class="space-y-1.5">
                        <label
                            for="account-confirm-password"
                            class="text-xs font-medium"
                        >
                            Confirm new password
                        </label>
                        <Input
                            id="account-confirm-password"
                            v-model="passwordForm.password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            required
                        />
                    </div>
                </div>

                <div class="flex justify-end">
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="
                            savingPassword ||
                            passwordForm.current_password === '' ||
                            passwordForm.password === '' ||
                            passwordForm.password_confirmation === ''
                        "
                    >
                        <Spinner v-if="savingPassword" class="size-3.5" />
                        Update password
                    </Button>
                </div>
            </form>
        </section>

        <section class="rounded-2xl border border-red-200 bg-white">
            <div
                class="flex flex-wrap items-center justify-between gap-4 px-5 py-4"
            >
                <div>
                    <h2 class="font-semibold text-red-700">Danger zone</h2>
                    <p class="mt-1 text-sm text-[#78716C]">
                        Permanently delete your user account and revoke all
                        active sessions.
                    </p>
                </div>
                <Button
                    type="button"
                    variant="destructive"
                    size="sm"
                    @click="
                        deletePassword = '';
                        deleteError = null;
                        deleteOpen = true;
                    "
                >
                    <Trash2 class="size-4" />
                    Delete account
                </Button>
            </div>
        </section>
    </div>

    <Dialog v-model:open="deleteOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Delete your account?</DialogTitle>
                <DialogDescription>
                    Enter your current password to permanently delete your
                    account. This cannot be undone.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-2">
                <p
                    v-if="deleteError"
                    class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700"
                    role="alert"
                >
                    {{ deleteError }}
                </p>
                <label
                    for="delete-account-password"
                    class="text-xs font-medium"
                >
                    Current password
                </label>
                <Input
                    id="delete-account-password"
                    v-model="deletePassword"
                    type="password"
                    autocomplete="current-password"
                />
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="deletingAccount"
                    @click="deleteOpen = false"
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="deletingAccount || deletePassword === ''"
                    @click="confirmDeleteAccount"
                >
                    <Spinner v-if="deletingAccount" class="size-4" />
                    Delete account
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
