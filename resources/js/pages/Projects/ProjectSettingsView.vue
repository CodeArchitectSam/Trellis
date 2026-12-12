<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import {
    Lock,
    Pencil,
    Plus,
    RefreshCw,
    Save,
    Shield,
    Trash2,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ProjectAutomationSection from '@/components/projects/ProjectAutomationSection.vue';
import ProjectIntegrationsSection from '@/components/projects/ProjectIntegrationsSection.vue';
import ProjectNav from '@/components/projects/ProjectNav.vue';
import { Badge } from '@/components/ui/badge';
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
import { STATUS_CATEGORIES, categoryClass, categoryLabel } from '@/lib/board';
import type {
    BoardMember,
    BoardProject,
    CustomField,
    CustomFieldType,
    IssueLabel,
    Paginated,
    ProjectMember,
    ProjectRole,
    StatusCategory,
    WorkflowStatus,
} from '@/types/board';

const props = defineProps<{
    project: BoardProject;
    canManageWorkflow: boolean;
}>();

const statuses = ref<WorkflowStatus[]>([]);
const customFields = ref<CustomField[]>([]);
const labels = ref<IssueLabel[]>([]);
const workspaceMembers = ref<BoardMember[]>([]);
const projectMembers = ref<ProjectMember[]>([]);
const savingMemberUserId = ref<number | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const savingStatusId = ref<number | null>(null);
const creatingStatus = ref(false);
const creatingField = ref(false);
const editingField = ref<CustomField | null>(null);
const editFieldForm = ref({
    name: '',
    field_type: 'text' as CustomFieldType,
    options: '',
    is_required: false,
});
const savingField = ref(false);
const creatingLabel = ref(false);
const savingLabelId = ref<number | null>(null);
const savingProject = ref(false);
const projectForm = ref({
    name: props.project.name,
    key: props.project.key,
    description: props.project.description ?? '',
    is_private: Boolean(props.project.is_private),
});
const deleteProjectOpen = ref(false);
const deleteProjectConfirm = ref('');
const deletingProject = ref(false);
const deleteTarget = ref<WorkflowStatus | null>(null);
const migrationTargetId = ref('');
const deletingStatus = ref(false);
const deleteStatusError = ref<string | null>(null);

const migrationCandidates = computed<WorkflowStatus[]>(() =>
    statuses.value.filter((status) => status.id !== deleteTarget.value?.id),
);

const newStatus = ref({
    name: '',
    category: 'todo' as StatusCategory,
    color: '#6b7280',
    wip_limit: '',
});
const newField = ref({
    name: '',
    field_type: 'text' as CustomFieldType,
    options: '',
    is_required: false,
});
const newLabel = ref({
    name: '',
    color: '#6366f1',
});

const fieldTypes: { value: CustomFieldType; label: string }[] = [
    { value: 'text', label: 'Text' },
    { value: 'number', label: 'Number' },
    { value: 'select', label: 'Select' },
    { value: 'date', label: 'Date' },
    { value: 'user', label: 'User' },
];

watch(
    () => props.project,
    (project) => {
        projectForm.value = {
            name: project.name,
            key: project.key,
            description: project.description ?? '',
            is_private: Boolean(project.is_private),
        };
    },
    { deep: true },
);

async function saveProject(): Promise<void> {
    if (!props.canManageWorkflow || savingProject.value) {
        return;
    }

    savingProject.value = true;

    try {
        const response = await api.put<{ data: BoardProject }>(
            `/workspaces/${props.project.workspace_id}/projects/${props.project.id}`,
            {
                name: projectForm.value.name.trim(),
                key: projectForm.value.key.trim().toUpperCase(),
                description: projectForm.value.description.trim() || null,
                is_private: projectForm.value.is_private,
            },
        );

        projectForm.value = {
            name: response.data.name,
            key: response.data.key,
            description: response.data.description ?? '',
            is_private: Boolean(response.data.is_private),
        };
        window.dispatchEvent(
            new CustomEvent<BoardProject>('trellis:project-updated', {
                detail: response.data,
            }),
        );
        toast.success('Project updated');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        savingProject.value = false;
    }
}

async function confirmDeleteProject(): Promise<void> {
    if (
        !props.canManageWorkflow ||
        deletingProject.value ||
        deleteProjectConfirm.value.trim().toUpperCase() !==
            props.project.key.toUpperCase()
    ) {
        return;
    }

    deletingProject.value = true;

    try {
        await api.delete(
            `/workspaces/${props.project.workspace_id}/projects/${props.project.id}`,
        );
        deleteProjectOpen.value = false;
        toast.success(`${props.project.name} deleted`);
        window.dispatchEvent(
            new CustomEvent<number>('trellis:project-deleted', {
                detail: props.project.id,
            }),
        );
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deletingProject.value = false;
    }
}

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;

    try {
        const [
            statusResponse,
            fieldResponse,
            labelResponse,
            workspaceMembersResponse,
            projectMembersResponse,
        ] = await Promise.all([
            api.get<{ data: WorkflowStatus[] }>(
                `/projects/${props.project.id}/workflow-statuses`,
            ),
            api.get<{ data: CustomField[] }>(
                `/projects/${props.project.id}/custom-fields`,
            ),
            api.get<{ data: IssueLabel[] }>(
                `/projects/${props.project.id}/labels`,
            ),
            api.get<Paginated<BoardMember>>(
                `/workspaces/${props.project.workspace_id}/members`,
                { query: { per_page: 100 } },
            ),
            api.get<{ data: ProjectMember[] }>(
                `/projects/${props.project.id}/members`,
            ),
        ]);

        statuses.value = statusResponse.data;
        customFields.value = fieldResponse.data;
        labels.value = labelResponse.data;
        workspaceMembers.value = workspaceMembersResponse.data;
        projectMembers.value = projectMembersResponse.data;
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}

function projectMembershipFor(userId: number): ProjectMember | undefined {
    return projectMembers.value.find((member) => member.user_id === userId);
}

function roleSelectValue(member: BoardMember): string {
    if (member.role === 'admin') {
        return 'admin';
    }

    return projectMembershipFor(member.user.id)?.role ?? 'default';
}

async function onMemberRoleChange(
    member: BoardMember,
    event: Event,
): Promise<void> {
    if (!props.canManageWorkflow || savingMemberUserId.value !== null) {
        return;
    }

    const select = event.target as HTMLSelectElement;
    const nextValue = select.value;
    const existing = projectMembershipFor(member.user.id);
    savingMemberUserId.value = member.user.id;

    try {
        if (nextValue === 'default') {
            if (existing !== undefined) {
                await api.delete(
                    `/projects/${props.project.id}/members/${existing.id}`,
                );
                projectMembers.value = projectMembers.value.filter(
                    (candidate) => candidate.id !== existing.id,
                );
                toast.success(
                    projectForm.value.is_private
                        ? `Removed ${member.user.name} from private project`
                        : `Reset ${member.user.name} to workspace default`,
                );
            }

            return;
        }

        const role = nextValue as ProjectRole;

        if (existing !== undefined) {
            const response = await api.patch<{ data: ProjectMember }>(
                `/projects/${props.project.id}/members/${existing.id}`,
                { role },
            );
            projectMembers.value = projectMembers.value.map((candidate) =>
                candidate.id === existing.id ? response.data : candidate,
            );
        } else {
            const response = await api.post<{ data: ProjectMember }>(
                `/projects/${props.project.id}/members`,
                { user_id: member.user.id, role },
            );
            projectMembers.value = [...projectMembers.value, response.data];
        }

        toast.success(`Updated ${member.user.name}'s project role`);
    } catch (caught) {
        select.value = roleSelectValue(member);
        toast.error(apiErrorMessage(caught));
    } finally {
        savingMemberUserId.value = null;
    }
}

function normalizeWip(value: unknown): number | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const parsed = Number(value);

    return Number.isInteger(parsed) && parsed > 0 ? parsed : null;
}

async function createStatus(): Promise<void> {
    if (creatingStatus.value || newStatus.value.name.trim().length < 2) {
        return;
    }

    creatingStatus.value = true;

    try {
        await api.post(`/projects/${props.project.id}/workflow-statuses`, {
            name: newStatus.value.name.trim(),
            category: newStatus.value.category,
            color: newStatus.value.color,
            wip_limit: normalizeWip(newStatus.value.wip_limit),
        });
        newStatus.value = {
            name: '',
            category: 'todo',
            color: '#6b7280',
            wip_limit: '',
        };
        toast.success('Workflow status created');
        await load();
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creatingStatus.value = false;
    }
}

async function saveStatus(status: WorkflowStatus): Promise<void> {
    if (savingStatusId.value !== null || status.name.trim().length < 2) {
        return;
    }

    savingStatusId.value = status.id;

    try {
        const response = await api.put<{ data: WorkflowStatus }>(
            `/projects/${props.project.id}/workflow-statuses/${status.id}`,
            {
                name: status.name.trim(),
                category: status.category,
                color: status.color,
                wip_limit: normalizeWip(status.wip_limit),
            },
        );
        const index = statuses.value.findIndex(
            (candidate) => candidate.id === status.id,
        );

        if (index !== -1) {
            statuses.value[index] = response.data;
        }

        toast.success('Workflow status updated');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
        await load();
    } finally {
        savingStatusId.value = null;
    }
}

function openDeleteStatus(status: WorkflowStatus): void {
    deleteTarget.value = status;
    deleteStatusError.value = null;
    const firstAlternative = statuses.value.find(
        (candidate) => candidate.id !== status.id,
    );
    migrationTargetId.value = firstAlternative
        ? String(firstAlternative.id)
        : '';
}

async function confirmDeleteStatus(): Promise<void> {
    const target = deleteTarget.value;

    if (target === null || deletingStatus.value) {
        return;
    }

    deletingStatus.value = true;
    deleteStatusError.value = null;

    try {
        const body =
            migrationTargetId.value === ''
                ? undefined
                : { target_status_id: Number(migrationTargetId.value) };

        await api.delete(
            `/projects/${props.project.id}/workflow-statuses/${target.id}`,
            body,
        );
        deleteTarget.value = null;
        toast.success('Workflow status deleted');
        await load();
    } catch (caught) {
        deleteStatusError.value = apiErrorMessage(caught);
    } finally {
        deletingStatus.value = false;
    }
}

async function createField(): Promise<void> {
    if (creatingField.value || newField.value.name.trim().length < 2) {
        return;
    }

    creatingField.value = true;

    try {
        const options = newField.value.options
            .split(',')
            .map((option) => option.trim())
            .filter((option) => option !== '');

        await api.post(`/projects/${props.project.id}/custom-fields`, {
            name: newField.value.name.trim(),
            field_type: newField.value.field_type,
            options: newField.value.field_type === 'select' ? options : null,
            is_required: newField.value.is_required,
        });
        newField.value = {
            name: '',
            field_type: 'text',
            options: '',
            is_required: false,
        };
        toast.success('Custom field created');
        await load();
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creatingField.value = false;
    }
}

async function deleteField(field: CustomField): Promise<void> {
    if (!window.confirm(`Delete the “${field.name}” custom field?`)) {
        return;
    }

    try {
        await api.delete(
            `/projects/${props.project.id}/custom-fields/${field.id}`,
        );
        customFields.value = customFields.value.filter(
            (candidate) => candidate.id !== field.id,
        );
        toast.success('Custom field deleted');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    }
}

function openEditField(field: CustomField): void {
    editingField.value = field;
    editFieldForm.value = {
        name: field.name,
        field_type: field.field_type,
        options: (field.options ?? []).join(', '),
        is_required: field.is_required,
    };
}

async function saveEditField(): Promise<void> {
    const target = editingField.value;

    if (
        target === null ||
        savingField.value ||
        editFieldForm.value.name.trim().length < 2
    ) {
        return;
    }

    savingField.value = true;

    try {
        const options = editFieldForm.value.options
            .split(',')
            .map((option) => option.trim())
            .filter((option) => option !== '');

        const response = await api.put<{ data: CustomField }>(
            `/projects/${props.project.id}/custom-fields/${target.id}`,
            {
                name: editFieldForm.value.name.trim(),
                field_type: editFieldForm.value.field_type,
                options:
                    editFieldForm.value.field_type === 'select'
                        ? options
                        : null,
                is_required: editFieldForm.value.is_required,
            },
        );
        customFields.value = customFields.value.map((candidate) =>
            candidate.id === target.id ? response.data : candidate,
        );
        editingField.value = null;
        toast.success('Custom field updated');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        savingField.value = false;
    }
}

async function createLabel(): Promise<void> {
    if (creatingLabel.value || newLabel.value.name.trim() === '') {
        return;
    }

    creatingLabel.value = true;

    try {
        const response = await api.post<{ data: IssueLabel }>(
            `/projects/${props.project.id}/labels`,
            {
                name: newLabel.value.name.trim(),
                color: newLabel.value.color,
            },
        );
        labels.value = [...labels.value, response.data].sort((left, right) =>
            left.name.localeCompare(right.name),
        );
        newLabel.value = { name: '', color: '#6366f1' };
        toast.success('Label created');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creatingLabel.value = false;
    }
}

async function saveLabel(label: IssueLabel): Promise<void> {
    if (
        !props.canManageWorkflow ||
        savingLabelId.value !== null ||
        label.name.trim() === ''
    ) {
        return;
    }

    savingLabelId.value = label.id;

    try {
        const response = await api.put<{ data: IssueLabel }>(
            `/projects/${props.project.id}/labels/${label.id}`,
            {
                name: label.name.trim(),
                color: label.color,
            },
        );
        labels.value = labels.value.map((candidate) =>
            candidate.id === label.id ? response.data : candidate,
        );
        toast.success('Label updated');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
        await load();
    } finally {
        savingLabelId.value = null;
    }
}

async function deleteLabel(label: IssueLabel): Promise<void> {
    if (!window.confirm(`Delete the “${label.name}” label?`)) {
        return;
    }

    try {
        await api.delete(`/projects/${props.project.id}/labels/${label.id}`);
        labels.value = labels.value.filter(
            (candidate) => candidate.id !== label.id,
        );
        toast.success('Label deleted');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    }
}

onMounted(() => {
    void load();
});
</script>

<template>
    <div class="flex flex-1 flex-col gap-5 p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-xl font-semibold text-[#3B2874]">
                        {{ project.name }}
                    </h1>
                    <Badge variant="secondary">{{ project.key }}</Badge>
                </div>
                <p class="mt-1 text-sm text-[#78716C]">
                    Manage the workflow columns and custom fields used by every
                    issue in this project.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <ProjectNav
                    :project-id="project.id"
                    active="settings"
                    :can-manage="canManageWorkflow"
                />
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="loading"
                    @click="load"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{ 'animate-spin': loading }"
                    />
                    Refresh
                </Button>
            </div>
        </div>

        <p
            v-if="error"
            class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700"
        >
            {{ error }}
        </p>

        <section class="rounded-2xl border border-[#E6E2DA] bg-white">
            <div class="border-b border-[#E6E2DA] px-5 py-4">
                <h2 class="font-semibold text-[#3B2874]">Project details</h2>
                <p class="mt-1 text-sm text-[#78716C]">
                    Update the project name, key prefix used for issues, and
                    description.
                </p>
            </div>

            <form class="space-y-4 p-5" @submit.prevent="saveProject">
                <div class="grid gap-4 sm:grid-cols-[1fr_160px]">
                    <div class="space-y-1.5">
                        <label
                            for="project-name-input"
                            class="text-xs font-medium"
                        >
                            Project name
                        </label>
                        <Input
                            id="project-name-input"
                            v-model="projectForm.name"
                            :disabled="!canManageWorkflow || savingProject"
                            required
                            minlength="2"
                            maxlength="160"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <label
                            for="project-key-input"
                            class="text-xs font-medium"
                        >
                            Project key
                        </label>
                        <Input
                            id="project-key-input"
                            v-model="projectForm.key"
                            :disabled="!canManageWorkflow || savingProject"
                            class="font-mono uppercase"
                            required
                            maxlength="10"
                            pattern="[A-Za-z][A-Za-z0-9]*"
                        />
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label
                        for="project-description-input"
                        class="text-xs font-medium"
                    >
                        Description
                    </label>
                    <textarea
                        id="project-description-input"
                        v-model="projectForm.description"
                        :disabled="!canManageWorkflow || savingProject"
                        rows="3"
                        maxlength="2000"
                        placeholder="Summarize what this project tracks…"
                        class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60"
                    />
                </div>

                <label
                    class="flex items-start gap-2.5 rounded-xl border border-[#E6E2DA] bg-[#FAF9F6] p-3 text-xs"
                >
                    <input
                        v-model="projectForm.is_private"
                        type="checkbox"
                        :disabled="!canManageWorkflow || savingProject"
                        class="mt-0.5 size-4 rounded border-border accent-[#5B4699]"
                    />
                    <span>
                        <span
                            class="flex items-center gap-1.5 font-semibold text-[#3B2874]"
                        >
                            <Lock class="size-3.5" />
                            Private project access
                        </span>
                        <span class="mt-0.5 block text-[#78716C]">
                            When enabled, only workspace admins and members
                            explicitly assigned below can view this project.
                        </span>
                    </span>
                </label>

                <div v-if="canManageWorkflow" class="flex justify-end">
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="
                            savingProject || projectForm.name.trim().length < 2
                        "
                    >
                        <Spinner v-if="savingProject" class="size-3.5" />
                        <Save v-else class="size-3.5" />
                        Save project
                    </Button>
                </div>
            </form>
        </section>

        <section class="rounded-2xl border border-[#E6E2DA] bg-white">
            <div class="border-b border-[#E6E2DA] px-5 py-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <Shield class="size-4 text-[#5B4699]" />
                        <h2 class="font-semibold text-[#3B2874]">
                            Project roles &amp; permissions
                        </h2>
                    </div>
                    <Badge variant="outline" class="text-[11px]">
                        {{
                            projectForm.is_private
                                ? 'Private access'
                                : 'Workspace-open'
                        }}
                    </Badge>
                </div>
                <p class="mt-1 text-sm text-[#78716C]">
                    Override workspace roles per project:
                    <strong>Project Admins</strong> manage workflows, sprints,
                    fields, and roles; <strong>Members</strong> create/edit
                    issues and log work; <strong>Viewers</strong> have read-only
                    access.
                </p>
            </div>

            <div class="divide-y divide-[#E6E2DA] px-5 py-2">
                <div
                    v-for="member in workspaceMembers"
                    :key="member.user.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-3"
                >
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium">
                            {{ member.user.name }}
                        </p>
                        <p class="truncate text-xs text-[#78716C]">
                            {{ member.user.email }} · Workspace
                            {{ member.role === 'admin' ? 'Admin' : 'Member' }}
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <Badge
                            v-if="member.role === 'admin'"
                            variant="secondary"
                            class="text-xs"
                        >
                            Project Admin (Workspace Admin)
                        </Badge>
                        <select
                            v-else
                            :value="roleSelectValue(member)"
                            :disabled="
                                !canManageWorkflow ||
                                savingMemberUserId === member.user.id
                            "
                            :aria-label="`Project role for ${member.user.name}`"
                            class="h-8 rounded-md border border-input bg-background px-2.5 text-xs font-medium disabled:opacity-60"
                            @change="onMemberRoleChange(member, $event)"
                        >
                            <option value="default">
                                {{
                                    projectForm.is_private
                                        ? 'No access (Private)'
                                        : 'Workspace default (Member)'
                                }}
                            </option>
                            <option value="admin">Project Admin</option>
                            <option value="member">Member (Contributor)</option>
                            <option value="viewer">Viewer (Read-only)</option>
                        </select>
                    </div>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-[#E6E2DA] bg-white">
            <div class="border-b border-[#E6E2DA] px-5 py-4">
                <h2 class="font-semibold text-[#3B2874]">Workflow statuses</h2>
                <p class="mt-1 text-sm text-[#78716C]">
                    Every status maps to To do, In progress, or Done. Completion
                    reporting uses these categories rather than status names.
                </p>
            </div>

            <div class="space-y-2 p-4">
                <div
                    v-for="status in statuses"
                    :key="status.id"
                    class="grid items-center gap-2 rounded-xl border border-[#E6E2DA] p-2 sm:grid-cols-[minmax(180px,1fr)_150px_90px_70px_auto]"
                >
                    <Input
                        v-model="status.name"
                        :disabled="!canManageWorkflow"
                        class="h-9"
                        :aria-label="`Status name ${status.name}`"
                    />
                    <select
                        v-model="status.category"
                        :disabled="!canManageWorkflow"
                        class="h-9 rounded-md border border-input bg-background px-2 text-sm"
                        :aria-label="`Category for ${status.name}`"
                    >
                        <option
                            v-for="category in STATUS_CATEGORIES"
                            :key="category"
                            :value="category"
                        >
                            {{ categoryLabel(category) }}
                        </option>
                    </select>
                    <Input
                        :model-value="status.wip_limit ?? ''"
                        type="number"
                        min="1"
                        max="999"
                        placeholder="WIP"
                        title="Optional WIP limit"
                        :disabled="!canManageWorkflow"
                        class="h-9"
                        :aria-label="`WIP limit for ${status.name}`"
                        @update:model-value="
                            status.wip_limit = normalizeWip($event)
                        "
                    />
                    <input
                        v-model="status.color"
                        type="color"
                        :disabled="!canManageWorkflow"
                        class="h-9 w-full cursor-pointer rounded-md border border-input bg-background p-1"
                        :aria-label="`Colour for ${status.name}`"
                    />
                    <div
                        v-if="canManageWorkflow"
                        class="flex justify-end gap-1"
                    >
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="savingStatusId === status.id"
                            @click="saveStatus(status)"
                        >
                            <Save class="size-3.5" />
                            Save
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            class="text-red-600"
                            aria-label="Delete status"
                            @click="openDeleteStatus(status)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                    <Badge
                        v-else
                        variant="outline"
                        class="w-fit"
                        :class="categoryClass(status.category)"
                    >
                        {{ categoryLabel(status.category) }}
                    </Badge>
                </div>

                <p
                    v-if="!loading && statuses.length === 0"
                    class="py-6 text-center text-sm text-[#78716C]"
                >
                    No workflow statuses configured.
                </p>
            </div>

            <form
                v-if="canManageWorkflow"
                class="grid items-end gap-3 border-t border-[#E6E2DA] bg-[#FAF9F6] p-4 sm:grid-cols-[minmax(180px,1fr)_150px_90px_70px_auto]"
                @submit.prevent="createStatus"
            >
                <div>
                    <label
                        for="new-status-name"
                        class="mb-1 block text-xs font-medium"
                        >New status</label
                    >
                    <Input
                        id="new-status-name"
                        v-model="newStatus.name"
                        placeholder="Ready for release"
                        class="h-9 bg-white"
                    />
                </div>
                <select
                    v-model="newStatus.category"
                    class="h-9 rounded-md border border-input bg-white px-2 text-sm"
                    aria-label="New status category"
                >
                    <option
                        v-for="category in STATUS_CATEGORIES"
                        :key="category"
                        :value="category"
                    >
                        {{ categoryLabel(category) }}
                    </option>
                </select>
                <div>
                    <label
                        for="new-status-wip"
                        class="mb-1 block text-xs font-medium"
                    >
                        WIP limit
                    </label>
                    <Input
                        id="new-status-wip"
                        v-model="newStatus.wip_limit"
                        type="number"
                        min="1"
                        max="999"
                        placeholder="None"
                        class="h-9 bg-white"
                    />
                </div>
                <input
                    v-model="newStatus.color"
                    type="color"
                    class="h-9 w-full rounded-md border border-input bg-white p-1"
                    aria-label="New status colour"
                />
                <Button
                    type="submit"
                    size="sm"
                    :disabled="
                        creatingStatus || newStatus.name.trim().length < 2
                    "
                >
                    <Plus class="size-4" />
                    Add status
                </Button>
            </form>
        </section>

        <section class="rounded-2xl border border-[#E6E2DA] bg-white">
            <div class="border-b border-[#E6E2DA] px-5 py-4">
                <h2 class="font-semibold text-[#3B2874]">Custom fields</h2>
                <p class="mt-1 text-sm text-[#78716C]">
                    Fields appear automatically in the Create Issue modal and
                    issue detail drawer.
                </p>
            </div>

            <div class="divide-y divide-[#E6E2DA]">
                <div
                    v-for="field in customFields"
                    :key="field.id"
                    class="flex items-center justify-between gap-3 px-5 py-3"
                >
                    <div>
                        <p class="text-sm font-medium">
                            {{ field.name }}
                            <span v-if="field.is_required" class="text-red-600"
                                >*</span
                            >
                        </p>
                        <p class="mt-0.5 text-xs text-[#78716C] capitalize">
                            {{ field.field_type }}
                            <template v-if="field.options?.length">
                                · {{ field.options.join(', ') }}
                                <Dialog
                                    :open="editingField !== null"
                                    @update:open="
                                        (open) => !open && (editingField = null)
                                    "
                                >
                                    <DialogContent class="sm:max-w-md">
                                        <DialogHeader>
                                            <DialogTitle
                                                >Edit custom field</DialogTitle
                                            >
                                            <DialogDescription>
                                                Update the field name, type,
                                                select options, or required
                                                setting.
                                            </DialogDescription>
                                        </DialogHeader>

                                        <form
                                            class="space-y-3"
                                            @submit.prevent="saveEditField"
                                        >
                                            <div class="space-y-1.5">
                                                <label
                                                    for="edit-field-name"
                                                    class="text-xs font-medium"
                                                >
                                                    Field name
                                                </label>
                                                <Input
                                                    id="edit-field-name"
                                                    v-model="editFieldForm.name"
                                                    required
                                                    minlength="2"
                                                    maxlength="80"
                                                />
                                            </div>

                                            <div class="space-y-1.5">
                                                <label
                                                    for="edit-field-type"
                                                    class="text-xs font-medium"
                                                >
                                                    Field type
                                                </label>
                                                <select
                                                    id="edit-field-type"
                                                    v-model="
                                                        editFieldForm.field_type
                                                    "
                                                    class="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
                                                >
                                                    <option
                                                        v-for="fieldType in fieldTypes"
                                                        :key="fieldType.value"
                                                        :value="fieldType.value"
                                                    >
                                                        {{ fieldType.label }}
                                                    </option>
                                                </select>
                                            </div>

                                            <div
                                                v-if="
                                                    editFieldForm.field_type ===
                                                    'select'
                                                "
                                                class="space-y-1.5"
                                            >
                                                <label
                                                    for="edit-field-options"
                                                    class="text-xs font-medium"
                                                >
                                                    Options (comma separated)
                                                </label>
                                                <Input
                                                    id="edit-field-options"
                                                    v-model="
                                                        editFieldForm.options
                                                    "
                                                    placeholder="Small, Medium, Large"
                                                />
                                            </div>

                                            <label
                                                class="flex items-center gap-2 text-sm"
                                            >
                                                <input
                                                    v-model="
                                                        editFieldForm.is_required
                                                    "
                                                    type="checkbox"
                                                    class="size-4"
                                                />
                                                Required on new issues
                                            </label>

                                            <DialogFooter>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    :disabled="savingField"
                                                    @click="editingField = null"
                                                >
                                                    Cancel
                                                </Button>
                                                <Button
                                                    type="submit"
                                                    :disabled="
                                                        savingField ||
                                                        editFieldForm.name.trim()
                                                            .length < 2
                                                    "
                                                >
                                                    <Spinner
                                                        v-if="savingField"
                                                        class="size-4"
                                                    />
                                                    Save field
                                                </Button>
                                            </DialogFooter>
                                        </form>
                                    </DialogContent>
                                </Dialog>
                            </template>
                        </p>
                    </div>
                    <div
                        v-if="canManageWorkflow"
                        class="flex items-center gap-1"
                    >
                        <Button
                            size="sm"
                            variant="ghost"
                            aria-label="Edit custom field"
                            @click="openEditField(field)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            class="text-red-600"
                            aria-label="Delete custom field"
                            @click="deleteField(field)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
                <p
                    v-if="!loading && customFields.length === 0"
                    class="px-5 py-6 text-center text-sm text-[#78716C]"
                >
                    No custom fields yet.
                </p>
            </div>

            <form
                v-if="canManageWorkflow"
                class="grid items-end gap-3 border-t border-[#E6E2DA] bg-[#FAF9F6] p-4 sm:grid-cols-2 lg:grid-cols-[1fr_130px_1fr_auto_auto]"
                @submit.prevent="createField"
            >
                <div>
                    <label
                        for="new-field-name"
                        class="mb-1 block text-xs font-medium"
                        >Field name</label
                    >
                    <Input
                        id="new-field-name"
                        v-model="newField.name"
                        placeholder="Story points"
                        class="h-9 bg-white"
                    />
                </div>
                <select
                    v-model="newField.field_type"
                    class="h-9 rounded-md border border-input bg-white px-2 text-sm"
                    aria-label="New field type"
                >
                    <option
                        v-for="fieldType in fieldTypes"
                        :key="fieldType.value"
                        :value="fieldType.value"
                    >
                        {{ fieldType.label }}
                    </option>
                </select>
                <div>
                    <label
                        for="new-field-options"
                        class="mb-1 block text-xs font-medium"
                        >Options (comma separated)</label
                    >
                    <Input
                        id="new-field-options"
                        v-model="newField.options"
                        :disabled="newField.field_type !== 'select'"
                        placeholder="Small, Medium, Large"
                        class="h-9 bg-white"
                    />
                </div>
                <label class="flex h-9 items-center gap-2 text-sm">
                    <input
                        v-model="newField.is_required"
                        type="checkbox"
                        class="size-4"
                    />
                    Required
                </label>
                <Button
                    type="submit"
                    size="sm"
                    :disabled="creatingField || newField.name.trim().length < 2"
                >
                    <Plus class="size-4" />
                    Add field
                </Button>
            </form>
        </section>

        <section class="rounded-2xl border border-[#E6E2DA] bg-white">
            <div class="border-b border-[#E6E2DA] px-5 py-4">
                <h2 class="font-semibold text-[#3B2874]">Labels</h2>
                <p class="mt-1 text-sm text-[#78716C]">
                    Categorize issues with color-coded labels for quick board
                    filtering.
                </p>
            </div>

            <div class="space-y-2 p-4">
                <div
                    v-for="label in labels"
                    :key="label.id"
                    class="grid items-center gap-2 rounded-xl border border-[#E6E2DA] p-2 sm:grid-cols-[minmax(180px,1fr)_70px_auto]"
                >
                    <Input
                        v-model="label.name"
                        :disabled="!canManageWorkflow"
                        maxlength="60"
                        class="h-9"
                        :aria-label="`Label name ${label.name}`"
                    />
                    <input
                        v-model="label.color"
                        type="color"
                        :disabled="!canManageWorkflow"
                        class="h-9 w-full cursor-pointer rounded-md border border-input bg-background p-1"
                        :aria-label="`Colour for ${label.name}`"
                    />
                    <div
                        v-if="canManageWorkflow"
                        class="flex justify-end gap-1"
                    >
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="savingLabelId === label.id"
                            @click="saveLabel(label)"
                        >
                            <Save class="size-3.5" />
                            Save
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            class="text-red-600"
                            @click="deleteLabel(label)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
                <p
                    v-if="!loading && labels.length === 0"
                    class="py-6 text-center text-sm text-[#78716C]"
                >
                    No labels yet.
                </p>
            </div>

            <form
                class="grid items-end gap-3 border-t border-[#E6E2DA] bg-[#FAF9F6] p-4 sm:grid-cols-[minmax(180px,1fr)_70px_auto]"
                @submit.prevent="createLabel"
            >
                <div>
                    <label
                        for="new-label-name"
                        class="mb-1 block text-xs font-medium"
                    >
                        New label
                    </label>
                    <Input
                        id="new-label-name"
                        v-model="newLabel.name"
                        placeholder="frontend"
                        maxlength="60"
                        class="h-9 bg-white"
                    />
                </div>
                <input
                    v-model="newLabel.color"
                    type="color"
                    class="h-9 w-full rounded-md border border-input bg-white p-1"
                    aria-label="New label colour"
                />
                <Button
                    type="submit"
                    size="sm"
                    :disabled="creatingLabel || newLabel.name.trim() === ''"
                >
                    <Plus class="size-4" />
                    Add label
                </Button>
            </form>
        </section>

        <ProjectAutomationSection
            :project-id="project.id"
            :can-manage="canManageWorkflow"
            :statuses="statuses"
            :members="workspaceMembers"
        />

        <ProjectIntegrationsSection
            :project="project"
            :can-manage="canManageWorkflow"
        />

        <section
            v-if="canManageWorkflow"
            class="rounded-2xl border border-red-200 bg-white"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-4 px-5 py-4"
            >
                <div>
                    <h2 class="font-semibold text-red-700">Danger zone</h2>
                    <p class="mt-1 text-sm text-[#78716C]">
                        Deleting this project permanently removes all issues,
                        sprints, workflow statuses, and custom fields.
                    </p>
                </div>
                <Button
                    type="button"
                    variant="destructive"
                    size="sm"
                    @click="
                        deleteProjectConfirm = '';
                        deleteProjectOpen = true;
                    "
                >
                    <Trash2 class="size-4" />
                    Delete project
                </Button>
            </div>
        </section>
    </div>

    <Dialog v-model:open="deleteProjectOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Delete {{ project.name }}?</DialogTitle>
                <DialogDescription>
                    This action cannot be undone. Type
                    <strong class="font-mono text-foreground">{{
                        project.key
                    }}</strong>
                    to confirm deleting the project and all of its data.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-2">
                <label for="delete-project-confirm" class="text-xs font-medium">
                    Project key
                </label>
                <Input
                    id="delete-project-confirm"
                    v-model="deleteProjectConfirm"
                    class="font-mono uppercase"
                    :placeholder="project.key"
                />
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="deletingProject"
                    @click="deleteProjectOpen = false"
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="
                        deletingProject ||
                        deleteProjectConfirm.trim().toUpperCase() !==
                            project.key.toUpperCase()
                    "
                    @click="confirmDeleteProject"
                >
                    <Spinner v-if="deletingProject" class="size-4" />
                    Delete project
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="deleteTarget !== null"
        @update:open="(open) => !open && (deleteTarget = null)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Delete “{{ deleteTarget?.name }}”?</DialogTitle>
                <DialogDescription>
                    Choose which workflow status should receive any issues
                    currently in “{{ deleteTarget?.name }}”.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-3">
                <p
                    v-if="deleteStatusError"
                    class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700"
                    role="alert"
                >
                    {{ deleteStatusError }}
                </p>

                <div v-if="migrationCandidates.length > 0" class="space-y-1.5">
                    <label
                        for="migration-status-select"
                        class="text-xs font-medium"
                    >
                        Move existing issues to
                    </label>
                    <select
                        id="migration-status-select"
                        v-model="migrationTargetId"
                        class="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
                    >
                        <option value="">No migration (only if empty)</option>
                        <option
                            v-for="candidate in migrationCandidates"
                            :key="candidate.id"
                            :value="String(candidate.id)"
                        >
                            {{ candidate.name }} ({{
                                categoryLabel(candidate.category)
                            }})
                        </option>
                    </select>
                </div>

                <p v-else class="text-xs text-muted-foreground">
                    This is the only workflow status in the project, so it can
                    only be deleted if no issues use it.
                </p>
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="deletingStatus"
                    @click="deleteTarget = null"
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="deletingStatus"
                    @click="confirmDeleteStatus"
                >
                    <Spinner v-if="deletingStatus" class="size-4" />
                    Delete status
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
    <Dialog
        :open="editingField !== null"
        @update:open="(open) => !open && (editingField = null)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Edit custom field</DialogTitle>
                <DialogDescription>
                    Update the field name, type, select options, or required
                    setting.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-3" @submit.prevent="saveEditField">
                <div class="space-y-1.5">
                    <label for="edit-field-name" class="text-xs font-medium">
                        Field name
                    </label>
                    <Input
                        id="edit-field-name"
                        v-model="editFieldForm.name"
                        required
                        minlength="2"
                        maxlength="80"
                    />
                </div>

                <div class="space-y-1.5">
                    <label for="edit-field-type" class="text-xs font-medium">
                        Field type
                    </label>
                    <select
                        id="edit-field-type"
                        v-model="editFieldForm.field_type"
                        class="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
                    >
                        <option
                            v-for="fieldType in fieldTypes"
                            :key="fieldType.value"
                            :value="fieldType.value"
                        >
                            {{ fieldType.label }}
                        </option>
                    </select>
                </div>

                <div
                    v-if="editFieldForm.field_type === 'select'"
                    class="space-y-1.5"
                >
                    <label for="edit-field-options" class="text-xs font-medium">
                        Options (comma separated)
                    </label>
                    <Input
                        id="edit-field-options"
                        v-model="editFieldForm.options"
                        placeholder="Small, Medium, Large"
                    />
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="editFieldForm.is_required"
                        type="checkbox"
                        class="size-4"
                    />
                    Required on new issues
                </label>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="savingField"
                        @click="editingField = null"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        :disabled="
                            savingField || editFieldForm.name.trim().length < 2
                        "
                    >
                        <Spinner v-if="savingField" class="size-4" />
                        Save field
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
