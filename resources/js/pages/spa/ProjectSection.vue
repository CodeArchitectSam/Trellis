<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BacklogView from '@/pages/Projects/BacklogView.vue';
import EpicsView from '@/pages/Projects/EpicsView.vue';
import IssueDetailView from '@/pages/Projects/IssueDetailView.vue';
import IssuesListView from '@/pages/Projects/IssuesListView.vue';
import ProjectBoardView from '@/pages/Projects/ProjectBoardView.vue';
import ProjectSettingsView from '@/pages/Projects/ProjectSettingsView.vue';
import ReportsView from '@/pages/Projects/ReportsView.vue';
import { api, apiErrorMessage } from '@/lib/api';
import type {
    BoardIssue,
    BoardProject,
    ProjectPermissions,
} from '@/types/board';

const DEFAULT_PERMISSIONS: ProjectPermissions = {
    can_view: true,
    can_manage: false,
    can_create_issues: true,
    can_manage_statuses: false,
    can_manage_custom_fields: false,
    can_manage_members: false,
};

const route = useRoute();
const router = useRouter();
const project = ref<BoardProject | null>(null);
const canManage = ref(false);
const permissions = ref<ProjectPermissions>({ ...DEFAULT_PERMISSIONS });
const loading = ref(true);
const error = ref<string | null>(null);
const reloadKey = ref(0);

const section = computed(() => String(route.meta.section ?? 'board'));

async function loadProject(projectId: number): Promise<void> {
    loading.value = true;
    error.value = null;
    project.value = null;

    try {
        const response = await api.get<{
            data: BoardProject;
            meta: {
                can_manage: boolean;
                permissions?: ProjectPermissions;
            };
        }>(`/projects/${projectId}`);

        project.value = response.data;
        canManage.value = response.meta.can_manage;
        permissions.value = response.meta.permissions ?? {
            ...DEFAULT_PERMISSIONS,
            can_manage: response.meta.can_manage,
        };

        if (
            !response.meta.can_manage &&
            (section.value === 'reports' || section.value === 'settings')
        ) {
            await router.replace(`/projects/${projectId}/board`);
        }
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}

function onIssueCreated(event: Event): void {
    const issue = (event as CustomEvent<BoardIssue>).detail;

    if (issue?.project_id === project.value?.id) {
        reloadKey.value += 1;
    }
}

function onProjectUpdated(event: Event): void {
    const updated = (event as CustomEvent<BoardProject>).detail;

    if (updated?.id === project.value?.id) {
        project.value = updated;
    }
}

watch(
    () =>
        [
            project.value?.id,
            section.value,
            canManage.value,
            loading.value,
        ] as const,
    ([id, currentSection, manageable, isLoading]) => {
        if (
            !isLoading &&
            id !== undefined &&
            !manageable &&
            (currentSection === 'reports' || currentSection === 'settings')
        ) {
            void router.replace(`/projects/${id}/board`);
        }
    },
);

watch(
    () => route.params.id,
    (projectId) => {
        void loadProject(Number(projectId));
    },
    { immediate: true },
);

onMounted(() => {
    window.addEventListener('trellis:issue-created', onIssueCreated);
    window.addEventListener('trellis:project-updated', onProjectUpdated);
});

onUnmounted(() => {
    window.removeEventListener('trellis:issue-created', onIssueCreated);
    window.removeEventListener('trellis:project-updated', onProjectUpdated);
});
</script>

<template>
    <div v-if="loading" class="flex flex-1 items-center justify-center p-8">
        <div class="text-center">
            <div
                class="mx-auto mb-3 size-8 animate-spin rounded-full border-4 border-[#EDE8FC] border-t-[#5B4699]"
            />
            <p class="text-sm text-[#78716C]">Loading project…</p>
        </div>
    </div>

    <div
        v-else-if="error"
        class="flex flex-1 flex-col items-center justify-center gap-2 p-8 text-center"
    >
        <p class="font-medium text-[#3B2874]">Unable to open this project</p>
        <p class="text-sm text-[#78716C]">{{ error }}</p>
    </div>

    <template v-else-if="project !== null">
        <ProjectBoardView
            v-if="section === 'board'"
            :key="`${project.id}-board-${reloadKey}`"
            :project="project"
            :can-manage-workflow="canManage"
            :can-edit="permissions.can_create_issues"
        />
        <BacklogView
            v-else-if="section === 'backlog'"
            :key="`${project.id}-backlog-${reloadKey}`"
            :project="project"
            :can-manage-sprints="canManage"
            :can-edit="permissions.can_create_issues"
        />
        <IssuesListView
            v-else-if="section === 'list'"
            :key="`${project.id}-list-${reloadKey}`"
            :project="project"
            :can-manage-sprints="canManage"
            :can-edit="permissions.can_create_issues"
        />
        <EpicsView
            v-else-if="section === 'epics'"
            :key="`${project.id}-epics-${reloadKey}`"
            :project="project"
            :can-manage-sprints="canManage"
        />
        <ReportsView
            v-else-if="section === 'reports' && canManage"
            :key="`${project.id}-reports-${reloadKey}`"
            :project="project"
            :can-manage="canManage"
        />
        <IssueDetailView
            v-else-if="section === 'issue'"
            :key="`${project.id}-issue-${reloadKey}`"
            :project="project"
            :can-manage-sprints="canManage"
            :can-edit="permissions.can_create_issues"
        />
        <ProjectSettingsView
            v-else-if="section === 'settings' && canManage"
            :key="`${project.id}-settings-${reloadKey}`"
            :project="project"
            :can-manage-workflow="canManage"
        />
        <div
            v-else-if="section === 'reports' || section === 'settings'"
            class="flex flex-1 flex-col items-center justify-center gap-2 p-8 text-center"
        >
            <p class="font-medium text-[#3B2874]">Admin access required</p>
            <p class="text-sm text-[#78716C]">
                Only project or workspace admins can access this page.
            </p>
        </div>
    </template>
</template>
