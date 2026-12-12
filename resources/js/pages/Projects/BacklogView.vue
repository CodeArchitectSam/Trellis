<script setup lang="ts">
import {
    CalendarDays,
    CheckCircle2,
    ChevronDown,
    Inbox,
    Pencil,
    Play,
    Plus,
    RefreshCw,
    Sparkles,
    Trash2,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import draggable from 'vuedraggable';
import BulkActionBar from '@/components/board/BulkActionBar.vue';
import IssueCard from '@/components/board/IssueCard.vue';
import InlineIssueCreate from '@/components/issues/InlineIssueCreate.vue';
import IssueDetailDrawer from '@/components/issues/IssueDetailDrawer.vue';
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
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import {
    formatDuration,
    sprintStatusClass,
    sprintStatusLabel,
} from '@/lib/board';
import type {
    BoardDragChange,
    BoardIssue,
    BoardMember,
    BoardProject,
    IssuePriority,
    Paginated,
    Sprint,
    StatusCategory,
    WorkflowStatus,
} from '@/types/board';
import { toast } from 'vue-sonner';

const props = withDefaults(
    defineProps<{
        project: BoardProject;
        canManageSprints: boolean;
        canEdit?: boolean;
    }>(),
    {
        canEdit: true,
    },
);

const PAGE_SIZE = 100;
const MAX_PAGES = 50;
const BACKLOG_KEY = 'backlog';

const sprints = ref<Sprint[]>([]);
const statuses = ref<WorkflowStatus[]>([]);
const members = ref<BoardMember[]>([]);
const issues = ref<BoardIssue[]>([]);
const containers = ref<Record<string, BoardIssue[]>>({});
const loading = ref(false);
const error = ref<string | null>(null);
const movingIds = ref<number[]>([]);
const selectedIssueId = ref<number | null>(null);
const selectedIds = ref<number[]>([]);
const bulking = ref(false);

const createOpen = ref(false);
const creating = ref(false);
const newSprint = ref({ name: '', starts_at: '', ends_at: '' });
const startingId = ref<number | null>(null);

const editOpen = ref(false);
const savingSprint = ref(false);
const editingSprint = ref<Sprint | null>(null);
const editSprintForm = ref({ name: '', starts_at: '', ends_at: '' });

const completeOpen = ref(false);
const completing = ref(false);
const completingSprint = ref<Sprint | null>(null);
const moveIncompleteTo = ref<'backlog' | 'next'>('backlog');

const deleteSprintTarget = ref<Sprint | null>(null);
const deletingSprint = ref(false);
const showCompleted = ref(false);

const statusMap = computed<Map<number, WorkflowStatus>>(
    () => new Map(statuses.value.map((status) => [status.id, status])),
);

const planningSprints = computed<Sprint[]>(() =>
    sprints.value
        .filter((sprint) => sprint.status !== 'completed')
        .sort((left, right) => {
            if (left.status !== right.status) {
                return left.status === 'active' ? -1 : 1;
            }

            return (
                (left.starts_at ?? '').localeCompare(right.starts_at ?? '') ||
                left.id - right.id
            );
        }),
);

const activeSprint = computed<Sprint | null>(
    () => sprints.value.find((sprint) => sprint.status === 'active') ?? null,
);

const completedSprints = computed<Sprint[]>(() =>
    sprints.value
        .filter((sprint) => sprint.status === 'completed')
        .sort((left, right) =>
            (right.completed_at ?? '').localeCompare(left.completed_at ?? ''),
        ),
);

const nextPlannedSprint = computed<Sprint | null>(() => {
    const current = completingSprint.value;

    if (current === null) {
        return null;
    }

    const candidates = sprints.value
        .filter(
            (sprint) => sprint.status === 'planned' && sprint.id !== current.id,
        )
        .sort(
            (left, right) =>
                (left.starts_at ?? '').localeCompare(right.starts_at ?? '') ||
                left.id - right.id,
        );

    return candidates[0] ?? null;
});

const backlogIssues = computed<BoardIssue[]>(
    () => containers.value[BACKLOG_KEY] ?? [],
);

const unfinishedCount = computed<number>(() => {
    const sprint = completingSprint.value;

    if (sprint === null) {
        return 0;
    }

    return (containers.value[`sprint-${sprint.id}`] ?? []).filter(
        (issue) => !isDone(issue),
    ).length;
});

function isDone(issue: BoardIssue): boolean {
    return statusMap.value.get(issue.status_id)?.category === 'done';
}

function sprintKey(sprintId: number): string {
    return `sprint-${sprintId}`;
}

function categoryFor(issue: BoardIssue): StatusCategory {
    return statusMap.value.get(issue.status_id)?.category ?? 'todo';
}

function sprintProgress(sprint: Sprint): number {
    const items = containers.value[sprintKey(sprint.id)] ?? [];

    if (items.length === 0) {
        return 0;
    }

    return Math.round(
        (items.filter((issue) => isDone(issue)).length / items.length) * 100,
    );
}

function sprintDoneCount(sprint: Sprint): number {
    return (containers.value[sprintKey(sprint.id)] ?? []).filter((issue) =>
        isDone(issue),
    ).length;
}

function sprintPoints(sprint: Sprint): { total: number; done: number } {
    const items = containers.value[sprintKey(sprint.id)] ?? [];
    let total = 0;
    let done = 0;

    for (const item of items) {
        const pts = item.story_points ?? 0;
        total += pts;

        if (isDone(item)) {
            done += pts;
        }
    }

    return { total, done };
}

function sprintTime(sprint: Sprint): {
    estimated: number;
    logged: number;
    remaining: number;
} {
    const items = containers.value[sprintKey(sprint.id)] ?? [];
    let estimated = 0;
    let logged = 0;
    let remaining = 0;

    for (const item of items) {
        const est = item.original_estimate_minutes ?? 0;
        const log = item.logged_minutes ?? 0;
        estimated += est;
        logged += log;
        remaining += item.remaining_estimate_minutes ?? Math.max(0, est - log);
    }

    return { estimated, logged, remaining };
}

function sprintCapacity(sprint: Sprint): {
    key: string;
    name: string;
    issues: number;
    points: number;
    remainingMinutes: number;
}[] {
    const items = containers.value[sprintKey(sprint.id)] ?? [];
    const byAssignee = new Map<
        string,
        {
            key: string;
            name: string;
            issues: number;
            points: number;
            remainingMinutes: number;
        }
    >();

    for (const item of items) {
        const key =
            item.assignee_id !== null ? String(item.assignee_id) : 'unassigned';
        const existing = byAssignee.get(key) ?? {
            key,
            name: item.assignee?.name ?? 'Unassigned',
            issues: 0,
            points: 0,
            remainingMinutes: 0,
        };
        existing.issues += 1;
        existing.points += item.story_points ?? 0;
        const est = item.original_estimate_minutes ?? 0;
        const log = item.logged_minutes ?? 0;
        existing.remainingMinutes +=
            item.remaining_estimate_minutes ?? Math.max(0, est - log);
        byAssignee.set(key, existing);
    }

    return [...byAssignee.values()].sort(
        (left, right) => right.issues - left.issues,
    );
}

const backlogPoints = computed<number>(() =>
    backlogIssues.value.reduce(
        (sum, issue) => sum + (issue.story_points ?? 0),
        0,
    ),
);

const planableIssues = computed<BoardIssue[]>(() =>
    issues.value.filter(
        (issue) => issue.type !== 'epic' && issue.type !== 'subtask',
    ),
);

function toggleSelect(issueId: number): void {
    if (selectedIds.value.includes(issueId)) {
        selectedIds.value = selectedIds.value.filter((id) => id !== issueId);
    } else {
        selectedIds.value = [...selectedIds.value, issueId];
    }
}

function selectAllPlanable(): void {
    selectedIds.value = planableIssues.value.map((issue) => issue.id);
}

function clearSelection(): void {
    selectedIds.value = [];
}

function onInlineCreated(created: BoardIssue): void {
    issues.value = [...issues.value, created];
    buildContainers();
}

async function bulkUpdate(patch: {
    status_id?: number;
    priority?: IssuePriority;
    sprint_id?: number | null;
    assignee_id?: number | null;
}): Promise<void> {
    if (selectedIds.value.length === 0 || bulking.value) {
        return;
    }

    bulking.value = true;

    try {
        const response = await api.post<{ data: BoardIssue[] }>(
            `/projects/${props.project.id}/issues/bulk`,
            {
                action: 'update',
                issue_ids: selectedIds.value,
                ...patch,
            },
        );
        const byId = new Map(response.data.map((issue) => [issue.id, issue]));
        issues.value = issues.value.map((issue) => byId.get(issue.id) ?? issue);
        buildContainers();
        toast.success(
            `Updated ${response.data.length} issue${response.data.length === 1 ? '' : 's'}`,
        );
        selectedIds.value = [];
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        bulking.value = false;
    }
}

async function bulkDelete(): Promise<void> {
    if (selectedIds.value.length === 0 || bulking.value) {
        return;
    }

    bulking.value = true;

    try {
        const response = await api.post<{
            meta: { deleted_count: number; deleted_ids: number[] };
        }>(`/projects/${props.project.id}/issues/bulk`, {
            action: 'delete',
            issue_ids: selectedIds.value,
        });
        const deleted = new Set(response.meta.deleted_ids);
        issues.value = issues.value.filter((issue) => !deleted.has(issue.id));
        buildContainers();
        toast.success(
            `Deleted ${response.meta.deleted_count} issue${response.meta.deleted_count === 1 ? '' : 's'}`,
        );
        selectedIds.value = [];
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        bulking.value = false;
    }
}

function formatDate(value: string | null): string | null {
    if (value === null || value === '') {
        return null;
    }

    const date = new Date(`${value}T00:00:00`);

    return Number.isNaN(date.getTime())
        ? null
        : date.toLocaleDateString(undefined, {
              month: 'short',
              day: 'numeric',
          });
}

function sprintDates(sprint: Sprint): string | null {
    const start = formatDate(sprint.starts_at);
    const end = formatDate(sprint.ends_at);

    if (start === null && end === null) {
        return null;
    }

    return `${start ?? 'TBC'} → ${end ?? 'TBC'}`;
}

function isMoving(issueId: number): boolean {
    return movingIds.value.includes(issueId);
}

function byIssueOrder(left: BoardIssue, right: BoardIssue): number {
    return (
        left.position - right.position || left.issue_number - right.issue_number
    );
}

function buildContainers(): void {
    const planable = issues.value
        .filter((issue) => issue.type !== 'epic' && issue.type !== 'subtask')
        .sort(byIssueOrder);
    const next: Record<string, BoardIssue[]> = {
        [BACKLOG_KEY]: planable.filter((issue) => issue.sprint_id === null),
    };

    for (const sprint of planningSprints.value) {
        next[sprintKey(sprint.id)] = planable.filter(
            (issue) => issue.sprint_id === sprint.id,
        );
    }

    containers.value = next;
}

watch(planningSprints, buildContainers);

async function fetchAllIssues(projectId: number): Promise<BoardIssue[]> {
    const collected: BoardIssue[] = [];
    let page = 1;

    for (let attempt = 0; attempt < MAX_PAGES; attempt += 1) {
        const response = await api.get<Paginated<BoardIssue>>(
            `/projects/${projectId}/issues`,
            { query: { per_page: PAGE_SIZE, page } },
        );

        collected.push(...response.data);

        if (!response.links?.next) {
            break;
        }

        page += 1;
    }

    return collected;
}

async function load(silent = false): Promise<void> {
    if (!silent) {
        loading.value = true;
    }

    error.value = null;

    try {
        const [sprintResponse, statusResponse, memberResponse, loadedIssues] =
            await Promise.all([
                api.get<{ data: Sprint[] }>(
                    `/projects/${props.project.id}/sprints`,
                ),
                api.get<{ data: WorkflowStatus[] }>(
                    `/projects/${props.project.id}/workflow-statuses`,
                ),
                api.get<Paginated<BoardMember>>(
                    `/workspaces/${props.project.workspace_id}/members`,
                    { query: { per_page: 100 } },
                ),
                fetchAllIssues(props.project.id),
            ]);

        sprints.value = sprintResponse.data;
        statuses.value = statusResponse.data;
        members.value = memberResponse.data;
        issues.value = loadedIssues;
        buildContainers();
        const validIds = new Set(loadedIssues.map((issue) => issue.id));
        selectedIds.value = selectedIds.value.filter((id) => validIds.has(id));
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}

function positionForIndex(items: BoardIssue[], index: number): number {
    if (items.length === 0) {
        return 1;
    }

    const target = Math.max(0, Math.min(index, items.length));

    if (target === 0) {
        return items[0].position - 1;
    }

    if (target >= items.length) {
        return items[items.length - 1].position + 1;
    }

    return (items[target - 1].position + items[target].position) / 2;
}

async function persistDrop(
    key: string,
    element: BoardIssue,
    newIndex: number,
): Promise<void> {
    const sprintId =
        key === BACKLOG_KEY
            ? null
            : (planningSprints.value.find(
                  (sprint) => sprintKey(sprint.id) === key,
              )?.id ?? null);

    if (sprintId === null && key !== BACKLOG_KEY) {
        return;
    }

    const others = (containers.value[key] ?? []).filter(
        (issue) => issue.id !== element.id,
    );
    const position = positionForIndex(others, newIndex);
    const previous = {
        sprint_id: element.sprint_id,
        position: element.position,
    };

    element.sprint_id = sprintId;
    element.position = position;
    movingIds.value = [...movingIds.value, element.id];

    try {
        const response = await api.patch<{ data: BoardIssue }>(
            `/issues/${element.id}`,
            { sprint_id: sprintId, position },
        );

        element.sprint_id = response.data.sprint_id;
        element.position = response.data.position;
        element.status_id = response.data.status_id;

        if (response.data.status !== undefined) {
            element.status = response.data.status;
        }
    } catch (caught) {
        element.sprint_id = previous.sprint_id;
        element.position = previous.position;
        toast.error(apiErrorMessage(caught));
        await load(true);
    } finally {
        movingIds.value = movingIds.value.filter((id) => id !== element.id);
    }
}

function onDragChange(key: string, change: BoardDragChange): void {
    const entry = change.added ?? change.moved;

    if (entry === undefined) {
        return;
    }

    void persistDrop(key, entry.element, entry.newIndex);
}

async function createSprint(): Promise<void> {
    if (creating.value) {
        return;
    }

    creating.value = true;

    try {
        await api.post(`/projects/${props.project.id}/sprints`, {
            name: newSprint.value.name.trim(),
            starts_at: newSprint.value.starts_at || null,
            ends_at: newSprint.value.ends_at || null,
        });

        toast.success('Sprint created');
        createOpen.value = false;
        newSprint.value = { name: '', starts_at: '', ends_at: '' };
        await load(true);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creating.value = false;
    }
}

function openEdit(sprint: Sprint): void {
    editingSprint.value = sprint;
    editSprintForm.value = {
        name: sprint.name,
        starts_at: sprint.starts_at ?? '',
        ends_at: sprint.ends_at ?? '',
    };
    editOpen.value = true;
}

async function saveSprint(): Promise<void> {
    const sprint = editingSprint.value;

    if (sprint === null || savingSprint.value) {
        return;
    }

    savingSprint.value = true;

    try {
        await api.patch(`/projects/${props.project.id}/sprints/${sprint.id}`, {
            name: editSprintForm.value.name.trim(),
            starts_at: editSprintForm.value.starts_at || null,
            ends_at: editSprintForm.value.ends_at || null,
        });

        toast.success('Sprint updated');
        editOpen.value = false;
        editingSprint.value = null;
        await load(true);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        savingSprint.value = false;
    }
}

async function startSprint(sprint: Sprint): Promise<void> {
    if (startingId.value !== null) {
        return;
    }

    startingId.value = sprint.id;

    try {
        await api.post(
            `/projects/${props.project.id}/sprints/${sprint.id}/start`,
        );
        toast.success(`${sprint.name} started`);
        await load(true);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        startingId.value = null;
    }
}

function openComplete(sprint: Sprint): void {
    completingSprint.value = sprint;
    moveIncompleteTo.value =
        nextPlannedSprint.value === null ? 'backlog' : 'next';
    completeOpen.value = true;
}

async function completeSprint(): Promise<void> {
    const sprint = completingSprint.value;

    if (sprint === null || completing.value) {
        return;
    }

    completing.value = true;

    try {
        const response = await api.post<{
            meta: { moved_issues: number };
        }>(`/projects/${props.project.id}/sprints/${sprint.id}/complete`, {
            move_incomplete_to: moveIncompleteTo.value,
        });

        const moved = response.meta.moved_issues;
        toast.success(
            moved === 0
                ? `${sprint.name} completed`
                : `${sprint.name} completed — ${moved} issue${moved === 1 ? '' : 's'} moved`,
        );
        completeOpen.value = false;
        completingSprint.value = null;
        await load(true);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        completing.value = false;
    }
}

async function confirmDeleteSprint(): Promise<void> {
    const target = deleteSprintTarget.value;

    if (target === null || deletingSprint.value) {
        return;
    }

    deletingSprint.value = true;

    try {
        await api.delete(`/projects/${props.project.id}/sprints/${target.id}`);
        deleteSprintTarget.value = null;
        toast.success(`${target.name} deleted`);
        await load(true);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deletingSprint.value = false;
    }
}

function openIssue(issueId: number): void {
    selectedIssueId.value = issueId;
}

function onDrawerOpen(value: boolean): void {
    if (value) {
        return;
    }

    selectedIssueId.value = null;
    void load(true);
}

onMounted(() => {
    void load();
});
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h1 class="truncate text-xl font-semibold">
                        {{ project.name }}
                    </h1>
                    <Badge variant="secondary">{{ project.key }}</Badge>
                </div>
                <p
                    v-if="project.description"
                    class="mt-1 max-w-2xl text-sm text-muted-foreground"
                >
                    {{ project.description }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <ProjectNav
                    :project-id="project.id"
                    active="backlog"
                    :can-manage="canManageSprints"
                />
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="loading"
                    @click="load()"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{ 'animate-spin': loading }"
                    />
                    Refresh
                </Button>
                <Button
                    v-if="canManageSprints"
                    size="sm"
                    @click="createOpen = true"
                >
                    <Plus class="size-4" />
                    New sprint
                </Button>
            </div>
        </div>

        <div v-if="loading && sprints.length === 0" class="space-y-4">
            <div class="grid gap-4 lg:grid-cols-2">
                <Skeleton v-for="index in 2" :key="index" class="h-56 w-full" />
            </div>
            <Skeleton class="h-64 w-full" />
        </div>

        <div
            v-else-if="error"
            class="flex flex-1 flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border p-8 text-center"
        >
            <p class="text-sm font-medium">Unable to load the backlog</p>
            <p class="max-w-md text-sm text-muted-foreground">{{ error }}</p>
            <Button size="sm" variant="outline" @click="load()">
                <RefreshCw class="size-4" />
                Try again
            </Button>
        </div>

        <template v-else>
            <div
                v-if="planningSprints.length === 0"
                class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-border p-8 text-center"
            >
                <Sparkles class="size-8 text-muted-foreground" />
                <p class="text-sm font-medium">No sprints planned yet</p>
                <p class="max-w-md text-sm text-muted-foreground">
                    Create a sprint, then drag issues from the backlog to plan
                    the work.
                </p>
                <Button
                    v-if="canManageSprints"
                    size="sm"
                    variant="outline"
                    @click="createOpen = true"
                >
                    <Plus class="size-4" />
                    Create sprint
                </Button>
            </div>

            <div v-else class="grid items-start gap-4 lg:grid-cols-2">
                <section
                    v-for="sprint in planningSprints"
                    :key="sprint.id"
                    class="flex flex-col rounded-xl border border-border bg-muted/30"
                >
                    <header
                        class="space-y-2 border-b border-border px-3 py-2.5"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <h2 class="truncate text-sm font-semibold">
                                    {{ sprint.name }}
                                </h2>
                                <Badge
                                    variant="outline"
                                    class="shrink-0 px-1.5 py-0 text-[10px]"
                                    :class="sprintStatusClass(sprint.status)"
                                >
                                    {{ sprintStatusLabel(sprint.status) }}
                                </Badge>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <Button
                                    v-if="canManageSprints"
                                    size="sm"
                                    variant="ghost"
                                    class="h-7 w-7 p-0"
                                    aria-label="Edit sprint"
                                    title="Edit sprint"
                                    @click="openEdit(sprint)"
                                >
                                    <Pencil class="size-3.5" />
                                </Button>
                                <Button
                                    v-if="
                                        canManageSprints &&
                                        sprint.status === 'planned'
                                    "
                                    size="sm"
                                    variant="ghost"
                                    class="h-7 w-7 p-0 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    aria-label="Delete sprint"
                                    title="Delete sprint"
                                    @click="deleteSprintTarget = sprint"
                                >
                                    <Trash2 class="size-3.5" />
                                </Button>
                                <Button
                                    v-if="
                                        canManageSprints &&
                                        sprint.status === 'planned'
                                    "
                                    size="sm"
                                    variant="outline"
                                    class="h-7 gap-1 px-2 text-xs"
                                    :disabled="
                                        activeSprint !== null ||
                                        startingId === sprint.id
                                    "
                                    :title="
                                        activeSprint !== null
                                            ? 'Complete the active sprint first'
                                            : 'Start sprint'
                                    "
                                    @click="startSprint(sprint)"
                                >
                                    <Spinner
                                        v-if="startingId === sprint.id"
                                        class="size-3.5"
                                    />
                                    <Play v-else class="size-3.5" />
                                    Start
                                </Button>
                                <Button
                                    v-if="
                                        canManageSprints &&
                                        sprint.status === 'active'
                                    "
                                    size="sm"
                                    variant="outline"
                                    class="h-7 gap-1 px-2 text-xs"
                                    @click="openComplete(sprint)"
                                >
                                    <CheckCircle2 class="size-3.5" />
                                    Complete
                                </Button>
                            </div>
                        </div>

                        <div
                            class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-muted-foreground"
                        >
                            <span class="flex items-center gap-1.5">
                                <CalendarDays class="size-3.5" />
                                {{ sprintDates(sprint) ?? 'No dates set' }}
                            </span>
                            <span>
                                {{ sprintDoneCount(sprint) }} /
                                {{
                                    (containers[sprintKey(sprint.id)] ?? [])
                                        .length
                                }}
                                done
                                <template v-if="sprintPoints(sprint).total > 0">
                                    · {{ sprintPoints(sprint).done }} /
                                    {{ sprintPoints(sprint).total }} pts
                                </template>
                                <template
                                    v-if="
                                        sprintTime(sprint).estimated > 0 ||
                                        sprintTime(sprint).logged > 0
                                    "
                                >
                                    ·
                                    {{
                                        formatDuration(
                                            sprintTime(sprint).logged,
                                        ) || '0m'
                                    }}
                                    /
                                    {{
                                        formatDuration(
                                            sprintTime(sprint).estimated,
                                        ) || '0m'
                                    }}
                                </template>
                            </span>
                        </div>

                        <div
                            v-if="sprintCapacity(sprint).length > 0"
                            class="flex flex-wrap gap-1"
                        >
                            <span
                                v-for="cap in sprintCapacity(sprint)"
                                :key="cap.key"
                                class="rounded-md bg-background/80 px-1.5 py-0.5 text-[10px] text-muted-foreground"
                            >
                                {{ cap.name }}: {{ cap.issues }}
                                <template v-if="cap.points > 0">
                                    · {{ cap.points }}p
                                </template>
                                <template v-if="cap.remainingMinutes > 0">
                                    ·
                                    {{ formatDuration(cap.remainingMinutes) }}
                                    rem
                                </template>
                            </span>
                        </div>

                        <div
                            class="h-1.5 overflow-hidden rounded-full bg-background"
                            role="progressbar"
                            :aria-valuenow="sprintProgress(sprint)"
                            aria-valuemin="0"
                            aria-valuemax="100"
                        >
                            <div
                                class="h-full rounded-full bg-primary transition-all"
                                :style="{
                                    width: `${sprintProgress(sprint)}%`,
                                }"
                            />
                        </div>
                    </header>

                    <div class="relative">
                        <draggable
                            :list="containers[sprintKey(sprint.id)]"
                            item-key="id"
                            group="planning"
                            :disabled="!canEdit"
                            :animation="150"
                            ghost-class="opacity-40"
                            class="min-h-24 space-y-2 p-2"
                            @change="onDragChange(sprintKey(sprint.id), $event)"
                        >
                            <template #item="{ element }">
                                <IssueCard
                                    :issue="element"
                                    :moving="isMoving(element.id)"
                                    :selectable="canEdit"
                                    :selected="selectedIds.includes(element.id)"
                                    @open="openIssue(element.id)"
                                    @toggle-select="toggleSelect"
                                />
                            </template>
                        </draggable>

                        <div
                            v-if="
                                (containers[sprintKey(sprint.id)] ?? [])
                                    .length === 0
                            "
                            class="pointer-events-none absolute inset-x-2 top-2 rounded-lg border border-dashed border-border/70 px-2 py-6 text-center text-xs text-muted-foreground"
                        >
                            Drop issues here to plan this sprint
                        </div>
                    </div>

                    <div v-if="canEdit" class="px-2 pb-2">
                        <InlineIssueCreate
                            :project-id="project.id"
                            :sprint-id="sprint.id"
                            @created="onInlineCreated"
                        />
                    </div>
                </section>
            </div>

            <section
                class="flex flex-col rounded-xl border border-border bg-card/40"
            >
                <header
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-3 py-2.5"
                >
                    <div class="flex items-center gap-2">
                        <Inbox class="size-4 text-muted-foreground" />
                        <h2 class="text-sm font-semibold">Backlog</h2>
                        <span
                            class="rounded-full bg-muted px-1.5 text-[11px] font-medium text-muted-foreground"
                        >
                            {{ backlogIssues.length }}
                        </span>
                        <span
                            v-if="backlogPoints > 0"
                            class="rounded-full bg-primary/10 px-1.5 text-[11px] font-medium text-primary"
                        >
                            {{ backlogPoints }} pts
                        </span>
                    </div>
                    <span class="text-[11px] text-muted-foreground">
                        Unscheduled work — drag into a sprint to plan it
                    </span>
                </header>

                <div class="relative">
                    <draggable
                        :list="containers[BACKLOG_KEY]"
                        item-key="id"
                        group="planning"
                        :disabled="!canEdit"
                        :animation="150"
                        ghost-class="opacity-40"
                        class="min-h-32 space-y-2 p-2"
                        @change="onDragChange(BACKLOG_KEY, $event)"
                    >
                        <template #item="{ element }">
                            <IssueCard
                                :issue="element"
                                :moving="isMoving(element.id)"
                                :selectable="canEdit"
                                :selected="selectedIds.includes(element.id)"
                                @open="openIssue(element.id)"
                                @toggle-select="toggleSelect"
                            />
                        </template>
                    </draggable>

                    <div
                        v-if="backlogIssues.length === 0"
                        class="pointer-events-none absolute inset-x-2 top-2 rounded-lg border border-dashed border-border/70 px-2 py-8 text-center text-xs text-muted-foreground"
                    >
                        The backlog is empty. Drag issues here to remove them
                        from a sprint.
                    </div>
                </div>

                <div v-if="canEdit" class="px-2 pb-2">
                    <InlineIssueCreate
                        :project-id="project.id"
                        :sprint-id="null"
                        @created="onInlineCreated"
                    />
                </div>
            </section>

            <section
                v-if="completedSprints.length > 0"
                class="rounded-xl border border-border bg-card/30"
            >
                <button
                    type="button"
                    class="flex w-full items-center justify-between px-4 py-3 text-left text-sm font-semibold hover:bg-muted/30"
                    @click="showCompleted = !showCompleted"
                >
                    <span>
                        Completed sprints ({{ completedSprints.length }})
                    </span>
                    <ChevronDown
                        class="size-4 text-muted-foreground transition-transform"
                        :class="{ 'rotate-180': showCompleted }"
                    />
                </button>

                <div
                    v-if="showCompleted"
                    class="divide-y divide-border border-t border-border"
                >
                    <div
                        v-for="sprint in completedSprints"
                        :key="sprint.id"
                        class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                    >
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-medium">{{
                                    sprint.name
                                }}</span>
                                <Badge
                                    variant="outline"
                                    class="px-1.5 py-0 text-[10px]"
                                    :class="sprintStatusClass(sprint.status)"
                                >
                                    {{ sprintStatusLabel(sprint.status) }}
                                </Badge>
                            </div>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                {{ sprintDates(sprint) ?? 'No dates set' }} ·
                                {{ sprint.completed_issues_count ?? 0 }} /
                                {{ sprint.issues_count ?? 0 }} done
                            </p>
                        </div>

                        <Button
                            v-if="canManageSprints"
                            size="sm"
                            variant="ghost"
                            class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                            aria-label="Delete completed sprint"
                            @click="deleteSprintTarget = sprint"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
            </section>
        </template>
    </div>

    <BulkActionBar
        v-if="canEdit"
        :selected-count="selectedIds.length"
        :total-count="planableIssues.length"
        :statuses="statuses"
        :sprints="sprints"
        :members="members"
        :busy="bulking"
        :can-delete="canManageSprints"
        @select-all="selectAllPlanable"
        @clear="clearSelection"
        @move-status="(statusId) => bulkUpdate({ status_id: statusId })"
        @assign="(assigneeId) => bulkUpdate({ assignee_id: assigneeId })"
        @move-sprint="(sprintId) => bulkUpdate({ sprint_id: sprintId })"
        @set-priority="(priority) => bulkUpdate({ priority })"
        @delete="bulkDelete"
    />

    <Dialog v-model:open="createOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Create sprint</DialogTitle>
                <DialogDescription>
                    Planned sprints can be filled from the backlog and started
                    when your team is ready.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-3" @submit.prevent="createSprint">
                <div class="space-y-1.5">
                    <label class="text-sm font-medium" for="sprint-name">
                        Name
                    </label>
                    <Input
                        id="sprint-name"
                        v-model="newSprint.name"
                        placeholder="Sprint 12"
                        maxlength="120"
                        required
                    />
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label class="text-sm font-medium" for="sprint-start">
                            Starts
                        </label>
                        <Input
                            id="sprint-start"
                            v-model="newSprint.starts_at"
                            type="date"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-sm font-medium" for="sprint-end">
                            Ends
                        </label>
                        <Input
                            id="sprint-end"
                            v-model="newSprint.ends_at"
                            type="date"
                        />
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="createOpen = false"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        :disabled="creating || newSprint.name.trim().length < 2"
                    >
                        <Spinner v-if="creating" class="size-4" />
                        Create sprint
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="editOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Edit sprint</DialogTitle>
                <DialogDescription>
                    Update the sprint name or planned date range.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-3" @submit.prevent="saveSprint">
                <div class="space-y-1.5">
                    <label class="text-sm font-medium" for="edit-sprint-name">
                        Name
                    </label>
                    <Input
                        id="edit-sprint-name"
                        v-model="editSprintForm.name"
                        placeholder="Sprint 12"
                        maxlength="120"
                        required
                    />
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label
                            class="text-sm font-medium"
                            for="edit-sprint-start"
                        >
                            Starts
                        </label>
                        <Input
                            id="edit-sprint-start"
                            v-model="editSprintForm.starts_at"
                            type="date"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <label
                            class="text-sm font-medium"
                            for="edit-sprint-end"
                        >
                            Ends
                        </label>
                        <Input
                            id="edit-sprint-end"
                            v-model="editSprintForm.ends_at"
                            type="date"
                        />
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="savingSprint"
                        @click="editOpen = false"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        :disabled="
                            savingSprint ||
                            editSprintForm.name.trim().length < 2
                        "
                    >
                        <Spinner v-if="savingSprint" class="size-4" />
                        Save sprint
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="completeOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Complete {{ completingSprint?.name }}</DialogTitle>
                <DialogDescription>
                    {{ unfinishedCount }}
                    {{ unfinishedCount === 1 ? 'issue is' : 'issues are' }}
                    not in a done status. Choose where they should go. Issues
                    already done stay attached to the sprint for reporting.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-2">
                <button
                    type="button"
                    class="w-full rounded-lg border p-3 text-left transition"
                    :class="
                        moveIncompleteTo === 'backlog'
                            ? 'border-primary bg-primary/5 ring-1 ring-primary/30'
                            : 'border-border hover:bg-muted/50'
                    "
                    @click="moveIncompleteTo = 'backlog'"
                >
                    <span class="text-sm font-medium">Move to backlog</span>
                    <span class="mt-0.5 block text-xs text-muted-foreground">
                        Unscheduled work returns to the backlog for
                        re-prioritisation.
                    </span>
                </button>

                <button
                    type="button"
                    class="w-full rounded-lg border p-3 text-left transition disabled:cursor-not-allowed disabled:opacity-60"
                    :class="
                        moveIncompleteTo === 'next'
                            ? 'border-primary bg-primary/5 ring-1 ring-primary/30'
                            : 'border-border hover:bg-muted/50'
                    "
                    :disabled="nextPlannedSprint === null"
                    @click="moveIncompleteTo = 'next'"
                >
                    <span class="text-sm font-medium">
                        Move to next sprint
                        <template v-if="nextPlannedSprint !== null">
                            ({{ nextPlannedSprint.name }})
                        </template>
                    </span>
                    <span class="mt-0.5 block text-xs text-muted-foreground">
                        {{
                            nextPlannedSprint === null
                                ? 'There is no planned sprint to carry work into.'
                                : 'Unfinished work carries straight into the next planned sprint.'
                        }}
                    </span>
                </button>
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    @click="completeOpen = false"
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    :disabled="completing"
                    @click="completeSprint"
                >
                    <Spinner v-if="completing" class="size-4" />
                    Complete sprint
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="deleteSprintTarget !== null"
        @update:open="(open) => !open && (deleteSprintTarget = null)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle
                    >Delete {{ deleteSprintTarget?.name }}?</DialogTitle
                >
                <DialogDescription>
                    Any issues attached to this sprint will be moved back to the
                    backlog.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="deletingSprint"
                    @click="deleteSprintTarget = null"
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="deletingSprint"
                    @click="confirmDeleteSprint"
                >
                    <Spinner v-if="deletingSprint" class="size-4" />
                    Delete sprint
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <IssueDetailDrawer
        :open="selectedIssueId !== null"
        :issue-id="selectedIssueId"
        :project-id="project.id"
        :workspace-id="project.workspace_id"
        :can-manage-sprints="canManageSprints"
        :can-edit="canEdit"
        @update:open="onDrawerOpen"
        @select-issue="(id) => (selectedIssueId = id)"
    />
</template>
