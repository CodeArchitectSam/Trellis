<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, apiErrorMessage } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import type { BoardProject } from '@/types/board';
import type { WorkspaceSummary } from '@/stores/auth';

const router = useRouter();
const auth = useAuthStore();

const workspaceName = ref('My workspace');
const projectName = ref('');
const projectKey = ref('');
const description = ref('');
const loading = ref(false);
const error = ref<string | null>(null);

const needsWorkspace = computed(() => auth.workspaces.length === 0);

function suggestKey(): void {
    if (projectKey.value !== '') {
        return;
    }

    projectKey.value = projectName.value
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
        let workspace: WorkspaceSummary | undefined = auth.workspaces[0];

        if (workspace === undefined) {
            const response = await api.post<{ data: WorkspaceSummary }>(
                '/workspaces',
                { name: workspaceName.value.trim() },
            );
            workspace = response.data;
            await auth.fetchUser();
        }

        const response = await api.post<{ data: BoardProject }>(
            `/workspaces/${workspace.id}/projects`,
            {
                name: projectName.value.trim(),
                key: projectKey.value.trim().toUpperCase(),
                description: description.value.trim() || null,
            },
        );

        auth.setActiveWorkspace(workspace.id);
        auth.setActiveProject(response.data.id);
        await router.push(`/projects/${response.data.id}/board`);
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
        <div
            class="w-full max-w-lg rounded-2xl border border-[#E6E2DA] bg-white p-6 shadow-[0_12px_40px_rgba(59,40,116,0.08)] sm:p-8"
        >
            <div class="mb-6">
                <div
                    class="mb-4 flex size-11 items-center justify-center rounded-2xl bg-[#EDE8FC] text-lg font-semibold text-[#5B4699]"
                >
                    T
                </div>
                <h1 class="text-2xl font-semibold text-[#3B2874]">
                    Let’s set up your first project
                </h1>
                <p class="mt-2 text-sm leading-6 text-[#78716C]">
                    A project gives your team a board, sprint backlog, epic
                    roadmap, and configurable workflow.
                </p>
            </div>

            <form class="space-y-4" @submit.prevent="submit">
                <div
                    v-if="error"
                    class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
                    role="alert"
                >
                    {{ error }}
                </div>

                <div v-if="needsWorkspace" class="space-y-2">
                    <label for="setup-workspace" class="text-sm font-medium">
                        Workspace name
                    </label>
                    <input
                        id="setup-workspace"
                        v-model="workspaceName"
                        required
                        class="h-11 w-full rounded-xl border border-[#E6E2DA] px-3.5 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                    />
                </div>

                <div class="space-y-2">
                    <label for="setup-project" class="text-sm font-medium">
                        Project name
                    </label>
                    <input
                        id="setup-project"
                        v-model="projectName"
                        required
                        minlength="2"
                        placeholder="Website relaunch"
                        class="h-11 w-full rounded-xl border border-[#E6E2DA] px-3.5 text-sm outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                        @blur="suggestKey"
                    />
                </div>

                <div class="space-y-2">
                    <label for="setup-key" class="text-sm font-medium">
                        Project key
                    </label>
                    <input
                        id="setup-key"
                        v-model="projectKey"
                        required
                        maxlength="10"
                        pattern="[A-Za-z][A-Za-z0-9]*"
                        placeholder="WEB"
                        class="h-11 w-full rounded-xl border border-[#E6E2DA] px-3.5 font-mono text-sm uppercase outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                    />
                    <p class="text-xs text-[#78716C]">
                        Used for issue keys such as WEB-1.
                    </p>
                </div>

                <div class="space-y-2">
                    <label for="setup-description" class="text-sm font-medium">
                        Description
                        <span class="font-normal text-[#A8A29E]"
                            >(optional)</span
                        >
                    </label>
                    <textarea
                        id="setup-description"
                        v-model="description"
                        rows="3"
                        class="w-full rounded-xl border border-[#E6E2DA] px-3.5 py-2.5 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                    />
                </div>

                <button
                    type="submit"
                    :disabled="loading"
                    class="flex h-11 w-full items-center justify-center rounded-xl bg-[#D8CCF8] px-4 text-sm font-semibold text-[#3B2874] transition hover:bg-[#CBBBF3] disabled:opacity-60"
                >
                    {{ loading ? 'Creating project…' : 'Create project' }}
                </button>
            </form>
        </div>
    </div>
</template>
