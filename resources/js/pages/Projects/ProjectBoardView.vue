<script setup lang="ts">
import ProjectNav from '@/components/projects/ProjectNav.vue';
import { useAuthStore } from '@/stores/auth';
import {
    AlertTriangle,
    ChevronDown,
    Inbox,
    RefreshCw,
    Search,
    Settings2,
    UserRound,
    X,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import draggable from 'vuedraggable';
import BulkActionBar from '@/components/board/BulkActionBar.vue';
import FilterSelect from '@/components/board/FilterSelect.vue';
import type { FilterOption } from '@/components/board/FilterSelect.vue';
import IssueCard from '@/components/board/IssueCard.vue';
import WorkflowSettingsModal from '@/components/board/WorkflowSettingsModal.vue';
import InlineIssueCreate from '@/components/issues/InlineIssueCreate.vue';
import IssueDetailDrawer from '@/components/issues/IssueDetailDrawer.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import {
    ISSUE_PRIORITIES,
    ISSUE_TYPES,
    categoryClass,
    categoryLabel,
    priorityLabel,
    sprintStatusLabel,
    typeLabel,
} from '@/lib/board';
import { useBoardStore } from '@/stores/board';
import type {
    BoardDragChange,
    BoardFilters,
    BoardIssue,
    BoardProject,
    BoardSwimlaneMode,
    IssuePriority,
    IssueType,
    WorkflowStatus,
} from '@/types/board';

const props = withDefaults(
    defineProps<{
        project: BoardProject;
        canManageWorkflow: boolean;
        canEdit?: boolean;
    }>(),
    {
        canEdit: true,
    },
);

const board = useBoardStore();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const settingsOpen = ref(false);
const columns = ref<Record<number, BoardIssue[]>>({});
const collapsedLanes = ref<string[]>([]);
const hydratingFilters = ref(false);

type SwimlaneRow = {
    key: string;
    label: string;
    count: number;
    assigneeId?: number | null;
    parentId?: number | null;
    cells: Record<number, BoardIssue[]>;
};

const epicValue = computed<string>({
    get: () =>
        board.filters.epicId === null ? 'all' : String(board.filters.epicId),
    set: (value) =>
        board.setFilter('epicId', value === 'all' ? null : Number(value)),
});

const labelValue = computed<string>({
    get: () =>
        board.filters.labelId === null ? 'all' : String(board.filters.labelId),
    set: (value) =>
        board.setFilter('labelId', value === 'all' ? null : Number(value)),
});

const sprintValue = computed<string>({
    get: () => String(board.filters.sprintId),
    set: (value) => {
        if (value === 'active' || value === 'all' || value === 'backlog') {
            board.setFilter('sprintId', value);

            return;
        }

        board.setFilter('sprintId', Number(value));
    },
});

const typeValue = computed<string>({
    get: () => board.filters.type,
    set: (value) => board.setFilter('type', value as IssueType | 'all'),
});

const priorityValue = computed<string>({
    get: () => board.filters.priority,
    set: (value) => board.setFilter('priority', value as IssuePriority | 'all'),
});

const assigneeValue = computed<string>({
    get: () => String(board.filters.assigneeId),
    set: (value) => {
        if (value === 'all' || value === 'unassigned') {
            board.setFilter('assigneeId', value);

            return;
        }

        board.setFilter('assigneeId', Number(value));
    },
});

const search = computed<string>({
    get: () => board.filters.search,
    set: (value) => board.setFilter('search', value),
});

const swimlaneValue = computed<string>({
    get: () => board.filters.swimlane,
    set: (value) => board.setFilter('swimlane', value as BoardSwimlaneMode),
});

const swimlaneOptions: FilterOption[] = [
    { value: 'none', label: 'No swimlanes' },
    { value: 'assignee', label: 'Swimlane: Assignee' },
    { value: 'epic', label: 'Swimlane: Epic' },
    { value: 'story', label: 'Swimlane: Story' },
];

const defaultCreateSprintId = computed<number | null>(() => {
    if (board.filters.sprintId === 'active') {
        return board.activeSprint?.id ?? null;
    }

    if (typeof board.filters.sprintId === 'number') {
        return board.filters.sprintId;
    }

    return null;
});

const sprintOptions = computed<FilterOption[]>(() => [
    {
        value: 'active',
        label:
            board.activeSprint !== null
                ? `Active · ${board.activeSprint.name}`
                : 'Current board',
    },
    { value: 'all', label: 'All issues' },
    { value: 'backlog', label: 'Backlog only' },
    ...board.sprints.map((sprint) => ({
        value: String(sprint.id),
        label: `${sprint.name} (${sprintStatusLabel(sprint.status)})`,
    })),
]);

const epicOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All epics' },
    ...board.epics.map((epic) => ({
        value: String(epic.id),
        label: `${epic.key} · ${epic.title}`,
    })),
]);

const labelOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All labels' },
    ...board.labels.map((label) => ({
        value: String(label.id),
        label: label.name,
    })),
]);

const typeOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All types' },
    ...ISSUE_TYPES.map((type) => ({ value: type, label: typeLabel(type) })),
]);

const priorityOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All priorities' },
    ...ISSUE_PRIORITIES.map((priority) => ({
        value: priority,
        label: priorityLabel(priority),
    })),
]);

const assigneeOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All assignees' },
    { value: 'unassigned', label: 'Unassigned' },
    ...board.assignees.map((member) => ({
        value: String(member.user.id),
        label: member.user.name,
    })),
]);

function isWipExceeded(status: WorkflowStatus): boolean {
    if (status.wip_limit === null) {
        return false;
    }

    return (board.countsByStatus[status.id] ?? 0) > status.wip_limit;
}

function toggleLane(laneKey: string): void {
    collapsedLanes.value = collapsedLanes.value.includes(laneKey)
        ? collapsedLanes.value.filter((key) => key !== laneKey)
        : [...collapsedLanes.value, laneKey];
}

function isLaneCollapsed(laneKey: string): boolean {
    return collapsedLanes.value.includes(laneKey);
}

const swimlaneRows = computed<SwimlaneRow[]>(() => {
    const mode = board.filters.swimlane;

    if (mode === 'none') {
        return [];
    }

    const bucketMap = new Map<
        string,
        {
            key: string;
            label: string;
            order: number;
            assigneeId?: number | null;
            parentId?: number | null;
            items: BoardIssue[];
        }
    >();

    for (const issue of board.filteredIssues) {
        let key = 'other';
        let label = 'Other';
        let order = 999999;
        let assigneeId: number | null | undefined;
        let parentId: number | null | undefined;

        if (mode === 'assignee') {
            if (issue.assignee_id === null) {
                key = 'assignee-none';
                label = 'Unassigned';
                order = 999999;
                assigneeId = null;
            } else {
                key = `assignee-${issue.assignee_id}`;
                label = issue.assignee?.name ?? `User #${issue.assignee_id}`;
                order = 0;
                assigneeId = issue.assignee_id;
            }
        } else if (mode === 'epic') {
            const epicId =
                issue.type === 'epic' ? issue.id : board.epicIdFor(issue);

            if (epicId === null) {
                key = 'epic-none';
                label = 'No epic';
                order = 999999;
                parentId = null;
            } else {
                const epic = board.findIssue(epicId);
                key = `epic-${epicId}`;
                label = epic
                    ? `${epic.key} · ${epic.title}`
                    : `Epic #${epicId}`;
                order = epic?.issue_number ?? epicId;
                parentId = epicId;
            }
        } else {
            const storyId = board.storyIdFor(issue);

            if (storyId === null) {
                key = 'story-epics';
                label = 'Epics';
                order = 999999;
            } else {
                const parent = board.findIssue(storyId);
                key = `story-${storyId}`;
                label = parent
                    ? `${parent.key} · ${parent.title}`
                    : `Issue #${storyId}`;
                order = parent?.issue_number ?? storyId;
            }
        }

        const existing = bucketMap.get(key);

        if (existing === undefined) {
            bucketMap.set(key, {
                key,
                label,
                order,
                assigneeId,
                parentId,
                items: [issue],
            });
        } else {
            existing.items.push(issue);
        }
    }

    const sortedBuckets = Array.from(bucketMap.values()).sort(
        (left, right) =>
            left.order - right.order || left.label.localeCompare(right.label),
    );

    return sortedBuckets.map((bucket) => {
        const cells: Record<number, BoardIssue[]> = {};

        for (const status of board.statuses) {
            cells[status.id] = bucket.items
                .filter((issue) => issue.status_id === status.id)
                .sort(
                    (left, right) =>
                        left.position - right.position ||
                        left.issue_number - right.issue_number,
                );
        }

        return {
            key: bucket.key,
            label: bucket.label,
            count: bucket.items.length,
            assigneeId: bucket.assigneeId,
            parentId: bucket.parentId,
            cells,
        };
    });
});

function syncColumns(): void {
    const grouped = board.groupedIssues;
    const next: Record<number, BoardIssue[]> = {};

    for (const status of board.statuses) {
        next[status.id] = [...(grouped[status.id] ?? [])];
    }

    columns.value = next;
}

watch(() => [board.statuses, board.groupedIssues], syncColumns);

function onDragChange(statusId: number, change: BoardDragChange): void {
    if (change.added) {
        void board.moveIssue(
            change.added.element.id,
            statusId,
            change.added.newIndex,
        );

        return;
    }

    if (change.moved) {
        void board.moveIssue(
            change.moved.element.id,
            statusId,
            change.moved.newIndex,
        );
    }
}

function handleColumnChange(statusId: number, change: BoardDragChange): void {
    onDragChange(statusId, change);
}

function handleLaneChange(
    lane: SwimlaneRow,
    statusId: number,
    change: BoardDragChange,
): void {
    const entry = change.added ?? change.moved;

    if (entry === undefined) {
        return;
    }

    const extra: { assignee_id?: number | null; parent_id?: number | null } =
        {};
    const issue = entry.element;

    if (
        board.filters.swimlane === 'assignee' &&
        lane.assigneeId !== undefined &&
        issue.assignee_id !== lane.assigneeId
    ) {
        extra.assignee_id = lane.assigneeId;
    }

    if (
        board.filters.swimlane === 'epic' &&
        lane.parentId !== undefined &&
        ['story', 'task', 'bug'].includes(issue.type) &&
        issue.parent_id !== lane.parentId
    ) {
        extra.parent_id = lane.parentId;
    }

    void board.moveIssue(
        issue.id,
        statusId,
        entry.newIndex,
        Object.keys(extra).length > 0 ? extra : undefined,
    );
}

function hydrateFiltersFromQuery(): void {
    hydratingFilters.value = true;
    const query = route.query;
    const patch: Partial<BoardFilters> = {};

    if (query.mine === '1') {
        patch.onlyMine = true;
    }

    if (typeof query.sprint === 'string') {
        if (
            query.sprint === 'active' ||
            query.sprint === 'all' ||
            query.sprint === 'backlog'
        ) {
            patch.sprintId = query.sprint;
        } else if (Number.isInteger(Number(query.sprint))) {
            patch.sprintId = Number(query.sprint);
        }
    }

    if (
        typeof query.epic === 'string' &&
        Number.isInteger(Number(query.epic))
    ) {
        patch.epicId = Number(query.epic);
    }

    if (
        typeof query.label === 'string' &&
        Number.isInteger(Number(query.label))
    ) {
        patch.labelId = Number(query.label);
    }

    if (
        typeof query.type === 'string' &&
        ISSUE_TYPES.includes(query.type as IssueType)
    ) {
        patch.type = query.type as IssueType;
    }

    if (
        typeof query.priority === 'string' &&
        ISSUE_PRIORITIES.includes(query.priority as IssuePriority)
    ) {
        patch.priority = query.priority as IssuePriority;
    }

    if (typeof query.assignee === 'string') {
        if (query.assignee === 'unassigned') {
            patch.assigneeId = 'unassigned';
        } else if (Number.isInteger(Number(query.assignee))) {
            patch.assigneeId = Number(query.assignee);
        }
    }

    if (typeof query.q === 'string') {
        patch.search = query.q;
    }

    if (
        typeof query.swimlane === 'string' &&
        ['none', 'assignee', 'epic', 'story'].includes(query.swimlane)
    ) {
        patch.swimlane = query.swimlane as BoardSwimlaneMode;
    }

    board.setFilters(patch);
    hydratingFilters.value = false;
}

watch(
    () => ({ ...board.filters }),
    (active) => {
        if (hydratingFilters.value) {
            return;
        }

        const next: Record<string, string> = {};

        if (typeof route.query.issue === 'string') {
            next.issue = route.query.issue;
        }

        if (active.onlyMine) next.mine = '1';
        if (active.sprintId !== 'active') next.sprint = String(active.sprintId);
        if (active.epicId !== null) next.epic = String(active.epicId);
        if (active.labelId !== null) next.label = String(active.labelId);
        if (active.type !== 'all') next.type = active.type;
        if (active.priority !== 'all') next.priority = active.priority;
        if (active.assigneeId !== 'all')
            next.assignee = String(active.assigneeId);
        if (active.search.trim() !== '') next.q = active.search.trim();
        if (active.swimlane !== 'none') next.swimlane = active.swimlane;

        if (JSON.stringify(next) !== JSON.stringify(route.query)) {
            void router.replace({ query: next });
        }
    },
);

async function loadBoard(): Promise<void> {
    board.resetFilters();
    hydrateFiltersFromQuery();
    await board.load({
        project: props.project,
        currentUserId: auth.user?.id ?? 0,
    });
    syncColumns();
}

function syncDeepLinkedIssue(): void {
    const raw = route.query.issue;

    if (typeof raw !== 'string') {
        return;
    }

    const issueId = Number(raw);

    if (Number.isInteger(issueId) && issueId > 0) {
        board.openIssue(issueId);
    }
}

function onDrawerOpen(open: boolean): void {
    if (open) {
        return;
    }

    board.closeIssue();

    if (route.query.issue !== undefined) {
        const nextQuery = { ...route.query };
        delete nextQuery.issue;
        void router.replace({ query: nextQuery });
    }
}

watch(
    () => route.query.issue,
    () => {
        syncDeepLinkedIssue();
    },
);

onMounted(() => {
    void loadBoard().then(syncDeepLinkedIssue);
});
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="truncate text-xl font-semibold">
                        {{ project.name }}
                    </h1>
                    <Badge variant="secondary">{{ project.key }}</Badge>
                    <Badge
                        v-if="!canEdit"
                        variant="outline"
                        class="text-xs text-muted-foreground"
                    >
                        Read-only viewer
                    </Badge>
                    <Badge
                        v-if="board.activeSprint !== null"
                        variant="outline"
                        class="border-emerald-500/20 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300"
                    >
                        Active sprint: {{ board.activeSprint.name }}
                    </Badge>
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
                    active="board"
                    :can-manage="canManageWorkflow"
                />
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="board.loading"
                    @click="board.refresh()"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{ 'animate-spin': board.loading }"
                    />
                    Refresh
                </Button>
                <Button
                    v-if="canManageWorkflow"
                    size="sm"
                    variant="outline"
                    @click="settingsOpen = true"
                >
                    <Settings2 class="size-4" />
                    Workflow
                </Button>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center gap-2 rounded-xl border border-border bg-card/60 p-2"
        >
            <Button
                size="sm"
                :variant="board.filters.onlyMine ? 'default' : 'outline'"
                class="gap-1.5"
                :aria-pressed="board.filters.onlyMine"
                @click="board.setOnlyMine(!board.filters.onlyMine)"
            >
                <UserRound class="size-4" />
                Only my issues
            </Button>

            <FilterSelect
                v-model="sprintValue"
                :options="sprintOptions"
                aria-label="Filter by sprint"
                class="w-[190px]"
            />
            <FilterSelect
                v-model="epicValue"
                :options="epicOptions"
                aria-label="Filter by epic"
                class="w-[170px]"
            />
            <FilterSelect
                v-if="board.labels.length > 0"
                v-model="labelValue"
                :options="labelOptions"
                aria-label="Filter by label"
                class="w-[150px]"
            />
            <FilterSelect
                v-model="typeValue"
                :options="typeOptions"
                aria-label="Filter by type"
            />
            <FilterSelect
                v-model="priorityValue"
                :options="priorityOptions"
                aria-label="Filter by priority"
                class="w-[160px]"
            />
            <FilterSelect
                v-model="assigneeValue"
                :options="assigneeOptions"
                aria-label="Filter by assignee"
                class="w-[170px]"
            />

            <FilterSelect
                v-model="swimlaneValue"
                :options="swimlaneOptions"
                aria-label="Swimlane grouping"
                class="w-[175px]"
            />

            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    class="h-8 w-[200px] bg-background pl-8"
                    placeholder="Search issues…"
                    aria-label="Search issues"
                />
            </div>

            <Button
                v-if="board.activeFilterCount > 0"
                size="sm"
                variant="ghost"
                class="gap-1"
                @click="board.resetFilters()"
            >
                <X class="size-4" />
                Clear ({{ board.activeFilterCount }})
            </Button>
        </div>

        <div
            v-if="board.loading && board.statuses.length === 0"
            class="flex min-h-0 flex-1 gap-4 overflow-x-auto pb-2"
        >
            <div
                v-for="index in 5"
                :key="index"
                class="flex w-72 shrink-0 flex-col gap-3 rounded-xl border border-border bg-muted/30 p-3"
            >
                <Skeleton class="h-5 w-32" />
                <Skeleton class="h-20 w-full" />
                <Skeleton class="h-20 w-full" />
            </div>
        </div>

        <div
            v-else-if="board.error"
            class="flex flex-1 flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border p-8 text-center"
        >
            <p class="text-sm font-medium">Unable to load the board</p>
            <p class="max-w-md text-sm text-muted-foreground">
                {{ board.error }}
            </p>
            <Button size="sm" variant="outline" @click="loadBoard">
                <RefreshCw class="size-4" />
                Try again
            </Button>
        </div>

        <div
            v-else-if="board.statuses.length === 0"
            class="flex flex-1 flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-border p-8 text-center"
        >
            <Inbox class="size-8 text-muted-foreground" />
            <p class="text-sm font-medium">This board has no columns yet</p>
            <p class="text-sm text-muted-foreground">
                Add a workflow column to start tracking work.
            </p>
            <Button
                v-if="canManageWorkflow"
                size="sm"
                variant="outline"
                @click="settingsOpen = true"
            >
                <Settings2 class="size-4" />
                Configure workflow
            </Button>
        </div>

        <div
            v-else-if="board.filters.swimlane !== 'none'"
            class="flex min-h-0 flex-1 flex-col overflow-x-auto pb-16"
        >
            <div class="min-w-max space-y-3">
                <div class="flex gap-3">
                    <div
                        v-for="status in board.statuses"
                        :key="`head-${status.id}`"
                        class="flex w-72 shrink-0 items-center justify-between gap-2 rounded-xl border px-3 py-2"
                        :class="
                            isWipExceeded(status)
                                ? 'border-red-400/70 bg-red-50/70 dark:bg-red-950/30'
                                : 'border-border bg-muted/40'
                        "
                    >
                        <div class="flex min-w-0 items-center gap-2">
                            <span
                                class="size-2.5 shrink-0 rounded-full"
                                :style="{ backgroundColor: status.color }"
                            />
                            <h2 class="truncate text-sm font-semibold">
                                {{ status.name }}
                            </h2>
                        </div>
                        <span
                            class="inline-flex shrink-0 items-center gap-1 rounded-full px-1.5 py-0.5 text-[11px] font-medium"
                            :class="
                                isWipExceeded(status)
                                    ? 'bg-red-500/15 text-red-700 dark:text-red-300'
                                    : 'bg-background text-muted-foreground'
                            "
                        >
                            <AlertTriangle
                                v-if="isWipExceeded(status)"
                                class="size-3"
                            />
                            {{ board.countsByStatus[status.id] ?? 0 }}
                            <template v-if="status.wip_limit !== null">
                                / {{ status.wip_limit }}
                            </template>
                        </span>
                    </div>
                </div>

                <div
                    v-if="swimlaneRows.length === 0"
                    class="rounded-xl border border-dashed border-border p-8 text-center text-sm text-muted-foreground"
                >
                    No issues match the current filters.
                </div>

                <section
                    v-for="lane in swimlaneRows"
                    :key="lane.key"
                    class="rounded-xl border border-border bg-card/40"
                >
                    <button
                        type="button"
                        class="flex w-full items-center gap-2 border-b border-border/70 px-3 py-2 text-left text-sm font-semibold hover:bg-muted/30"
                        @click="toggleLane(lane.key)"
                    >
                        <ChevronDown
                            class="size-4 text-muted-foreground transition-transform"
                            :class="{ '-rotate-90': isLaneCollapsed(lane.key) }"
                        />
                        <span>{{ lane.label }}</span>
                        <span
                            class="rounded-full bg-muted px-1.5 text-[11px] font-medium text-muted-foreground"
                        >
                            {{ lane.count }}
                        </span>
                    </button>

                    <div
                        v-if="!isLaneCollapsed(lane.key)"
                        class="flex gap-3 p-2"
                    >
                        <div
                            v-for="status in board.statuses"
                            :key="`${lane.key}-${status.id}`"
                            class="flex w-72 shrink-0 flex-col rounded-lg bg-muted/25 p-1.5"
                        >
                            <draggable
                                :list="lane.cells[status.id]"
                                item-key="id"
                                :group="`lane-${board.filters.swimlane}`"
                                :disabled="!canEdit"
                                :animation="150"
                                ghost-class="opacity-40"
                                class="min-h-16 flex-1 space-y-2"
                                @change="
                                    handleLaneChange(lane, status.id, $event)
                                "
                            >
                                <template #item="{ element }">
                                    <IssueCard
                                        :issue="element"
                                        :moving="board.isMoving(element.id)"
                                        :selectable="canEdit"
                                        :selected="board.isSelected(element.id)"
                                        @open="board.openIssue(element.id)"
                                        @toggle-select="board.toggleSelect"
                                    />
                                </template>
                            </draggable>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <div
            v-else
            class="flex min-h-0 flex-1 items-stretch gap-4 overflow-x-auto pb-16"
        >
            <section
                v-for="status in board.statuses"
                :key="status.id"
                class="flex h-full w-72 shrink-0 flex-col rounded-xl border"
                :class="
                    isWipExceeded(status)
                        ? 'border-red-400/70 bg-red-50/30 dark:bg-red-950/20'
                        : 'border-border bg-muted/30'
                "
            >
                <header
                    class="flex items-center justify-between gap-2 border-b px-3 py-2.5"
                    :class="
                        isWipExceeded(status)
                            ? 'border-red-300/70 bg-red-50/60 dark:bg-red-950/40'
                            : 'border-border'
                    "
                >
                    <div class="flex min-w-0 items-center gap-2">
                        <span
                            class="size-2.5 shrink-0 rounded-full"
                            :style="{ backgroundColor: status.color }"
                        />
                        <h2 class="truncate text-sm font-semibold">
                            {{ status.name }}
                        </h2>
                        <Badge
                            variant="outline"
                            class="shrink-0 px-1.5 py-0 text-[10px]"
                            :class="categoryClass(status.category)"
                        >
                            {{ categoryLabel(status.category) }}
                        </Badge>
                    </div>
                    <span
                        class="inline-flex shrink-0 items-center gap-1 rounded-full px-1.5 py-0.5 text-[11px] font-medium"
                        :class="
                            isWipExceeded(status)
                                ? 'bg-red-500/15 text-red-700 dark:text-red-300'
                                : 'bg-background text-muted-foreground'
                        "
                        :title="
                            isWipExceeded(status)
                                ? `WIP limit (${status.wip_limit}) exceeded`
                                : status.wip_limit !== null
                                  ? `WIP limit: ${status.wip_limit}`
                                  : undefined
                        "
                    >
                        <AlertTriangle
                            v-if="isWipExceeded(status)"
                            class="size-3"
                        />
                        {{ board.countsByStatus[status.id] ?? 0 }}
                        <template v-if="status.wip_limit !== null">
                            / {{ status.wip_limit }}
                        </template>
                    </span>
                </header>

                <div class="relative min-h-0 flex-1 overflow-y-auto p-2">
                    <draggable
                        :list="columns[status.id]"
                        item-key="id"
                        group="issues"
                        :disabled="!canEdit"
                        :animation="150"
                        ghost-class="opacity-40"
                        class="min-h-24 space-y-2"
                        @change="handleColumnChange(status.id, $event)"
                    >
                        <template #item="{ element }">
                            <IssueCard
                                :issue="element"
                                :moving="board.isMoving(element.id)"
                                :selectable="canEdit"
                                :selected="board.isSelected(element.id)"
                                @open="board.openIssue(element.id)"
                                @toggle-select="board.toggleSelect"
                            />
                        </template>
                    </draggable>

                    <div
                        v-if="(columns[status.id] ?? []).length === 0"
                        class="pointer-events-none mt-2 rounded-lg border border-dashed border-border/70 px-2 py-5 text-center text-xs text-muted-foreground"
                    >
                        Drop issues here
                    </div>

                    <div v-if="canEdit" class="mt-2">
                        <InlineIssueCreate
                            :project-id="project.id"
                            :status-id="status.id"
                            :sprint-id="defaultCreateSprintId"
                            @created="board.addIssue"
                        />
                    </div>
                </div>
            </section>
        </div>
    </div>

    <BulkActionBar
        v-if="canEdit"
        :selected-count="board.selectedIds.length"
        :total-count="board.filteredIssues.length"
        :statuses="board.statuses"
        :sprints="board.sprints"
        :members="board.members"
        :busy="board.bulking"
        :can-delete="canManageWorkflow"
        @select-all="board.selectAllFiltered()"
        @clear="board.clearSelection()"
        @move-status="(statusId) => board.bulkUpdate({ status_id: statusId })"
        @assign="(assigneeId) => board.bulkUpdate({ assignee_id: assigneeId })"
        @move-sprint="(sprintId) => board.bulkUpdate({ sprint_id: sprintId })"
        @set-priority="(priority) => board.bulkUpdate({ priority })"
        @delete="board.bulkDelete()"
    />

    <WorkflowSettingsModal v-model:open="settingsOpen" />

    <IssueDetailDrawer
        :open="board.selectedIssueId !== null"
        :issue-id="board.selectedIssueId"
        :project-id="project.id"
        :workspace-id="project.workspace_id"
        :can-manage-sprints="canManageWorkflow"
        :can-edit="canEdit"
        @update:open="onDrawerOpen"
        @select-issue="board.openIssue"
    />
</template>
