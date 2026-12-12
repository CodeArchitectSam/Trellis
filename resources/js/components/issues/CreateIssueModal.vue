<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { X } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { api, apiErrorMessage } from '@/lib/api';
import {
    ISSUE_PRIORITIES,
    ISSUE_TYPES,
    priorityLabel,
    typeLabel,
} from '@/lib/board';
import type {
    BoardIssue,
    BoardMember,
    BoardProject,
    CustomField,
    IssueLabel,
    IssuePriority,
    IssueType,
    Paginated,
    Sprint,
    WorkflowStatus,
} from '@/types/board';

const props = defineProps<{
    open: boolean;
    project: BoardProject;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    created: [issue: BoardIssue];
}>();

const statuses = ref<WorkflowStatus[]>([]);
const sprints = ref<Sprint[]>([]);
const members = ref<BoardMember[]>([]);
const issues = ref<BoardIssue[]>([]);
const customFields = ref<CustomField[]>([]);
const projectLabels = ref<IssueLabel[]>([]);
const loadingOptions = ref(false);
const loading = ref(false);
const error = ref<string | null>(null);

const type = ref<IssueType>('task');
const title = ref('');
const description = ref('');
const statusId = ref<number | null>(null);
const priority = ref<IssuePriority>('medium');
const storyPoints = ref('');
const startDate = ref('');
const dueDate = ref('');
const selectedLabelIds = ref<number[]>([]);
const assigneeId = ref<number | null>(null);
const parentId = ref<number | null>(null);
const sprintId = ref<number | null>(null);
const customValues = ref<Record<number, string | number | null>>({});

const availableSprints = computed(() =>
    sprints.value.filter((sprint) => sprint.status !== 'completed'),
);

const parentOptions = computed(() => {
    if (type.value === 'subtask') {
        return issues.value.filter((issue) =>
            ['story', 'task', 'bug'].includes(issue.type),
        );
    }

    if (['story', 'task', 'bug'].includes(type.value)) {
        return issues.value.filter((issue) => issue.type === 'epic');
    }

    return [];
});

const parentRequired = computed(() => type.value === 'subtask');
const canSubmit = computed(
    () =>
        title.value.trim().length >= 2 &&
        statusId.value !== null &&
        (!parentRequired.value || parentId.value !== null) &&
        !loading.value &&
        !loadingOptions.value,
);

function close(): void {
    emit('update:open', false);
}

async function fetchPaginated<T>(path: string): Promise<T[]> {
    const items: T[] = [];
    let page = 1;

    for (let attempt = 0; attempt < 20; attempt += 1) {
        const response = await api.get<Paginated<T>>(path, {
            query: { per_page: 100, page },
        });
        items.push(...response.data);

        if (!response.links?.next) {
            break;
        }

        page += 1;
    }

    return items;
}

async function loadOptions(): Promise<void> {
    loadingOptions.value = true;
    error.value = null;

    try {
        const [
            statusResponse,
            sprintResponse,
            loadedMembers,
            loadedIssues,
            fieldResponse,
            labelResponse,
        ] = await Promise.all([
            api.get<{ data: WorkflowStatus[] }>(
                `/projects/${props.project.id}/workflow-statuses`,
            ),
            api.get<{ data: Sprint[] }>(
                `/projects/${props.project.id}/sprints`,
            ),
            fetchPaginated<BoardMember>(
                `/workspaces/${props.project.workspace_id}/members`,
            ),
            fetchPaginated<BoardIssue>(`/projects/${props.project.id}/issues`),
            api.get<{ data: CustomField[] }>(
                `/projects/${props.project.id}/custom-fields`,
            ),
            api.get<{ data: IssueLabel[] }>(
                `/projects/${props.project.id}/labels`,
            ),
        ]);

        statuses.value = [...statusResponse.data].sort(
            (left, right) => left.position - right.position,
        );
        sprints.value = sprintResponse.data;
        members.value = loadedMembers;
        issues.value = loadedIssues;
        customFields.value = fieldResponse.data;
        projectLabels.value = labelResponse.data;
        statusId.value = statuses.value[0]?.id ?? null;

        const values: Record<number, string | number | null> = {};
        for (const field of customFields.value) {
            values[field.id] = null;
        }
        customValues.value = values;
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loadingOptions.value = false;
    }
}

watch(
    () => [props.open, props.project.id],
    ([open]) => {
        if (!open) {
            return;
        }

        type.value = 'task';
        title.value = '';
        description.value = '';
        statusId.value = null;
        priority.value = 'medium';
        storyPoints.value = '';
        startDate.value = '';
        dueDate.value = '';
        selectedLabelIds.value = [];
        assigneeId.value = null;
        parentId.value = null;
        sprintId.value = null;
        customValues.value = {};
        void loadOptions();
    },
);

watch(type, () => {
    parentId.value = null;
});

function toggleLabel(labelId: number): void {
    selectedLabelIds.value = selectedLabelIds.value.includes(labelId)
        ? selectedLabelIds.value.filter((id) => id !== labelId)
        : [...selectedLabelIds.value, labelId];
}

async function submit(): Promise<void> {
    if (!canSubmit.value) {
        return;
    }

    loading.value = true;
    error.value = null;

    const parsedPoints =
        storyPoints.value.trim() === '' ? null : Number(storyPoints.value);

    try {
        const response = await api.post<{ data: BoardIssue }>(
            `/projects/${props.project.id}/issues`,
            {
                title: title.value.trim(),
                description: description.value.trim() || null,
                type: type.value,
                status_id: statusId.value,
                priority: priority.value,
                story_points:
                    parsedPoints !== null && Number.isFinite(parsedPoints)
                        ? parsedPoints
                        : null,
                start_date: startDate.value || null,
                due_date: dueDate.value || null,
                label_ids: selectedLabelIds.value,
                assignee_id: assigneeId.value,
                parent_id: parentId.value,
                sprint_id: sprintId.value,
                custom_fields: customFields.value.map((field) => ({
                    custom_field_id: field.id,
                    value: customValues.value[field.id] ?? null,
                })),
            },
        );

        toast.success(`${response.data.key} created`);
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
            class="fixed inset-0 z-50 flex items-center justify-center bg-[#292524]/35 px-4 py-8 backdrop-blur-sm"
            @mousedown.self="close"
        >
            <div
                class="flex max-h-full w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-[#E6E2DA] bg-white shadow-2xl"
            >
                <div
                    class="flex items-start justify-between gap-4 border-b border-[#E6E2DA] px-6 py-4"
                >
                    <div>
                        <h2 class="text-lg font-semibold text-[#3B2874]">
                            Create issue
                        </h2>
                        <p class="mt-0.5 text-sm text-[#78716C]">
                            {{ project.key }} · {{ project.name }}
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

                <form
                    class="flex min-h-0 flex-1 flex-col"
                    @submit.prevent="submit"
                >
                    <div
                        class="min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5"
                    >
                        <div
                            v-if="error"
                            class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
                            role="alert"
                        >
                            {{ error }}
                        </div>

                        <p v-if="loadingOptions" class="text-sm text-[#78716C]">
                            Loading project options…
                        </p>

                        <template v-else>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="space-y-1.5">
                                    <label
                                        for="issue-project"
                                        class="text-sm font-medium"
                                    >
                                        Project
                                    </label>
                                    <input
                                        id="issue-project"
                                        :value="`${project.key} · ${project.name}`"
                                        disabled
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] bg-[#F3F1ED] px-3 text-sm text-[#78716C]"
                                    />
                                </div>
                                <div class="space-y-1.5">
                                    <label
                                        for="issue-type"
                                        class="text-sm font-medium"
                                    >
                                        Type
                                    </label>
                                    <select
                                        id="issue-type"
                                        v-model="type"
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] bg-white px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    >
                                        <option
                                            v-for="issueType in ISSUE_TYPES"
                                            :key="issueType"
                                            :value="issueType"
                                        >
                                            {{ typeLabel(issueType) }}
                                        </option>
                                    </select>
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <label
                                    for="issue-title"
                                    class="text-sm font-medium"
                                >
                                    Title
                                </label>
                                <input
                                    id="issue-title"
                                    v-model="title"
                                    required
                                    minlength="2"
                                    maxlength="255"
                                    autofocus
                                    placeholder="What needs to be done?"
                                    class="h-10 w-full rounded-xl border border-[#E6E2DA] px-3 text-sm outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                />
                            </div>

                            <div class="space-y-1.5">
                                <label
                                    for="issue-description"
                                    class="text-sm font-medium"
                                >
                                    Description
                                </label>
                                <textarea
                                    id="issue-description"
                                    v-model="description"
                                    rows="4"
                                    placeholder="Add context, acceptance criteria, or links…"
                                    class="w-full rounded-xl border border-[#E6E2DA] px-3 py-2.5 text-sm outline-none placeholder:text-[#A8A29E] focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                />
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="space-y-1.5">
                                    <label
                                        for="issue-status"
                                        class="text-sm font-medium"
                                    >
                                        Status
                                    </label>
                                    <select
                                        id="issue-status"
                                        v-model="statusId"
                                        required
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] bg-white px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    >
                                        <option
                                            v-for="status in statuses"
                                            :key="status.id"
                                            :value="status.id"
                                        >
                                            {{ status.name }}
                                        </option>
                                    </select>
                                </div>
                                <div class="space-y-1.5">
                                    <label
                                        for="issue-priority"
                                        class="text-sm font-medium"
                                    >
                                        Priority
                                    </label>
                                    <select
                                        id="issue-priority"
                                        v-model="priority"
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] bg-white px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    >
                                        <option
                                            v-for="value in ISSUE_PRIORITIES"
                                            :key="value"
                                            :value="value"
                                        >
                                            {{ priorityLabel(value) }}
                                        </option>
                                    </select>
                                </div>
                                <div class="space-y-1.5">
                                    <label
                                        for="issue-assignee"
                                        class="text-sm font-medium"
                                    >
                                        Assignee
                                    </label>
                                    <select
                                        id="issue-assignee"
                                        v-model="assigneeId"
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] bg-white px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    >
                                        <option :value="null">
                                            Unassigned
                                        </option>
                                        <option
                                            v-for="member in members"
                                            :key="member.user.id"
                                            :value="member.user.id"
                                        >
                                            {{ member.user.name }}
                                        </option>
                                    </select>
                                </div>
                                <div class="space-y-1.5">
                                    <label
                                        for="issue-sprint"
                                        class="text-sm font-medium"
                                    >
                                        Sprint
                                    </label>
                                    <select
                                        id="issue-sprint"
                                        v-model="sprintId"
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] bg-white px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    >
                                        <option :value="null">Backlog</option>
                                        <option
                                            v-for="sprint in availableSprints"
                                            :key="sprint.id"
                                            :value="sprint.id"
                                        >
                                            {{ sprint.name }}
                                        </option>
                                    </select>
                                </div>
                                <div class="space-y-1.5">
                                    <label
                                        for="issue-story-points"
                                        class="text-sm font-medium"
                                    >
                                        Story points
                                    </label>
                                    <input
                                        id="issue-story-points"
                                        v-model="storyPoints"
                                        type="number"
                                        min="0"
                                        max="999"
                                        step="0.5"
                                        placeholder="e.g. 3"
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    />
                                </div>
                                <div class="space-y-1.5">
                                    <label
                                        for="issue-start-date"
                                        class="text-sm font-medium"
                                    >
                                        Start date
                                    </label>
                                    <input
                                        id="issue-start-date"
                                        v-model="startDate"
                                        type="date"
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    />
                                </div>
                                <div class="space-y-1.5">
                                    <label
                                        for="issue-due-date"
                                        class="text-sm font-medium"
                                    >
                                        Due date
                                    </label>
                                    <input
                                        id="issue-due-date"
                                        v-model="dueDate"
                                        type="date"
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="projectLabels.length > 0"
                                class="space-y-1.5"
                            >
                                <span class="block text-sm font-medium">
                                    Labels
                                </span>
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="label in projectLabels"
                                        :key="label.id"
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition"
                                        :class="
                                            selectedLabelIds.includes(label.id)
                                                ? 'border-[#5B4699] bg-[#EDE8FC] text-[#3B2874]'
                                                : 'border-[#E6E2DA] bg-white text-[#57534E] hover:bg-[#FAF9F6]'
                                        "
                                        @click="toggleLabel(label.id)"
                                    >
                                        <span
                                            class="size-2 rounded-full"
                                            :style="{
                                                backgroundColor: label.color,
                                            }"
                                        />
                                        {{ label.name }}
                                    </button>
                                </div>
                            </div>

                            <div v-if="type !== 'epic'" class="space-y-1.5">
                                <label
                                    for="issue-parent"
                                    class="text-sm font-medium"
                                >
                                    {{
                                        type === 'subtask'
                                            ? 'Parent issue'
                                            : 'Parent epic'
                                    }}
                                    <span
                                        v-if="parentRequired"
                                        class="text-red-600"
                                        >*</span
                                    >
                                </label>
                                <select
                                    id="issue-parent"
                                    v-model="parentId"
                                    :required="parentRequired"
                                    class="h-10 w-full rounded-xl border border-[#E6E2DA] bg-white px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                >
                                    <option :value="null">
                                        {{
                                            parentRequired
                                                ? 'Select a parent'
                                                : 'No parent'
                                        }}
                                    </option>
                                    <option
                                        v-for="issue in parentOptions"
                                        :key="issue.id"
                                        :value="issue.id"
                                    >
                                        {{ issue.key }} · {{ issue.title }}
                                    </option>
                                </select>
                            </div>

                            <fieldset
                                v-if="customFields.length > 0"
                                class="space-y-4 border-t border-[#E6E2DA] pt-4"
                            >
                                <legend
                                    class="mb-3 text-sm font-semibold text-[#3B2874]"
                                >
                                    Custom fields
                                </legend>
                                <div
                                    v-for="field in customFields"
                                    :key="field.id"
                                    class="space-y-1.5"
                                >
                                    <label
                                        :for="`custom-field-${field.id}`"
                                        class="text-sm font-medium"
                                    >
                                        {{ field.name }}
                                        <span
                                            v-if="field.is_required"
                                            class="text-red-600"
                                            >*</span
                                        >
                                    </label>

                                    <select
                                        v-if="field.field_type === 'select'"
                                        :id="`custom-field-${field.id}`"
                                        v-model="customValues[field.id]"
                                        :required="field.is_required"
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] bg-white px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    >
                                        <option :value="null">
                                            Select an option
                                        </option>
                                        <option
                                            v-for="option in field.options ??
                                            []"
                                            :key="option"
                                            :value="option"
                                        >
                                            {{ option }}
                                        </option>
                                    </select>

                                    <select
                                        v-else-if="field.field_type === 'user'"
                                        :id="`custom-field-${field.id}`"
                                        v-model="customValues[field.id]"
                                        :required="field.is_required"
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] bg-white px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    >
                                        <option :value="null">
                                            Select a user
                                        </option>
                                        <option
                                            v-for="member in members"
                                            :key="member.user.id"
                                            :value="member.user.id"
                                        >
                                            {{ member.user.name }}
                                        </option>
                                    </select>

                                    <input
                                        v-else
                                        :id="`custom-field-${field.id}`"
                                        v-model="customValues[field.id]"
                                        :type="
                                            field.field_type === 'number'
                                                ? 'number'
                                                : field.field_type === 'date'
                                                  ? 'date'
                                                  : 'text'
                                        "
                                        :required="field.is_required"
                                        class="h-10 w-full rounded-xl border border-[#E6E2DA] px-3 text-sm outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                                    />
                                </div>
                            </fieldset>
                        </template>
                    </div>

                    <div
                        class="flex justify-end gap-2 border-t border-[#E6E2DA] px-6 py-4"
                    >
                        <button
                            type="button"
                            class="h-10 rounded-xl border border-[#E6E2DA] px-4 text-sm font-medium hover:bg-[#F3F1ED]"
                            @click="close"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="!canSubmit"
                            class="h-10 rounded-xl bg-[#D8CCF8] px-4 text-sm font-semibold text-[#3B2874] hover:bg-[#CBBBF3] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ loading ? 'Creating…' : 'Create issue' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
