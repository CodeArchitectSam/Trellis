<script setup lang="ts">
import {
    CalendarRange,
    CheckCircle2,
    ChevronRight,
    Layers,
    List,
    RefreshCw,
    UserRound,
} from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import IssueDetailDrawer from '@/components/issues/IssueDetailDrawer.vue';
import ProjectNav from '@/components/projects/ProjectNav.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { getInitials } from '@/composables/useInitials';
import { api, apiErrorMessage } from '@/lib/api';
import {
    categoryClass,
    categoryLabel,
    typeClass,
    typeLabel,
} from '@/lib/board';
import type {
    BoardIssue,
    BoardProject,
    Paginated,
    Sprint,
    WorkflowStatus,
} from '@/types/board';

const props = defineProps<{
    project: BoardProject;
    canManageSprints: boolean;
}>();

const PAGE_SIZE = 100;
const MAX_PAGES = 50;
const CHILD_TYPES = ['story', 'task', 'bug'];

const issues = ref<BoardIssue[]>([]);
const statuses = ref<WorkflowStatus[]>([]);
const sprints = ref<Sprint[]>([]);
const viewMode = ref<'list' | 'timeline'>('list');
const loading = ref(false);
const error = ref<string | null>(null);
const expandedIds = ref<number[]>([]);
const selectedIssueId = ref<number | null>(null);

const DAY_MS = 24 * 60 * 60 * 1000;

function parseDayMs(value: string | null | undefined): number | null {
    if (!value) {
        return null;
    }

    const ms = Date.parse(`${value}T00:00:00Z`);

    return Number.isNaN(ms) ? null : ms;
}

const timelineRange = computed(() => {
    const timestamps: number[] = [];
    const today = new Date();
    const todayMs = Date.UTC(
        today.getUTCFullYear(),
        today.getUTCMonth(),
        today.getUTCDate(),
    );

    for (const sprint of sprints.value) {
        const s = parseDayMs(sprint.starts_at);
        const e = parseDayMs(sprint.ends_at);
        if (s !== null) timestamps.push(s);
        if (e !== null) timestamps.push(e);
    }

    for (const issue of [...epics.value, ...childIssues.value]) {
        const s = parseDayMs(issue.start_date);
        const e = parseDayMs(issue.due_date);
        if (s !== null) timestamps.push(s);
        if (e !== null) timestamps.push(e);
    }

    const minRaw =
        timestamps.length > 0 ? Math.min(...timestamps) : todayMs - 7 * DAY_MS;
    const maxRaw =
        timestamps.length > 0
            ? Math.max(...timestamps, minRaw + 14 * DAY_MS)
            : todayMs + 28 * DAY_MS;

    const startMs = minRaw - 2 * DAY_MS;
    const endMs = maxRaw + 3 * DAY_MS;
    const spanMs = Math.max(DAY_MS, endMs - startMs);

    const ticks: { label: string; leftPercent: number }[] = [];
    const stepDays = spanMs / DAY_MS > 60 ? 14 : 7;

    for (let t = startMs; t <= endMs; t += stepDays * DAY_MS) {
        const date = new Date(t);
        ticks.push({
            label: date.toLocaleDateString(undefined, {
                month: 'short',
                day: 'numeric',
                timeZone: 'UTC',
            }),
            leftPercent: ((t - startMs) / spanMs) * 100,
        });
    }

    const todayPercent =
        todayMs >= startMs && todayMs <= endMs
            ? ((todayMs - startMs) / spanMs) * 100
            : null;

    return { startMs, endMs, spanMs, ticks, todayPercent, todayMs };
});

function barStyleFor(
    startValue: string | null | undefined,
    endValue: string | null | undefined,
): {
    left: string;
    width: string;
    scheduled: boolean;
} {
    const range = timelineRange.value;
    const startMs = parseDayMs(startValue);
    const endMs = parseDayMs(endValue);

    if (startMs === null && endMs === null) {
        return {
            left: '2%',
            width: '18%',
            scheduled: false,
        };
    }

    const resolvedStart = startMs ?? (endMs as number) - 7 * DAY_MS;
    const resolvedEnd = Math.max(
        resolvedStart + DAY_MS,
        endMs ?? resolvedStart + 7 * DAY_MS,
    );

    const left = Math.max(
        0,
        Math.min(98, ((resolvedStart - range.startMs) / range.spanMs) * 100),
    );
    const right = Math.max(
        left + 2,
        Math.min(100, ((resolvedEnd - range.startMs) / range.spanMs) * 100),
    );

    return {
        left: `${left.toFixed(2)}%`,
        width: `${(right - left).toFixed(2)}%`,
        scheduled: true,
    };
}

const timelineSprints = computed(() =>
    sprints.value.filter(
        (sprint) => sprint.starts_at !== null || sprint.ends_at !== null,
    ),
);

const statusMap = computed<Map<number, WorkflowStatus>>(
    () => new Map(statuses.value.map((status) => [status.id, status])),
);

const epics = computed<BoardIssue[]>(() =>
    issues.value
        .filter((issue) => issue.type === 'epic')
        .sort((left, right) => left.issue_number - right.issue_number),
);

const childIssues = computed<BoardIssue[]>(() =>
    issues.value
        .filter(
            (issue) =>
                issue.parent_id !== null && CHILD_TYPES.includes(issue.type),
        )
        .sort((left, right) => left.issue_number - right.issue_number),
);

function childrenFor(epicId: number): BoardIssue[] {
    return childIssues.value.filter((issue) => issue.parent_id === epicId);
}

function isDone(issue: BoardIssue): boolean {
    return statusMap.value.get(issue.status_id)?.category === 'done';
}

function doneCount(epic: BoardIssue): number {
    return childrenFor(epic.id).filter((issue) => isDone(issue)).length;
}

function completionPercent(epic: BoardIssue): number {
    const children = childrenFor(epic.id);

    if (children.length === 0) {
        return 0;
    }

    return Math.round(
        (children.filter((issue) => isDone(issue)).length / children.length) *
            100,
    );
}

function isExpanded(epicId: number): boolean {
    return expandedIds.value.includes(epicId);
}

function toggle(epicId: number): void {
    expandedIds.value = isExpanded(epicId)
        ? expandedIds.value.filter((id) => id !== epicId)
        : [...expandedIds.value, epicId];
}

function statusFor(issue: BoardIssue): WorkflowStatus | undefined {
    return statusMap.value.get(issue.status_id);
}

function assigneeInitials(issue: BoardIssue): string {
    return getInitials(issue.assignee?.name);
}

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
        const [statusResponse, sprintResponse, loadedIssues] =
            await Promise.all([
                api.get<{ data: WorkflowStatus[] }>(
                    `/projects/${props.project.id}/workflow-statuses`,
                ),
                api.get<{ data: Sprint[] }>(
                    `/projects/${props.project.id}/sprints`,
                ),
                fetchAllIssues(props.project.id),
            ]);

        statuses.value = statusResponse.data;
        sprints.value = sprintResponse.data;
        issues.value = loadedIssues;
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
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
                    active="epics"
                    :can-manage="canManageSprints"
                />

                <div
                    class="inline-flex rounded-xl border border-border bg-card/60 p-1 text-xs"
                >
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 font-medium transition"
                        :class="
                            viewMode === 'list'
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="viewMode = 'list'"
                    >
                        <List class="size-3.5" />
                        List
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 font-medium transition"
                        :class="
                            viewMode === 'timeline'
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="viewMode = 'timeline'"
                    >
                        <CalendarRange class="size-3.5" />
                        Timeline
                    </button>
                </div>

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
            </div>
        </div>

        <div v-if="loading && epics.length === 0" class="space-y-3">
            <Skeleton v-for="index in 4" :key="index" class="h-20 w-full" />
        </div>

        <div
            v-else-if="error"
            class="flex flex-1 flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border p-8 text-center"
        >
            <p class="text-sm font-medium">Unable to load epics</p>
            <p class="max-w-md text-sm text-muted-foreground">{{ error }}</p>
            <Button size="sm" variant="outline" @click="load()">
                <RefreshCw class="size-4" />
                Try again
            </Button>
        </div>

        <div
            v-else-if="epics.length === 0"
            class="flex flex-1 flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-border p-8 text-center"
        >
            <Layers class="size-8 text-muted-foreground" />
            <p class="text-sm font-medium">No epics yet</p>
            <p class="max-w-md text-sm text-muted-foreground">
                Create an issue with the epic type and link stories, tasks or
                bugs to it to track delivery here.
            </p>
        </div>

        <div
            v-else-if="viewMode === 'timeline'"
            class="overflow-hidden rounded-xl border border-border bg-card/40"
        >
            <div
                class="grid grid-cols-[240px_1fr] border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground sm:grid-cols-[280px_1fr]"
            >
                <div class="border-r border-border px-3 py-2.5">
                    Epic / Timeline
                </div>
                <div class="relative overflow-hidden px-2 py-2.5">
                    <span
                        v-for="tick in timelineRange.ticks"
                        :key="tick.label"
                        class="absolute top-2.5 -translate-x-1/2 text-[10px] whitespace-nowrap"
                        :style="{ left: `${tick.leftPercent}%` }"
                    >
                        {{ tick.label }}
                    </span>
                </div>
            </div>

            <div
                v-if="timelineSprints.length > 0"
                class="grid grid-cols-[240px_1fr] border-b border-border bg-muted/20 sm:grid-cols-[280px_1fr]"
            >
                <div
                    class="border-r border-border px-3 py-2 text-[11px] font-medium text-muted-foreground"
                >
                    Sprints
                </div>
                <div class="relative h-8">
                    <div
                        v-for="sprint in timelineSprints"
                        :key="sprint.id"
                        class="absolute top-1.5 flex h-5 items-center truncate rounded-md border border-[#B8A6EA] bg-[#EDE8FC] px-2 text-[10px] font-medium text-[#3B2874]"
                        :style="{
                            left: barStyleFor(sprint.starts_at, sprint.ends_at)
                                .left,
                            width: barStyleFor(sprint.starts_at, sprint.ends_at)
                                .width,
                        }"
                        :title="`${sprint.name}: ${sprint.starts_at ?? '?'} → ${sprint.ends_at ?? '?'}`"
                    >
                        {{ sprint.name }}
                    </div>
                </div>
            </div>

            <div class="divide-y divide-border">
                <template v-for="epic in epics" :key="`tl-${epic.id}`">
                    <div
                        class="grid grid-cols-[240px_1fr] items-center sm:grid-cols-[280px_1fr]"
                    >
                        <div
                            class="flex items-center gap-2 border-r border-border px-3 py-2.5"
                        >
                            <button
                                type="button"
                                class="flex size-6 shrink-0 items-center justify-center rounded border border-border text-muted-foreground hover:bg-muted"
                                @click="toggle(epic.id)"
                            >
                                <ChevronRight
                                    class="size-3.5 transition-transform"
                                    :class="{
                                        'rotate-90': isExpanded(epic.id),
                                    }"
                                />
                            </button>
                            <button
                                type="button"
                                class="min-w-0 flex-1 truncate text-left text-xs font-medium hover:underline"
                                @click="openIssue(epic.id)"
                            >
                                <span
                                    class="mr-1 font-mono text-[10px] text-muted-foreground"
                                >
                                    {{ epic.key }}
                                </span>
                                {{ epic.title }}
                            </button>
                            <span
                                class="shrink-0 text-[10px] text-muted-foreground"
                            >
                                {{ completionPercent(epic) }}%
                            </span>
                        </div>

                        <div class="relative h-10">
                            <div
                                v-if="timelineRange.todayPercent !== null"
                                class="pointer-events-none absolute inset-y-0 z-10 w-px bg-red-500/60"
                                :style="{
                                    left: `${timelineRange.todayPercent}%`,
                                }"
                            />
                            <button
                                type="button"
                                class="absolute top-2 flex h-6 items-center overflow-hidden rounded-md border text-left text-[11px] font-medium shadow-xs transition hover:opacity-90"
                                :class="
                                    barStyleFor(epic.start_date, epic.due_date)
                                        .scheduled
                                        ? 'border-[#5B4699] bg-[#D8CCF8]/50 text-[#3B2874]'
                                        : 'border-dashed border-border bg-muted/60 text-muted-foreground'
                                "
                                :style="{
                                    left: barStyleFor(
                                        epic.start_date,
                                        epic.due_date,
                                    ).left,
                                    width: barStyleFor(
                                        epic.start_date,
                                        epic.due_date,
                                    ).width,
                                }"
                                :title="`${epic.key}: ${epic.start_date ?? 'No start'} → ${epic.due_date ?? 'No due date'}`"
                                @click="openIssue(epic.id)"
                            >
                                <span
                                    class="absolute inset-y-0 left-0 bg-[#5B4699]/25"
                                    :style="{
                                        width: `${completionPercent(epic)}%`,
                                    }"
                                />
                                <span class="relative truncate px-2">
                                    {{
                                        barStyleFor(
                                            epic.start_date,
                                            epic.due_date,
                                        ).scheduled
                                            ? epic.title
                                            : 'Unscheduled (set dates)'
                                    }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <template v-if="isExpanded(epic.id)">
                        <div
                            v-for="child in childrenFor(epic.id)"
                            :key="`tl-child-${child.id}`"
                            class="grid grid-cols-[240px_1fr] items-center bg-muted/15 sm:grid-cols-[280px_1fr]"
                        >
                            <div
                                class="flex items-center gap-2 border-r border-border py-2 pr-3 pl-9"
                            >
                                <button
                                    type="button"
                                    class="min-w-0 flex-1 truncate text-left text-xs hover:underline"
                                    @click="openIssue(child.id)"
                                >
                                    <span
                                        class="mr-1 font-mono text-[10px] text-muted-foreground"
                                    >
                                        {{ child.key }}
                                    </span>
                                    {{ child.title }}
                                </button>
                            </div>
                            <div class="relative h-8">
                                <div
                                    v-if="timelineRange.todayPercent !== null"
                                    class="pointer-events-none absolute inset-y-0 z-10 w-px bg-red-500/40"
                                    :style="{
                                        left: `${timelineRange.todayPercent}%`,
                                    }"
                                />
                                <button
                                    type="button"
                                    class="absolute top-1.5 flex h-5 items-center truncate rounded border px-2 text-[10px]"
                                    :class="
                                        barStyleFor(
                                            child.start_date,
                                            child.due_date,
                                        ).scheduled
                                            ? 'border-sky-500/40 bg-sky-500/15 text-sky-700 dark:text-sky-300'
                                            : 'border-dashed border-border bg-background text-muted-foreground'
                                    "
                                    :style="{
                                        left: barStyleFor(
                                            child.start_date,
                                            child.due_date,
                                        ).left,
                                        width: barStyleFor(
                                            child.start_date,
                                            child.due_date,
                                        ).width,
                                    }"
                                    @click="openIssue(child.id)"
                                >
                                    {{
                                        barStyleFor(
                                            child.start_date,
                                            child.due_date,
                                        ).scheduled
                                            ? child.title
                                            : 'Unscheduled'
                                    }}
                                </button>
                            </div>
                        </div>
                    </template>
                </template>
            </div>
        </div>

        <div v-else class="space-y-3">
            <section
                v-for="epic in epics"
                :key="epic.id"
                class="overflow-hidden rounded-xl border border-border bg-card/40"
            >
                <div class="flex flex-wrap items-center gap-3 p-3">
                    <button
                        type="button"
                        class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-border text-muted-foreground transition hover:bg-muted"
                        :aria-expanded="isExpanded(epic.id)"
                        :aria-label="
                            isExpanded(epic.id)
                                ? `Collapse ${epic.key}`
                                : `Expand ${epic.key}`
                        "
                        @click="toggle(epic.id)"
                    >
                        <ChevronRight
                            class="size-4 transition-transform"
                            :class="{ 'rotate-90': isExpanded(epic.id) }"
                        />
                    </button>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="font-mono text-[11px] text-muted-foreground"
                            >
                                {{ epic.key }}
                            </span>
                            <Badge
                                variant="outline"
                                class="shrink-0 px-1.5 py-0 text-[10px]"
                                :class="typeClass(epic.type)"
                            >
                                {{ typeLabel(epic.type) }}
                            </Badge>
                            <Badge
                                v-if="statusFor(epic)"
                                variant="outline"
                                class="shrink-0 px-1.5 py-0 text-[10px]"
                                :class="
                                    categoryClass(
                                        statusFor(epic)?.category ?? 'todo',
                                    )
                                "
                            >
                                {{ statusFor(epic)?.name }}
                            </Badge>
                        </div>
                        <button
                            type="button"
                            class="mt-1 block truncate text-left text-sm font-medium hover:underline"
                            @click="openIssue(epic.id)"
                        >
                            {{ epic.title }}
                        </button>
                    </div>

                    <div class="flex w-full items-center gap-3 sm:w-64">
                        <div class="min-w-0 flex-1">
                            <div
                                class="flex items-center justify-between text-[11px] text-muted-foreground"
                            >
                                <span>
                                    {{ doneCount(epic) }} /
                                    {{ childrenFor(epic.id).length }} done
                                </span>
                                <span class="font-medium text-foreground">
                                    {{ completionPercent(epic) }}%
                                </span>
                            </div>
                            <div
                                class="mt-1 h-2 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                :aria-valuenow="completionPercent(epic)"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                :aria-label="`${epic.title} completion`"
                            >
                                <div
                                    class="h-full rounded-full bg-primary transition-all"
                                    :style="{
                                        width: `${completionPercent(epic)}%`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-if="isExpanded(epic.id)"
                    class="border-t border-border bg-muted/20"
                >
                    <div
                        v-if="childrenFor(epic.id).length === 0"
                        class="px-4 py-6 text-center text-xs text-muted-foreground"
                    >
                        No stories, tasks or bugs are linked to this epic yet.
                    </div>

                    <ul v-else class="divide-y divide-border/70">
                        <li
                            v-for="child in childrenFor(epic.id)"
                            :key="child.id"
                        >
                            <button
                                type="button"
                                class="flex w-full flex-wrap items-center gap-2 px-4 py-2.5 text-left transition hover:bg-muted/50"
                                @click="openIssue(child.id)"
                            >
                                <CheckCircle2
                                    v-if="isDone(child)"
                                    class="size-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                />
                                <span
                                    v-else
                                    class="size-4 shrink-0 rounded-full border border-muted-foreground/40"
                                    aria-hidden="true"
                                />

                                <span
                                    class="font-mono text-[11px] text-muted-foreground"
                                >
                                    {{ child.key }}
                                </span>
                                <Badge
                                    variant="outline"
                                    class="shrink-0 px-1.5 py-0 text-[10px]"
                                    :class="typeClass(child.type)"
                                >
                                    {{ typeLabel(child.type) }}
                                </Badge>

                                <span
                                    class="min-w-0 flex-1 truncate text-sm"
                                    :class="{
                                        'text-muted-foreground line-through':
                                            isDone(child),
                                    }"
                                >
                                    {{ child.title }}
                                </span>

                                <Badge
                                    v-if="statusFor(child)"
                                    variant="outline"
                                    class="shrink-0 px-1.5 py-0 text-[10px]"
                                    :class="
                                        categoryClass(
                                            statusFor(child)?.category ??
                                                'todo',
                                        )
                                    "
                                >
                                    {{ statusFor(child)?.name }}
                                </Badge>

                                <span
                                    v-if="child.assignee"
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[10px] font-semibold text-primary"
                                    :title="child.assignee.name"
                                >
                                    {{ assigneeInitials(child) }}
                                </span>
                                <span
                                    v-else
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full border border-dashed border-muted-foreground/40 text-muted-foreground"
                                    title="Unassigned"
                                >
                                    <UserRound class="size-3.5" />
                                </span>

                                <span class="sr-only">
                                    {{
                                        categoryLabel(
                                            statusFor(child)?.category ??
                                                'todo',
                                        )
                                    }}
                                </span>
                            </button>
                        </li>
                    </ul>
                </div>
            </section>
        </div>
    </div>

    <IssueDetailDrawer
        :open="selectedIssueId !== null"
        :issue-id="selectedIssueId"
        :project-id="project.id"
        :workspace-id="project.workspace_id"
        :can-manage-sprints="canManageSprints"
        @update:open="onDrawerOpen"
        @select-issue="(id) => (selectedIssueId = id)"
    />
</template>
