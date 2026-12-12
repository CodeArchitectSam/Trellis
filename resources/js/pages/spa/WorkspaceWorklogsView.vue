<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Clock } from '@lucide/vue';
import IssueDetailDrawer from '@/components/issues/IssueDetailDrawer.vue';
import WorklogReportPanel from '@/components/reports/WorklogReportPanel.vue';
import { useAuthStore } from '@/stores/auth';

const route = useRoute();
const auth = useAuthStore();

const workspaceId = computed(() => Number(route.params.workspaceId));

const workspace = computed(
    () =>
        auth.workspaces.find((w) => w.id === workspaceId.value) ??
        auth.workspaces[0] ??
        null,
);

const isAdmin = computed(() => workspace.value?.current_user_role === 'admin');

const panelRef = ref<InstanceType<typeof WorklogReportPanel> | null>(null);
const selectedIssue = ref<{ projectId: number; issueId: number } | null>(null);

function openIssue(payload: { projectId: number; issueId: number }): void {
    selectedIssue.value = payload;
}

function onDrawerOpen(open: boolean): void {
    if (!open) {
        selectedIssue.value = null;
        void panelRef.value?.reload();
    }
}
</script>

<template>
    <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-5 p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <Clock class="size-5 text-[#5B4699]" />
                    <h1 class="text-xl font-semibold text-[#3B2874]">
                        Workspace Worklog Timesheet
                    </h1>
                </div>
                <p class="mt-1 text-sm text-[#78716C]">
                    {{
                        isAdmin
                            ? `Track logged hours by member across all accessible projects in ${workspace?.name ?? 'this workspace'}.`
                            : `Track your logged hours across all accessible projects in ${workspace?.name ?? 'this workspace'}.`
                    }}
                </p>
            </div>
        </div>

        <WorklogReportPanel
            v-if="workspace !== null"
            ref="panelRef"
            mode="workspace"
            :workspace-id="workspace.id"
            :can-filter-members="isAdmin"
            :scope-slug="`workspace-${workspace.id}`"
            :scope-title="workspace.name"
            @open-issue="openIssue"
        />
    </div>

    <IssueDetailDrawer
        v-if="selectedIssue !== null && workspace !== null"
        :open="selectedIssue !== null"
        :issue-id="selectedIssue.issueId"
        :project-id="selectedIssue.projectId"
        :workspace-id="workspace.id"
        @update:open="onDrawerOpen"
        @select-issue="
            (issueId) =>
                selectedIssue && (selectedIssue = { ...selectedIssue, issueId })
        "
    />
</template>
