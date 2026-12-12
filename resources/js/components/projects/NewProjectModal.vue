<script setup lang="ts">
import { ref, watch } from 'vue';
import { X } from '@lucide/vue';
import { api, apiErrorMessage } from '@/lib/api';
import type { BoardProject } from '@/types/board';

const props = defineProps<{
    open: boolean;
    workspaceId: number;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    created: [project: BoardProject];
}>();

const name = ref('');
const key = ref('');
const description = ref('');
const loading = ref(false);
const error = ref<string | null>(null);

watch(
    () => props.open,
    (open) => {
        if (open) {
            name.value = '';
            key.value = '';
            description.value = '';
            error.value = null;
        }
    },
);

function close(): void {
    emit('update:open', false);
}

function suggestKey(): void {
    if (key.value !== '') {
        return;
    }

    key.value = name.value
        .replace(/[^A-Za-z0-9]/g, '')
        .slice(0, 6)
        .toUpperCase();
}

async function submit(): Promise<void> {
    if (loading.value) {
        return;
    }

    loading.value = true;
    error.value = null;

    try {
        const response = await api.post<{ data: BoardProject }>(
            `/workspaces/${props.workspaceId}/projects`,
            {
                name: name.value.trim(),
                key: key.value.trim().toUpperCase(),
                description: description.value.trim() || null,
            },
        );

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
                            Create a project
                        </h2>
                        <p class="mt-1 text-sm text-[#78716C]">
                            A default software workflow will be added
                            automatically.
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
                            for="new-project-name"
                            class="text-sm font-medium"
                        >
                            Project name
                        </label>
                        <input
                            id="new-project-name"
                            v-model="name"
                            required
                            minlength="2"
                            autofocus
                            class="h-10 w-full rounded-xl border border-[#E6E2DA] px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                            @blur="suggestKey"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="new-project-key"
                            class="text-sm font-medium"
                        >
                            Project key
                        </label>
                        <input
                            id="new-project-key"
                            v-model="key"
                            required
                            maxlength="10"
                            pattern="[A-Za-z][A-Za-z0-9]*"
                            placeholder="PROJ"
                            class="h-10 w-full rounded-xl border border-[#E6E2DA] px-3 font-mono text-sm uppercase outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="new-project-description"
                            class="text-sm font-medium"
                        >
                            Description
                        </label>
                        <textarea
                            id="new-project-description"
                            v-model="description"
                            rows="3"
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
                            :disabled="loading"
                            class="h-10 rounded-xl bg-[#D8CCF8] px-4 text-sm font-semibold text-[#3B2874] hover:bg-[#CBBBF3] disabled:opacity-60"
                        >
                            {{ loading ? 'Creating…' : 'Create project' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
