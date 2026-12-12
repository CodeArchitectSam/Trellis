<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { apiErrorMessage } from '@/lib/api';
import { findFirstProject } from '@/lib/workspace';
import { useAuthStore } from '@/stores/auth';

const router = useRouter();
const auth = useAuthStore();
const error = ref<string | null>(null);

onMounted(async () => {
    try {
        const match = await findFirstProject(auth.workspaces);

        if (match === null) {
            await router.replace('/setup');

            return;
        }

        auth.setActiveWorkspace(match.workspace.id);
        auth.setActiveProject(match.project.id);
        await router.replace(`/projects/${match.project.id}/board`);
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    }
});
</script>

<template>
    <div
        class="flex min-h-screen items-center justify-center bg-[#FAF9F6] px-6 text-center"
    >
        <div>
            <div
                class="mx-auto mb-4 size-10 animate-spin rounded-full border-4 border-[#EDE8FC] border-t-[#5B4699]"
            />
            <p v-if="error === null" class="text-sm text-[#78716C]">
                Opening your workspace…
            </p>
            <p v-else class="max-w-md text-sm text-red-700">{{ error }}</p>
        </div>
    </div>
</template>
