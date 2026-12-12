<script setup lang="ts">
import { ref, watch } from 'vue';
import { X } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { api, apiErrorMessage } from '@/lib/api';
import { useAuthStore, type WorkspaceSummary } from '@/stores/auth';

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    created: [workspace: WorkspaceSummary];
}>();

const auth = useAuthStore();

const name = ref('');
const description = ref('');
const loading = ref(false);
const error = ref<string | null>(null);

watch(
    () => props.open,
    (open) => {
        if (open) {
            name.value = '';
            description.value = '';
            error.value = null;
        }
    },
);

function close(): void {
    emit('update:open', false);
}

async function submit(): Promise<void> {
    if (loading.value) {
        return;
    }

    loading.value = true;
    error.value = null;

    try {
        const response = await api.post<{ data: WorkspaceSummary }>(
            '/workspaces',
            {
                name: name.value.trim(),
                description: description.value.trim() || null,
            },
        );

        await auth.fetchUser();
        toast.success(`Workspace "${response.data.name}" created`);
        emit('created', response.data);
        close();
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-[#292524]/35 px-4 backdrop-blur-sm"
            @mousedown.self="close"
        >
            <div
                class="w-full max-w-md rounded-2xl border border-[#E6E2DA] bg-white p-6 shadow-2xl"
            >
                <div class="mb-5 flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-[#3B2874]">
                            Create a workspace
                        </h2>
                        <p class="mt-1 text-sm text-[#78716C]">
                            Group related projects and invite teammates to
                            collaborate.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-[#78716C] hover:bg-[#F3F1ED]"
                        aria-label="Close"
                        @click="close"
                    >
                        <X class="size-5" />
                    </button>
                </div>

                <form class="space-y-4" @submit.prevent="submit">
                    <div
                        v-if="error"
                        class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
                        role="alert"
                    >
                        {{ error }}
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="new-workspace-name"
                            class="text-sm font-medium"
                        >
                            Workspace name
                        </label>
                        <input
                            id="new-workspace-name"
                            v-model="name"
                            required
                            minlength="2"
                            maxlength="120"
                            autofocus
                            placeholder="Acme Engineering"
                            class="h-10 w-full rounded-xl border border-[#E6E2DA] px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="new-workspace-description"
                            class="text-sm font-medium"
                        >
                            Description
                            <span class="font-normal text-[#A8A29E]"
                                >(optional)</span
                            >
                        </label>
                        <textarea
                            id="new-workspace-description"
                            v-model="description"
                            rows="3"
                            maxlength="2000"
                            class="w-full rounded-xl border border-[#E6E2DA] px-3 py-2 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            class="h-10 rounded-xl border border-[#E6E2DA] px-4 text-sm font-medium hover:bg-[#F3F1ED]"
                            @click="close"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="loading || name.trim().length < 2"
                            class="h-10 rounded-xl bg-[#D8CCF8] px-4 text-sm font-semibold text-[#3B2874] hover:bg-[#CBBBF3] disabled:opacity-60"
                        >
                            {{ loading ? 'Creating…' : 'Create workspace' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
