<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Download,
    RefreshCw,
    Search,
    UserRound,
    X,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { toast } from 'vue-sonner';
import BulkActionBar from '@/components/board/BulkActionBar.vue';
import FilterSelect from '@/components/board/FilterSelect.vue';
import type { FilterOption } from '@/components/board/FilterSelect.vue';
import InlineIssueCreate from '@/components/issues/InlineIssueCreate.vue';
import IssueDetailDrawer from '@/components/issues/IssueDetailDrawer.vue';
import IssueImportExportModal from '@/components/issues/IssueImportExportModal.vue';
import ProjectNav from '@/components/projects/ProjectNav.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { api, apiErrorMessage } from '@/lib/api';
import {
    ISSUE_PRIORITIES,
    ISSUE_TYPES,
    formatDuration,
    formatShortDate,
    isOverdue,
    priorityDotClass,
    priorityLabel,
    sprintStatusLabel,
    typeClass,
    typeLabel,
} from '@/lib/board';
import { useAuthStore } from '@/stores/auth';
import type {
    BoardIssue,
    BoardMember,
    BoardProject,
    IssueLabel,
    IssuePriority,
    IssueType,
    Paginated,
    Sprint,
    WorkflowStatus,
} from '@/types/board';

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

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const PAGE_SIZE = 100;
const MAX_PAGES = 50;

type SortField =
    | 'issue_number'
    | 'title'
    | 'status'
    | 'priority'
    | 'assignee'
    | 'sprint'
    | 'story_points'
    | 'original_estimate_minutes'
    | 'logged_minutes'
    | 'due_date'
    | 'updated_at';

const SORT_FIELDS: SortField[] = [
    'issue_number',
    'title',
    'status',
    'priority',
    'assignee',
    'sprint',
    'story_points',
    'original_estimate_minutes',
    'logged_minutes',
    'due_date',
    'updated_at',
];

const PRIORITY_RANK: Record<IssuePriority, number> = {
    low: 1,
    medium: 2,
    high: 3,
    urgent: 4,
};

const loading = ref(false);
const error = ref<string | null>(null);
const issues = ref<BoardIssue[]>([]);
const statuses = ref<WorkflowStatus[]>([]);
const sprints = ref<Sprint[]>([]);
const labels = ref<IssueLabel[]>([]);
const members = ref<BoardMember[]>([]);

const selectedIssueId = ref<number | null>(null);
const selectedIds = ref<number[]>([]);
const updatingIds = ref<number[]>([]);
const bulking = ref(false);
const transferOpen = ref(false);
const hydrating = ref(false);

const search = ref('');
const statusFilter = ref<'all' | number>('all');
const typeFilter = ref<'all' | IssueType>('all');
const priorityFilter = ref<'all' | IssuePriority>('all');
const sprintFilter = ref<'all' | 'backlog' | number>('all');
const assigneeFilter = ref<'all' | 'unassigned' | number>('all');
const labelFilter = ref<'all' | number>('all');
const onlyMine = ref(false);

const sortBy = ref<SortField>('issue_number');
const sortDir = ref<'asc' | 'desc'>('desc');

const statusMap = computed<Map<number, WorkflowStatus>>(
    () => new Map(statuses.value.map((status) => [status.id, status])),
);

const sprintMap = computed<Map<number, Sprint>>(
    () => new Map(sprints.value.map((sprint) => [sprint.id, sprint])),
);

const statusOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All statuses' },
    ...statuses.value.map((status) => ({
        value: String(status.id),
        label: status.name,
    })),
]);

const typeOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All types' },
    ...ISSUE_TYPES.map((type) => ({
        value: type,
        label: typeLabel(type),
    })),
]);

const priorityOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All priorities' },
    ...ISSUE_PRIORITIES.map((priority) => ({
        value: priority,
        label: priorityLabel(priority),
    })),
]);

const sprintOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All sprints' },
    { value: 'backlog', label: 'Backlog (No sprint)' },
    ...sprints.value.map((sprint) => ({
        value: String(sprint.id),
        label: `${sprint.name} (${sprintStatusLabel(sprint.status)})`,
    })),
]);

const assigneeOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All assignees' },
    { value: 'unassigned', label: 'Unassigned' },
    ...members.value.map((member) => ({
        value: String(member.user.id),
        label: member.user.name,
    })),
]);

const labelOptions = computed<FilterOption[]>(() => [
    { value: 'all', label: 'All labels' },
    ...labels.value.map((label) => ({
        value: String(label.id),
        label: label.name,
    })),
]);

const statusModel = computed<string>({
    get: () => String(statusFilter.value),
    set: (value) => {
        statusFilter.value = value === 'all' ? 'all' : Number(value);
    },
});

const typeModel = computed<string>({
    get: () => typeFilter.value,
    set: (value) => {
        typeFilter.value = value === 'all' ? 'all' : (value as IssueType);
    },
});

const priorityModel = computed<string>({
    get: () => priorityFilter.value,
    set: (value) => {
        priorityFilter.value =
            value === 'all' ? 'all' : (value as IssuePriority);
    },
});

const sprintModel = computed<string>({
    get: () => String(sprintFilter.value),
    set: (value) => {
        if (value === 'all' || value === 'backlog') {
            sprintFilter.value = value;

            return;
        }

        const parsed = Number(value);
        sprintFilter.value = Number.isInteger(parsed) ? parsed : 'all';
    },
});

const assigneeModel = computed<string>({
    get: () => String(assigneeFilter.value),
    set: (value) => {
        if (value === 'all' || value === 'unassigned') {
            assigneeFilter.value = value;

            return;
        }

        const parsed = Number(value);
        assigneeFilter.value = Number.isInteger(parsed) ? parsed : 'all';
    },
});

const labelModel = computed<string>({
    get: () => String(labelFilter.value),
    set: (value) => {
        labelFilter.value = value === 'all' ? 'all' : Number(value);
    },
});

const hasActiveFilters = computed<boolean>(
    () =>
        search.value.trim() !== '' ||
        statusFilter.value !== 'all' ||
        typeFilter.value !== 'all' ||
        priorityFilter.value !== 'all' ||
        sprintFilter.value !== 'all' ||
        assigneeFilter.value !== 'all' ||
        labelFilter.value !== 'all' ||
        onlyMine.value,
);

function matchesSearch(issue: BoardIssue, rawQuery: string): boolean {
    const query = rawQuery.trim().toLowerCase();

    if (query === '') {
        return true;
    }

    if (issue.key.toLowerCase().includes(query)) {
        return true;
    }

    if (
        (query.startsWith('#') &&
            String(issue.issue_number) === query.slice(1)) ||
        String(issue.issue_number) === query
    ) {
        return true;
    }

    if (issue.title.toLowerCase().includes(query)) {
        return true;
    }

    return (issue.description ?? '').toLowerCase().includes(query);
}

function compareIssues(left: BoardIssue, right: BoardIssue): number {
    const factor = sortDir.value === 'desc' ? -1 : 1;
    let delta = 0;

    switch (sortBy.value) {
        case 'issue_number':
            delta = left.issue_number - right.issue_number;
            break;
        case 'title':
            delta = left.title.localeCompare(right.title);
            break;
        case 'status': {
            const leftPos = statusMap.value.get(left.status_id)?.position ?? 0;
            const rightPos =
                statusMap.value.get(right.status_id)?.position ?? 0;
            delta = leftPos - rightPos;
            break;
        }
        case 'priority':
            delta =
                PRIORITY_RANK[left.priority] - PRIORITY_RANK[right.priority];
            break;
        case 'assignee':
            delta = (left.assignee?.name ?? 'zzzz').localeCompare(
                right.assignee?.name ?? 'zzzz',
            );
            break;
        case 'sprint': {
            const leftName =
                left.sprint_id === null
                    ? 'zzzz'
                    : (sprintMap.value.get(left.sprint_id)?.name ?? 'zzzz');
            const rightName =
                right.sprint_id === null
                    ? 'zzzz'
                    : (sprintMap.value.get(right.sprint_id)?.name ?? 'zzzz');
            delta = leftName.localeCompare(rightName);
            break;
        }
        case 'story_points':
            delta = (left.story_points ?? -1) - (right.story_points ?? -1);
            break;
        case 'original_estimate_minutes':
            delta =
                (left.original_estimate_minutes ?? -1) -
                (right.original_estimate_minutes ?? -1);
            break;
        case 'logged_minutes':
            delta = (left.logged_minutes ?? 0) - (right.logged_minutes ?? 0);
            break;
        case 'due_date':
            delta = (left.due_date ?? '9999-99-99').localeCompare(
                right.due_date ?? '9999-99-99',
            );
            break;
        case 'updated_at':
            delta = (left.updated_at ?? '').localeCompare(
                right.updated_at ?? '',
            );
            break;
    }

    if (delta !== 0) {
        return delta * factor;
    }

    return (left.issue_number - right.issue_number) * factor;
}

const filteredIssues = computed<BoardIssue[]>(() => {
    const currentUserId = auth.user?.id ?? 0;

    return issues.value
        .filter((issue) => {
            if (!matchesSearch(issue, search.value)) {
                return false;
            }

            if (onlyMine.value && issue.assignee_id !== currentUserId) {
                return false;
            }

            if (
                statusFilter.value !== 'all' &&
                issue.status_id !== statusFilter.value
            ) {
                return false;
            }

            if (typeFilter.value !== 'all' && issue.type !== typeFilter.value) {
                return false;
            }

            if (
                priorityFilter.value !== 'all' &&
                issue.priority !== priorityFilter.value
            ) {
                return false;
            }

            if (sprintFilter.value === 'backlog' && issue.sprint_id !== null) {
                return false;
            }

            if (
                typeof sprintFilter.value === 'number' &&
                issue.sprint_id !== sprintFilter.value
            ) {
                return false;
            }

            if (
                assigneeFilter.value === 'unassigned' &&
                issue.assignee_id !== null
            ) {
                return false;
            }

            if (
                typeof assigneeFilter.value === 'number' &&
                issue.assignee_id !== assigneeFilter.value
            ) {
                return false;
            }

            if (
                labelFilter.value !== 'all' &&
                !(issue.labels ?? []).some(
                    (label) => label.id === labelFilter.value,
                )
            ) {
                return false;
            }

            return true;
        })
        .sort(compareIssues);
});

const totalPoints = computed<number>(() =>
    filteredIssues.value.reduce(
        (sum, issue) => sum + (issue.story_points ?? 0),
        0,
    ),
);

const totalEstimatedMinutes = computed<number>(() =>
    filteredIssues.value.reduce(
        (sum, issue) => sum + (issue.original_estimate_minutes ?? 0),
        0,
    ),
);

const totalLoggedMinutes = computed<number>(() =>
    filteredIssues.value.reduce(
        (sum, issue) => sum + (issue.logged_minutes ?? 0),
        0,
    ),
);

const allVisibleSelected = computed<boolean>(
    () =>
        filteredIssues.value.length > 0 &&
        filteredIssues.value.every((issue) =>
            selectedIds.value.includes(issue.id),
        ),
);

const defaultInlineStatusId = computed<number | undefined>(() =>
    typeof statusFilter.value === 'number' ? statusFilter.value : undefined,
);

const defaultInlineSprintId = computed<number | null>(() =>
    typeof sprintFilter.value === 'number' ? sprintFilter.value : null,
);

const defaultInlineAssigneeId = computed<number | null>(() => {
    if (onlyMine.value && auth.user?.id) {
        return auth.user.id;
    }

    return typeof assigneeFilter.value === 'number'
        ? assigneeFilter.value
        : null;
});

function toggleSort(field: SortField): void {
    if (sortBy.value === field) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';

        return;
    }

    sortBy.value = field;
    sortDir.value =
        field === 'issue_number' || field === 'updated_at' ? 'desc' : 'asc';
}

function clearFilters(): void {
    search.value = '';
    statusFilter.value = 'all';
    typeFilter.value = 'all';
    priorityFilter.value = 'all';
    sprintFilter.value = 'all';
    assigneeFilter.value = 'all';
    labelFilter.value = 'all';
    onlyMine.value = false;
}

function hydrateFiltersFromQuery(): void {
    hydrating.value = true;
    const query = route.query;

    search.value = typeof query.q === 'string' ? query.q : '';
    onlyMine.value = query.mine === '1';

    statusFilter.value =
        typeof query.status === 'string' &&
        Number.isInteger(Number(query.status))
            ? Number(query.status)
            : 'all';

    typeFilter.value =
        typeof query.type === 'string' &&
        ISSUE_TYPES.includes(query.type as IssueType)
            ? (query.type as IssueType)
            : 'all';

    priorityFilter.value =
        typeof query.priority === 'string' &&
        ISSUE_PRIORITIES.includes(query.priority as IssuePriority)
            ? (query.priority as IssuePriority)
            : 'all';

    if (query.sprint === 'backlog') {
        sprintFilter.value = 'backlog';
    } else if (
        typeof query.sprint === 'string' &&
        Number.isInteger(Number(query.sprint))
    ) {
        sprintFilter.value = Number(query.sprint);
    } else {
        sprintFilter.value = 'all';
    }

    if (query.assignee === 'unassigned') {
        assigneeFilter.value = 'unassigned';
    } else if (
        typeof query.assignee === 'string' &&
        Number.isInteger(Number(query.assignee))
    ) {
        assigneeFilter.value = Number(query.assignee);
    } else {
        assigneeFilter.value = 'all';
    }

    labelFilter.value =
        typeof query.label === 'string' && Number.isInteger(Number(query.label))
            ? Number(query.label)
            : 'all';

    sortBy.value =
        typeof query.sort === 'string' &&
        SORT_FIELDS.includes(query.sort as SortField)
            ? (query.sort as SortField)
            : 'issue_number';

    sortDir.value =
        query.dir === 'asc' || query.dir === 'desc' ? query.dir : 'desc';

    hydrating.value = false;
}

watch(
    [
        search,
        statusFilter,
        typeFilter,
        priorityFilter,
        sprintFilter,
        assigneeFilter,
        labelFilter,
        onlyMine,
        sortBy,
        sortDir,
    ],
    () => {
        if (hydrating.value) {
            return;
        }

        const next: Record<string, string> = {};

        if (typeof route.query.issue === 'string') {
            next.issue = route.query.issue;
        }

        if (search.value.trim() !== '') next.q = search.value.trim();
        if (onlyMine.value) next.mine = '1';
        if (statusFilter.value !== 'all')
            next.status = String(statusFilter.value);
        if (typeFilter.value !== 'all') next.type = typeFilter.value;
        if (priorityFilter.value !== 'all')
            next.priority = priorityFilter.value;
        if (sprintFilter.value !== 'all')
            next.sprint = String(sprintFilter.value);
        if (assigneeFilter.value !== 'all')
            next.assignee = String(assigneeFilter.value);
        if (labelFilter.value !== 'all') next.label = String(labelFilter.value);
        if (sortBy.value !== 'issue_number') next.sort = sortBy.value;
        if (sortDir.value !== 'desc') next.dir = sortDir.value;

        if (JSON.stringify(next) !== JSON.stringify(route.query)) {
            void router.replace({ query: next });
        }
    },
);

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
        const [
            statusResponse,
            sprintResponse,
            labelResponse,
            memberResponse,
            loadedIssues,
        ] = await Promise.all([
            api.get<{ data: WorkflowStatus[] }>(
                `/projects/${props.project.id}/workflow-statuses`,
            ),
            api.get<{ data: Sprint[] }>(
                `/projects/${props.project.id}/sprints`,
            ),
            api.get<{ data: IssueLabel[] }>(
                `/projects/${props.project.id}/labels`,
            ),
            api.get<Paginated<BoardMember>>(
                `/workspaces/${props.project.workspace_id}/members`,
                { query: { per_page: 100 } },
            ),
            fetchAllIssues(props.project.id),
        ]);

        statuses.value = statusResponse.data;
        sprints.value = sprintResponse.data;
        labels.value = labelResponse.data;
        members.value = memberResponse.data;
        issues.value = loadedIssues;

        const validIds = new Set(loadedIssues.map((issue) => issue.id));
        selectedIds.value = selectedIds.value.filter((id) => validIds.has(id));
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}

function isUpdating(issueId: number): boolean {
    return updatingIds.value.includes(issueId);
}

async function patchIssueField(
    issue: BoardIssue,
    patch: {
        status_id?: number;
        priority?: IssuePriority;
        assignee_id?: number | null;
        sprint_id?: number | null;
    },
): Promise<void> {
    updatingIds.value = [...updatingIds.value, issue.id];

    try {
        const response = await api.patch<{ data: BoardIssue }>(
            `/projects/${props.project.id}/issues/${issue.id}`,
            patch,
        );
        issues.value = issues.value.map((candidate) =>
            candidate.id === issue.id ? response.data : candidate,
        );
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
        await load(true);
    } finally {
        updatingIds.value = updatingIds.value.filter((id) => id !== issue.id);
    }
}

function onStatusSelect(issue: BoardIssue, event: Event): void {
    const nextStatusId = Number((event.target as HTMLSelectElement).value);

    if (nextStatusId === issue.status_id || !Number.isInteger(nextStatusId)) {
        return;
    }

    void patchIssueField(issue, { status_id: nextStatusId });
}

function onPrioritySelect(issue: BoardIssue, event: Event): void {
    const nextPriority = (event.target as HTMLSelectElement)
        .value as IssuePriority;

    if (nextPriority === issue.priority) {
        return;
    }

    void patchIssueField(issue, { priority: nextPriority });
}

function onAssigneeSelect(issue: BoardIssue, event: Event): void {
    const raw = (event.target as HTMLSelectElement).value;
    const nextAssigneeId = raw === '' ? null : Number(raw);

    if (nextAssigneeId === issue.assignee_id) {
        return;
    }

    void patchIssueField(issue, { assignee_id: nextAssigneeId });
}

function onSprintSelect(issue: BoardIssue, event: Event): void {
    const raw = (event.target as HTMLSelectElement).value;
    const nextSprintId = raw === '' ? null : Number(raw);

    if (nextSprintId === issue.sprint_id) {
        return;
    }

    void patchIssueField(issue, { sprint_id: nextSprintId });
}

function toggleSelect(issueId: number): void {
    if (selectedIds.value.includes(issueId)) {
        selectedIds.value = selectedIds.value.filter((id) => id !== issueId);
    } else {
        selectedIds.value = [...selectedIds.value, issueId];
    }
}

function toggleSelectAllVisible(): void {
    const visibleIds = filteredIssues.value.map((issue) => issue.id);

    if (allVisibleSelected.value) {
        const visibleSet = new Set(visibleIds);
        selectedIds.value = selectedIds.value.filter(
            (id) => !visibleSet.has(id),
        );

        return;
    }

    const merged = new Set([...selectedIds.value, ...visibleIds]);
    selectedIds.value = [...merged];
}

function selectAllFiltered(): void {
    selectedIds.value = filteredIssues.value.map((issue) => issue.id);
}

function clearSelection(): void {
    selectedIds.value = [];
}

function onInlineCreated(created: BoardIssue): void {
    issues.value = [created, ...issues.value];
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

function openIssue(issueId: number): void {
    selectedIssueId.value = issueId;
}

function syncDeepLinkedIssue(): void {
    const raw = route.query.issue;

    if (typeof raw !== 'string') {
        return;
    }

    const issueId = Number(raw);

    if (Number.isInteger(issueId) && issueId > 0) {
        selectedIssueId.value = issueId;
    }
}

function onDrawerOpen(open: boolean): void {
    if (open) {
        return;
    }

    selectedIssueId.value = null;

    if (route.query.issue !== undefined) {
        const nextQuery = { ...route.query };
        delete nextQuery.issue;
        void router.replace({ query: nextQuery });
    }

    void load(true);
}

watch(
    () => route.query.issue,
    () => syncDeepLinkedIssue(),
);

watch(
    () => props.project.id,
    () => {
        hydrateFiltersFromQuery();
        void load();
    },
);

onMounted(() => {
    hydrateFiltersFromQuery();
    syncDeepLinkedIssue();
    void load();
});
</script>

<template>
    <div class="flex flex-1 flex-col gap-4 p-4 sm:p-6">
        <div
            class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4"
        >
            <div>
                <div class="flex items-center gap-2">
                    <Badge variant="outline" class="font-mono text-xs">
                        {{ project.key }}
                    </Badge>
                    <h1 class="text-xl font-semibold tracking-tight">
                        {{ project.name }}
                    </h1>
                    <Badge
                        v-if="!canEdit"
                        variant="outline"
                        class="text-xs text-muted-foreground"
                    >
                        Read-only viewer
                    </Badge>
                </div>
                <p
                    v-if="project.description"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    {{ project.description }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <ProjectNav
                    :project-id="project.id"
                    active="list"
                    :can-manage="canManageSprints"
                />

                <Button
                    size="sm"
                    variant="outline"
                    @click="transferOpen = true"
                >
                    <Download class="size-3.5" />
                    Import / Export
                </Button>

                <Button
                    size="sm"
                    variant="outline"
                    :disabled="loading"
                    @click="load()"
                >
                    <RefreshCw
                        class="size-3.5"
                        :class="{ 'animate-spin': loading }"
                    />
                    Refresh
                </Button>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center gap-2 rounded-xl border border-border bg-card/60 p-2.5"
        >
            <div class="relative min-w-52 flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    type="search"
                    placeholder="Search key (e.g. ECOM-12), title, or description…"
                    class="h-8 bg-background pl-8 text-xs"
                    aria-label="Search issues"
                />
            </div>

            <Button
                size="sm"
                :variant="onlyMine ? 'default' : 'outline'"
                class="h-8 gap-1.5 text-xs"
                @click="onlyMine = !onlyMine"
            >
                <UserRound class="size-3.5" />
                Only my issues
            </Button>

            <FilterSelect
                v-model="statusModel"
                :options="statusOptions"
                aria-label="Filter by status"
                class="w-[140px] text-xs"
            />

            <FilterSelect
                v-model="typeModel"
                :options="typeOptions"
                aria-label="Filter by type"
                class="w-[120px] text-xs"
            />

            <FilterSelect
                v-model="priorityModel"
                :options="priorityOptions"
                aria-label="Filter by priority"
                class="w-[130px] text-xs"
            />

            <FilterSelect
                v-model="sprintModel"
                :options="sprintOptions"
                aria-label="Filter by sprint"
                class="w-[165px] text-xs"
            />

            <FilterSelect
                v-model="assigneeModel"
                :options="assigneeOptions"
                aria-label="Filter by assignee"
                class="w-[145px] text-xs"
            />

            <FilterSelect
                v-if="labels.length > 0"
                v-model="labelModel"
                :options="labelOptions"
                aria-label="Filter by label"
                class="w-[135px] text-xs"
            />

            <Button
                v-if="hasActiveFilters"
                size="sm"
                variant="ghost"
                class="h-8 gap-1 px-2 text-xs text-muted-foreground"
                @click="clearFilters"
            >
                <X class="size-3.5" />
                Clear
            </Button>

            <div
                class="ml-auto flex items-center gap-2 text-xs text-muted-foreground"
            >
                <span>
                    {{ filteredIssues.length }} of {{ issues.length }} issues
                </span>
                <span
                    v-if="totalPoints > 0"
                    class="rounded-full bg-primary/10 px-2 py-0.5 font-medium text-primary"
                >
                    {{ totalPoints }} pts
                </span>
                <span
                    v-if="totalEstimatedMinutes > 0 || totalLoggedMinutes > 0"
                    class="rounded-full bg-emerald-500/10 px-2 py-0.5 font-medium text-emerald-700 dark:text-emerald-300"
                >
                    {{ formatDuration(totalLoggedMinutes) || '0m' }} /
                    {{ formatDuration(totalEstimatedMinutes) || '0m' }}
                </span>
            </div>
        </div>

        <div
            v-if="error"
            class="rounded-xl border border-destructive/30 bg-destructive/5 p-6 text-center text-sm text-destructive"
        >
            {{ error }}
        </div>

        <div v-else-if="loading" class="space-y-2">
            <Skeleton v-for="i in 8" :key="i" class="h-11 rounded-lg" />
        </div>

        <div
            v-else
            class="overflow-hidden rounded-xl border border-border bg-card shadow-xs"
        >
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead
                        class="border-b border-border bg-muted/40 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="w-10 px-3 py-2.5 text-center">
                                <input
                                    type="checkbox"
                                    :checked="allVisibleSelected"
                                    :disabled="
                                        !canEdit || filteredIssues.length === 0
                                    "
                                    aria-label="Select all visible issues"
                                    class="size-3.5 cursor-pointer rounded border-border accent-primary"
                                    @change="toggleSelectAllVisible"
                                />
                            </th>
                            <th class="px-3 py-2.5 whitespace-nowrap">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="toggleSort('issue_number')"
                                >
                                    <span>Key</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy === 'issue_number' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy === 'issue_number' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                            <th class="min-w-72 px-3 py-2.5">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="toggleSort('title')"
                                >
                                    <span>Summary</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy === 'title' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy === 'title' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                            <th class="px-3 py-2.5 whitespace-nowrap">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="toggleSort('status')"
                                >
                                    <span>Status</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy === 'status' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy === 'status' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                            <th class="px-3 py-2.5 whitespace-nowrap">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="toggleSort('priority')"
                                >
                                    <span>Priority</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy === 'priority' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy === 'priority' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                            <th class="px-3 py-2.5 whitespace-nowrap">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="toggleSort('assignee')"
                                >
                                    <span>Assignee</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy === 'assignee' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy === 'assignee' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                            <th class="px-3 py-2.5 whitespace-nowrap">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="toggleSort('sprint')"
                                >
                                    <span>Sprint</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy === 'sprint' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy === 'sprint' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                            <th
                                class="px-3 py-2.5 text-right whitespace-nowrap"
                            >
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="toggleSort('story_points')"
                                >
                                    <span>Pts</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy === 'story_points' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy === 'story_points' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                            <th
                                class="px-3 py-2.5 text-right whitespace-nowrap"
                            >
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="
                                        toggleSort('original_estimate_minutes')
                                    "
                                >
                                    <span>Est</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy ===
                                                'original_estimate_minutes' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy ===
                                                'original_estimate_minutes' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                            <th
                                class="px-3 py-2.5 text-right whitespace-nowrap"
                            >
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="toggleSort('logged_minutes')"
                                >
                                    <span>Logged</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy === 'logged_minutes' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy === 'logged_minutes' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                            <th class="px-3 py-2.5 whitespace-nowrap">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="toggleSort('due_date')"
                                >
                                    <span>Due</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy === 'due_date' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy === 'due_date' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                            <th class="px-3 py-2.5 whitespace-nowrap">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-foreground"
                                    @click="toggleSort('updated_at')"
                                >
                                    <span>Updated</span>
                                    <ArrowUp
                                        v-if="
                                            sortBy === 'updated_at' &&
                                            sortDir === 'asc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            sortBy === 'updated_at' &&
                                            sortDir === 'desc'
                                        "
                                        class="size-3 text-primary"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-40"
                                    />
                                </button>
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-border/70">
                        <tr v-if="filteredIssues.length === 0">
                            <td
                                colspan="12"
                                class="px-4 py-12 text-center text-sm text-muted-foreground"
                            >
                                {{
                                    hasActiveFilters
                                        ? 'No issues match the current filters.'
                                        : 'No issues in this project yet. Create one below.'
                                }}
                            </td>
                        </tr>

                        <tr
                            v-for="issue in filteredIssues"
                            :key="issue.id"
                            class="transition-colors hover:bg-muted/30"
                            :class="{
                                'bg-primary/5': selectedIds.includes(issue.id),
                                'opacity-60': isUpdating(issue.id),
                            }"
                        >
                            <td class="px-3 py-2 text-center">
                                <input
                                    type="checkbox"
                                    :checked="selectedIds.includes(issue.id)"
                                    :disabled="!canEdit"
                                    :aria-label="`Select ${issue.key}`"
                                    class="size-3.5 cursor-pointer rounded border-border accent-primary"
                                    @change="toggleSelect(issue.id)"
                                />
                            </td>

                            <td class="px-3 py-2 whitespace-nowrap">
                                <div class="flex items-center gap-1.5">
                                    <Badge
                                        variant="outline"
                                        class="px-1.5 py-0 text-[10px]"
                                        :class="typeClass(issue.type)"
                                    >
                                        {{ typeLabel(issue.type) }}
                                    </Badge>
                                    <button
                                        type="button"
                                        class="font-mono text-xs font-semibold text-muted-foreground hover:text-primary hover:underline"
                                        @click="openIssue(issue.id)"
                                    >
                                        {{ issue.key }}
                                    </button>
                                </div>
                            </td>

                            <td class="px-3 py-2">
                                <div
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <button
                                        type="button"
                                        class="text-left font-medium text-foreground hover:text-primary hover:underline"
                                        @click="openIssue(issue.id)"
                                    >
                                        {{ issue.title }}
                                    </button>
                                    <span
                                        v-if="issue.parent"
                                        class="rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground"
                                        :title="issue.parent.title"
                                    >
                                        ↳ {{ issue.parent.key }}
                                    </span>
                                    <span
                                        v-if="issue.subtasks_count > 0"
                                        class="rounded bg-muted px-1.5 py-0.5 text-[10px] text-muted-foreground"
                                    >
                                        {{ issue.completed_subtasks_count }}/{{
                                            issue.subtasks_count
                                        }}
                                        subtasks
                                    </span>
                                    <span
                                        v-for="label in issue.labels ?? []"
                                        :key="label.id"
                                        class="inline-flex items-center gap-1 rounded-full border border-border px-1.5 py-0 text-[10px] text-muted-foreground"
                                    >
                                        <span
                                            class="size-1.5 rounded-full"
                                            :style="{
                                                backgroundColor: label.color,
                                            }"
                                        />
                                        {{ label.name }}
                                    </span>
                                </div>
                            </td>

                            <td class="px-3 py-2 whitespace-nowrap">
                                <div class="flex items-center gap-1.5">
                                    <span
                                        class="size-2 shrink-0 rounded-full"
                                        :style="{
                                            backgroundColor:
                                                statusMap.get(issue.status_id)
                                                    ?.color ?? '#94a3b8',
                                        }"
                                    />
                                    <select
                                        :value="issue.status_id"
                                        :disabled="
                                            !canEdit || isUpdating(issue.id)
                                        "
                                        :aria-label="`Status for ${issue.key}`"
                                        class="h-7 rounded-md border border-transparent bg-transparent pr-1 text-xs font-medium hover:border-border focus:border-primary focus:bg-background focus:outline-none"
                                        @change="onStatusSelect(issue, $event)"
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
                            </td>

                            <td class="px-3 py-2 whitespace-nowrap">
                                <div class="flex items-center gap-1.5">
                                    <span
                                        class="size-2 shrink-0 rounded-full"
                                        :class="
                                            priorityDotClass(issue.priority)
                                        "
                                    />
                                    <select
                                        :value="issue.priority"
                                        :disabled="
                                            !canEdit || isUpdating(issue.id)
                                        "
                                        :aria-label="`Priority for ${issue.key}`"
                                        class="h-7 rounded-md border border-transparent bg-transparent pr-1 text-xs font-medium hover:border-border focus:border-primary focus:bg-background focus:outline-none"
                                        @change="
                                            onPrioritySelect(issue, $event)
                                        "
                                    >
                                        <option
                                            v-for="priority in ISSUE_PRIORITIES"
                                            :key="priority"
                                            :value="priority"
                                        >
                                            {{ priorityLabel(priority) }}
                                        </option>
                                    </select>
                                </div>
                            </td>

                            <td class="px-3 py-2 whitespace-nowrap">
                                <select
                                    :value="issue.assignee_id ?? ''"
                                    :disabled="!canEdit || isUpdating(issue.id)"
                                    :aria-label="`Assignee for ${issue.key}`"
                                    class="h-7 max-w-36 rounded-md border border-transparent bg-transparent pr-1 text-xs hover:border-border focus:border-primary focus:bg-background focus:outline-none"
                                    @change="onAssigneeSelect(issue, $event)"
                                >
                                    <option value="">Unassigned</option>
                                    <option
                                        v-for="member in members"
                                        :key="member.user.id"
                                        :value="member.user.id"
                                    >
                                        {{ member.user.name }}
                                    </option>
                                </select>
                            </td>

                            <td class="px-3 py-2 whitespace-nowrap">
                                <select
                                    v-if="
                                        issue.type !== 'epic' &&
                                        issue.type !== 'subtask'
                                    "
                                    :value="issue.sprint_id ?? ''"
                                    :disabled="!canEdit || isUpdating(issue.id)"
                                    :aria-label="`Sprint for ${issue.key}`"
                                    class="h-7 max-w-36 rounded-md border border-transparent bg-transparent pr-1 text-xs hover:border-border focus:border-primary focus:bg-background focus:outline-none"
                                    @change="onSprintSelect(issue, $event)"
                                >
                                    <option value="">Backlog</option>
                                    <option
                                        v-for="sprint in sprints"
                                        :key="sprint.id"
                                        :value="sprint.id"
                                    >
                                        {{ sprint.name }}
                                    </option>
                                </select>
                                <span
                                    v-else
                                    class="px-1 text-xs text-muted-foreground"
                                >
                                    —
                                </span>
                            </td>

                            <td
                                class="px-3 py-2 text-right font-mono text-xs whitespace-nowrap text-muted-foreground"
                            >
                                {{ issue.story_points ?? '—' }}
                            </td>

                            <td
                                class="px-3 py-2 text-right font-mono text-xs whitespace-nowrap text-muted-foreground"
                            >
                                {{
                                    formatDuration(
                                        issue.original_estimate_minutes,
                                    ) || '—'
                                }}
                            </td>

                            <td
                                class="px-3 py-2 text-right font-mono text-xs whitespace-nowrap text-muted-foreground"
                            >
                                {{
                                    (issue.logged_minutes ?? 0) > 0
                                        ? formatDuration(issue.logged_minutes)
                                        : '—'
                                }}
                            </td>

                            <td class="px-3 py-2 text-xs whitespace-nowrap">
                                <span
                                    v-if="issue.due_date"
                                    :class="
                                        isOverdue(
                                            issue.due_date,
                                            statusMap.get(issue.status_id)
                                                ?.category,
                                        )
                                            ? 'font-semibold text-destructive'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{ formatShortDate(issue.due_date) }}
                                </span>
                                <span v-else class="text-muted-foreground">
                                    —
                                </span>
                            </td>

                            <td
                                class="px-3 py-2 text-xs whitespace-nowrap text-muted-foreground"
                            >
                                {{
                                    issue.updated_at
                                        ? formatShortDate(
                                              issue.updated_at.slice(0, 10),
                                          )
                                        : '—'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="canEdit" class="border-t border-border bg-muted/20 p-2">
                <InlineIssueCreate
                    :project-id="project.id"
                    :status-id="defaultInlineStatusId"
                    :sprint-id="defaultInlineSprintId"
                    :assignee-id="defaultInlineAssigneeId"
                    @created="onInlineCreated"
                />
            </div>
        </div>
    </div>

    <BulkActionBar
        v-if="canEdit"
        :selected-count="selectedIds.length"
        :total-count="filteredIssues.length"
        :statuses="statuses"
        :sprints="sprints"
        :members="members"
        :busy="bulking"
        :can-delete="canManageSprints"
        @select-all="selectAllFiltered"
        @clear="clearSelection"
        @move-status="(statusId) => bulkUpdate({ status_id: statusId })"
        @assign="(assigneeId) => bulkUpdate({ assignee_id: assigneeId })"
        @move-sprint="(sprintId) => bulkUpdate({ sprint_id: sprintId })"
        @set-priority="(priority) => bulkUpdate({ priority })"
        @delete="bulkDelete"
    />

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

    <IssueImportExportModal
        v-model:open="transferOpen"
        :project-id="project.id"
        :project-key="project.key"
        :can-import="canEdit"
        @imported="load()"
    />
</template>
