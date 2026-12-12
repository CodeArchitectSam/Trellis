import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import { api, apiErrorMessage } from '@/lib/api';
import type {
    BoardFilters,
    BoardIssue,
    BoardMember,
    BoardProject,
    IssueLabel,
    IssuePriority,
    Paginated,
    Sprint,
    StatusCategory,
    WorkflowStatus,
} from '@/types/board';

export const DEFAULT_BOARD_FILTERS: BoardFilters = {
    onlyMine: false,
    sprintId: 'active',
    epicId: null,
    labelId: null,
    type: 'all',
    priority: 'all',
    assigneeId: 'all',
    search: '',
    swimlane: 'none',
};

type LoadBoardOptions = {
    project: BoardProject;
    currentUserId: number;
};

type CreateStatusInput = {
    name: string;
    category: StatusCategory;
    color: string;
    wip_limit?: number | null;
};

type UpdateStatusInput = {
    name?: string;
    category?: StatusCategory;
    color?: string;
    wip_limit?: number | null;
};

type MoveExtraPatch = {
    assignee_id?: number | null;
    parent_id?: number | null;
};

type BulkUpdatePatch = {
    status_id?: number;
    assignee_id?: number | null;
    sprint_id?: number | null;
    priority?: IssuePriority;
};

const PAGE_SIZE = 100;
const MAX_PAGES = 50;

function byPosition(left: WorkflowStatus, right: WorkflowStatus): number {
    return left.position - right.position;
}

function byIssueOrder(left: BoardIssue, right: BoardIssue): number {
    return (
        left.position - right.position || left.issue_number - right.issue_number
    );
}

export const useBoardStore = defineStore('board', () => {
    const project = ref<BoardProject | null>(null);
    const currentUserId = ref<number>(0);
    const statuses = ref<WorkflowStatus[]>([]);
    const sprints = ref<Sprint[]>([]);
    const labels = ref<IssueLabel[]>([]);
    const issues = ref<BoardIssue[]>([]);
    const members = ref<BoardMember[]>([]);
    const filters = ref<BoardFilters>({ ...DEFAULT_BOARD_FILTERS });
    const loading = ref(false);
    const error = ref<string | null>(null);
    const movingIssueIds = ref<number[]>([]);
    const selectedIssueId = ref<number | null>(null);
    const selectedIds = ref<number[]>([]);
    const bulking = ref(false);

    const issueMap = computed<Map<number, BoardIssue>>(
        () => new Map(issues.value.map((issue) => [issue.id, issue])),
    );

    /**
     * Walk the parent chain to find the story/task/bug a subtask belongs to, or the issue itself if top-level.
     */
    function storyIdFor(issue: BoardIssue): number | null {
        if (issue.type === 'epic') {
            return null;
        }

        if (issue.type === 'subtask' && issue.parent_id !== null) {
            return issue.parent_id;
        }

        return issue.id;
    }
    function epicIdFor(issue: BoardIssue): number | null {
        let current: BoardIssue | undefined = issue;
        const visited = new Set<number>();

        while (
            current !== undefined &&
            current.parent_id !== null &&
            !visited.has(current.id)
        ) {
            visited.add(current.id);

            const parent = issueMap.value.get(current.parent_id);

            if (parent === undefined) {
                return null;
            }

            if (parent.type === 'epic') {
                return parent.id;
            }

            current = parent;
        }

        return null;
    }

    const activeSprint = computed<Sprint | null>(
        () =>
            sprints.value.find((sprint) => sprint.status === 'active') ?? null,
    );

    const completedSprintIds = computed<Set<number>>(
        () =>
            new Set(
                sprints.value
                    .filter((sprint) => sprint.status === 'completed')
                    .map((sprint) => sprint.id),
            ),
    );

    const filteredIssues = computed<BoardIssue[]>(() => {
        const active = filters.value;
        const term = active.search.trim().toLowerCase();

        return issues.value.filter((issue) => {
            if (active.onlyMine && issue.assignee_id !== currentUserId.value) {
                return false;
            }

            if (active.sprintId === 'active') {
                if (activeSprint.value !== null) {
                    if (issue.sprint_id !== activeSprint.value.id) {
                        return false;
                    }
                } else if (
                    issue.sprint_id !== null &&
                    completedSprintIds.value.has(issue.sprint_id)
                ) {
                    return false;
                }
            } else if (active.sprintId === 'backlog') {
                if (issue.sprint_id !== null) {
                    return false;
                }
            } else if (
                active.sprintId !== 'all' &&
                issue.sprint_id !== active.sprintId
            ) {
                return false;
            }

            if (active.type !== 'all' && issue.type !== active.type) {
                return false;
            }

            if (
                active.priority !== 'all' &&
                issue.priority !== active.priority
            ) {
                return false;
            }

            if (active.assigneeId === 'unassigned') {
                if (issue.assignee_id !== null) {
                    return false;
                }
            } else if (
                active.assigneeId !== 'all' &&
                issue.assignee_id !== active.assigneeId
            ) {
                return false;
            }

            if (
                active.epicId !== null &&
                issue.id !== active.epicId &&
                epicIdFor(issue) !== active.epicId
            ) {
                return false;
            }

            if (
                active.labelId !== null &&
                !(issue.labels ?? []).some(
                    (label) => label.id === active.labelId,
                )
            ) {
                return false;
            }

            if (term !== '') {
                const haystack = `${issue.key} ${issue.title}`.toLowerCase();

                if (!haystack.includes(term)) {
                    return false;
                }
            }

            return true;
        });
    });

    const groupedIssues = computed<Record<number, BoardIssue[]>>(() => {
        const groups: Record<number, BoardIssue[]> = {};

        for (const issue of filteredIssues.value) {
            (groups[issue.status_id] ??= []).push(issue);
        }

        for (const list of Object.values(groups)) {
            list.sort(byIssueOrder);
        }

        return groups;
    });

    const countsByStatus = computed<Record<number, number>>(() => {
        const counts: Record<number, number> = {};

        for (const status of statuses.value) {
            counts[status.id] = 0;
        }

        for (const issue of filteredIssues.value) {
            counts[issue.status_id] = (counts[issue.status_id] ?? 0) + 1;
        }

        return counts;
    });

    const epics = computed<BoardIssue[]>(() =>
        issues.value
            .filter((issue) => issue.type === 'epic')
            .sort((left, right) => left.issue_number - right.issue_number),
    );

    const assignees = computed<BoardMember[]>(() =>
        [...members.value].sort((left, right) =>
            left.user.name.localeCompare(right.user.name),
        ),
    );

    const activeFilterCount = computed<number>(() => {
        const active = filters.value;
        let count = 0;

        if (active.onlyMine) count += 1;
        if (active.sprintId !== 'active') count += 1;
        if (active.epicId !== null) count += 1;
        if (active.labelId !== null) count += 1;
        if (active.type !== 'all') count += 1;
        if (active.priority !== 'all') count += 1;
        if (active.assigneeId !== 'all') count += 1;
        if (active.search.trim() !== '') count += 1;

        return count;
    });

    function isSelected(issueId: number): boolean {
        return selectedIds.value.includes(issueId);
    }

    function toggleSelect(issueId: number): void {
        selectedIds.value = isSelected(issueId)
            ? selectedIds.value.filter((id) => id !== issueId)
            : [...selectedIds.value, issueId];
    }

    function selectAllFiltered(): void {
        selectedIds.value = filteredIssues.value.map((issue) => issue.id);
    }

    function clearSelection(): void {
        selectedIds.value = [];
    }

    function isMoving(issueId: number): boolean {
        return movingIssueIds.value.includes(issueId);
    }

    function findIssue(issueId: number): BoardIssue | undefined {
        return issues.value.find((issue) => issue.id === issueId);
    }

    /**
     * Open the detail drawer for an issue.
     */
    function openIssue(issueId: number): void {
        selectedIssueId.value = issueId;
    }

    /**
     * Close the detail drawer.
     */
    function closeIssue(): void {
        selectedIssueId.value = null;
    }

    /**
     * Merge changed fields back into the loaded board issue.
     */
    function syncIssue(patch: Partial<BoardIssue> & { id: number }): void {
        const index = issues.value.findIndex((issue) => issue.id === patch.id);

        if (index === -1) {
            return;
        }

        issues.value[index] = { ...issues.value[index], ...patch };
    }

    /**
     * Add a newly created issue to the board, or update it if present.
     */
    function addIssue(issue: BoardIssue): void {
        if (findIssue(issue.id) !== undefined) {
            syncIssue(issue);

            return;
        }

        issues.value = [...issues.value, issue];
    }

    /**
     * Remove a deleted issue and any cascade-deleted descendants from state.
     */
    function removeIssue(issueId: number): void {
        const removed = new Set<number>([issueId]);
        let added = true;

        while (added) {
            added = false;

            for (const candidate of issues.value) {
                if (
                    candidate.parent_id !== null &&
                    removed.has(candidate.parent_id) &&
                    !removed.has(candidate.id)
                ) {
                    removed.add(candidate.id);
                    added = true;
                }
            }
        }

        issues.value = issues.value.filter((issue) => !removed.has(issue.id));

        if (
            selectedIssueId.value !== null &&
            removed.has(selectedIssueId.value)
        ) {
            selectedIssueId.value = null;
        }

        selectedIds.value = selectedIds.value.filter((id) => !removed.has(id));
    }

    /**
     * Add or update a sprint in the loaded project sprints.
     */
    function addLabel(label: IssueLabel): void {
        if (labels.value.some((candidate) => candidate.id === label.id)) {
            labels.value = labels.value.map((candidate) =>
                candidate.id === label.id ? label : candidate,
            );

            return;
        }

        labels.value = [...labels.value, label].sort((left, right) =>
            left.name.localeCompare(right.name),
        );
    }

    function addSprint(sprint: Sprint): void {
        const index = sprints.value.findIndex(
            (candidate) => candidate.id === sprint.id,
        );

        if (index === -1) {
            sprints.value = [...sprints.value, sprint];

            return;
        }

        sprints.value = sprints.value.map((candidate) =>
            candidate.id === sprint.id ? sprint : candidate,
        );
    }

    function issuesForStatus(statusId: number): BoardIssue[] {
        return groupedIssues.value[statusId] ?? [];
    }

    function setFilter<K extends keyof BoardFilters>(
        key: K,
        value: BoardFilters[K],
    ): void {
        filters.value = { ...filters.value, [key]: value };
    }

    function setFilters(patch: Partial<BoardFilters>): void {
        filters.value = { ...filters.value, ...patch };
    }

    function setOnlyMine(value: boolean): void {
        setFilter('onlyMine', value);
    }

    function resetFilters(): void {
        filters.value = {
            ...DEFAULT_BOARD_FILTERS,
            swimlane: filters.value.swimlane,
        };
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

    async function fetchAllMembers(
        workspaceId: number,
    ): Promise<BoardMember[]> {
        const collected: BoardMember[] = [];
        let page = 1;

        for (let attempt = 0; attempt < MAX_PAGES; attempt += 1) {
            const response = await api.get<Paginated<BoardMember>>(
                `/workspaces/${workspaceId}/members`,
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

    async function load(options: LoadBoardOptions): Promise<void> {
        project.value = options.project;
        currentUserId.value = options.currentUserId;
        statuses.value = [];
        sprints.value = [];
        labels.value = [];
        issues.value = [];
        members.value = [];
        selectedIds.value = [];
        loading.value = true;
        error.value = null;

        try {
            const [
                statusResponse,
                sprintResponse,
                labelResponse,
                loadedIssues,
                loadedMembers,
            ] = await Promise.all([
                api.get<{ data: WorkflowStatus[] }>(
                    `/projects/${options.project.id}/workflow-statuses`,
                ),
                api.get<{ data: Sprint[] }>(
                    `/projects/${options.project.id}/sprints`,
                ),
                api.get<{ data: IssueLabel[] }>(
                    `/projects/${options.project.id}/labels`,
                ),
                fetchAllIssues(options.project.id),
                fetchAllMembers(options.project.workspace_id),
            ]);

            statuses.value = statusResponse.data.sort(byPosition);
            sprints.value = sprintResponse.data;
            labels.value = labelResponse.data;
            issues.value = loadedIssues;
            members.value = loadedMembers;
        } catch (caught) {
            error.value = apiErrorMessage(caught);
        } finally {
            loading.value = false;
        }
    }

    async function refresh(): Promise<void> {
        if (project.value === null) {
            return;
        }

        const activeProject = project.value;

        loading.value = true;
        error.value = null;

        try {
            const [
                statusResponse,
                sprintResponse,
                labelResponse,
                loadedIssues,
            ] = await Promise.all([
                api.get<{ data: WorkflowStatus[] }>(
                    `/projects/${activeProject.id}/workflow-statuses`,
                ),
                api.get<{ data: Sprint[] }>(
                    `/projects/${activeProject.id}/sprints`,
                ),
                api.get<{ data: IssueLabel[] }>(
                    `/projects/${activeProject.id}/labels`,
                ),
                fetchAllIssues(activeProject.id),
            ]);

            statuses.value = statusResponse.data.sort(byPosition);
            sprints.value = sprintResponse.data;
            labels.value = labelResponse.data;
            issues.value = loadedIssues;
        } catch (caught) {
            error.value = apiErrorMessage(caught);
        } finally {
            loading.value = false;
        }
    }

    /**
     * Compute a stable float position for an issue dropped at the given index.
     */
    function positionForIndex(column: BoardIssue[], index: number): number {
        if (column.length === 0) {
            return 1;
        }

        const target = Math.max(0, Math.min(index, column.length));

        if (target === 0) {
            return column[0].position - 1;
        }

        if (target >= column.length) {
            return column[column.length - 1].position + 1;
        }

        return (column[target - 1].position + column[target].position) / 2;
    }

    /**
     * Optimistically move an issue, rolling back if the API call fails.
     */
    async function moveIssue(
        issueId: number,
        statusId: number,
        index: number,
        extraPatch?: MoveExtraPatch,
    ): Promise<void> {
        const issue = issues.value.find(
            (candidate) => candidate.id === issueId,
        );
        const destination = statuses.value.find(
            (status) => status.id === statusId,
        );

        if (issue === undefined || destination === undefined) {
            return;
        }

        const column = issuesForStatus(statusId).filter(
            (candidate) => candidate.id !== issueId,
        );
        const position = positionForIndex(column, index);
        const previous = {
            status_id: issue.status_id,
            position: issue.position,
            assignee_id: issue.assignee_id,
            assignee: issue.assignee,
            parent_id: issue.parent_id,
        };

        issue.status_id = statusId;
        issue.position = position;

        if (extraPatch !== undefined) {
            if ('assignee_id' in extraPatch) {
                issue.assignee_id = extraPatch.assignee_id ?? null;
                issue.assignee =
                    extraPatch.assignee_id == null
                        ? null
                        : (members.value.find(
                              (m) => m.user.id === extraPatch.assignee_id,
                          )?.user ?? issue.assignee);
            }

            if ('parent_id' in extraPatch) {
                issue.parent_id = extraPatch.parent_id ?? null;
            }
        }

        movingIssueIds.value = [...movingIssueIds.value, issueId];

        try {
            const hasExtra =
                extraPatch !== undefined && Object.keys(extraPatch).length > 0;
            const response = hasExtra
                ? await api.patch<{ data: BoardIssue }>(`/issues/${issueId}`, {
                      status_id: statusId,
                      position,
                      ...extraPatch,
                  })
                : await api.patch<{ data: BoardIssue }>(
                      `/issues/${issueId}/move`,
                      { status_id: statusId, position },
                  );

            syncIssue(response.data);
        } catch (caught) {
            issue.status_id = previous.status_id;
            issue.position = previous.position;
            issue.assignee_id = previous.assignee_id;
            issue.assignee = previous.assignee;
            issue.parent_id = previous.parent_id;
            toast.error(apiErrorMessage(caught));
        } finally {
            movingIssueIds.value = movingIssueIds.value.filter(
                (id) => id !== issueId,
            );
        }
    }

    async function bulkUpdate(patch: BulkUpdatePatch): Promise<void> {
        if (
            project.value === null ||
            selectedIds.value.length === 0 ||
            bulking.value
        ) {
            return;
        }

        bulking.value = true;

        try {
            const response = await api.post<{ data: BoardIssue[] }>(
                `/projects/${project.value.id}/issues/bulk`,
                {
                    action: 'update',
                    issue_ids: selectedIds.value,
                    ...patch,
                },
            );

            for (const updated of response.data) {
                syncIssue(updated);
            }

            toast.success(
                `Updated ${response.data.length} issue${response.data.length === 1 ? '' : 's'}`,
            );
            clearSelection();
        } catch (caught) {
            toast.error(apiErrorMessage(caught));
        } finally {
            bulking.value = false;
        }
    }

    async function bulkDelete(): Promise<void> {
        if (
            project.value === null ||
            selectedIds.value.length === 0 ||
            bulking.value
        ) {
            return;
        }

        bulking.value = true;

        try {
            const response = await api.post<{
                meta: { deleted_count: number; deleted_ids: number[] };
            }>(`/projects/${project.value.id}/issues/bulk`, {
                action: 'delete',
                issue_ids: selectedIds.value,
            });

            for (const deletedId of response.meta.deleted_ids) {
                removeIssue(deletedId);
            }

            toast.success(
                `Deleted ${response.meta.deleted_count} issue${response.meta.deleted_count === 1 ? '' : 's'}`,
            );
            clearSelection();
        } catch (caught) {
            toast.error(apiErrorMessage(caught));
        } finally {
            bulking.value = false;
        }
    }

    async function createStatus(
        input: CreateStatusInput,
    ): Promise<WorkflowStatus> {
        if (project.value === null) {
            throw new Error('No project is loaded.');
        }

        const response = await api.post<{ data: WorkflowStatus }>(
            `/projects/${project.value.id}/workflow-statuses`,
            input,
        );

        statuses.value = [...statuses.value, response.data].sort(byPosition);

        return response.data;
    }

    async function updateStatus(
        statusId: number,
        input: UpdateStatusInput,
    ): Promise<WorkflowStatus> {
        if (project.value === null) {
            throw new Error('No project is loaded.');
        }

        const response = await api.put<{ data: WorkflowStatus }>(
            `/projects/${project.value.id}/workflow-statuses/${statusId}`,
            input,
        );

        statuses.value = statuses.value
            .map((status) => (status.id === statusId ? response.data : status))
            .sort(byPosition);

        return response.data;
    }

    async function reorderStatuses(
        orderedIds: number[],
    ): Promise<WorkflowStatus[]> {
        if (project.value === null) {
            throw new Error('No project is loaded.');
        }

        const response = await api.patch<{ data: WorkflowStatus[] }>(
            `/projects/${project.value.id}/workflow-statuses/reorder`,
            { status_ids: orderedIds },
        );

        statuses.value = response.data.sort(byPosition);

        return statuses.value;
    }

    async function deleteStatus(
        statusId: number,
        targetStatusId?: number,
    ): Promise<void> {
        if (project.value === null) {
            throw new Error('No project is loaded.');
        }

        const payload =
            targetStatusId === undefined
                ? undefined
                : { target_status_id: targetStatusId };

        await api.delete(
            `/projects/${project.value.id}/workflow-statuses/${statusId}`,
            payload,
        );

        if (targetStatusId !== undefined) {
            const destination = statuses.value.find(
                (status) => status.id === targetStatusId,
            );
            issues.value = issues.value.map((issue) =>
                issue.status_id === statusId
                    ? {
                          ...issue,
                          status_id: targetStatusId,
                          status: destination ?? issue.status,
                      }
                    : issue,
            );
        }

        statuses.value = statuses.value.filter(
            (status) => status.id !== statusId,
        );
    }

    return {
        project,
        currentUserId,
        statuses,
        sprints,
        labels,
        activeSprint,
        issues,
        members,
        filters,
        loading,
        error,
        movingIssueIds,
        selectedIssueId,
        selectedIds,
        bulking,
        filteredIssues,
        groupedIssues,
        countsByStatus,
        epics,
        assignees,
        activeFilterCount,
        isMoving,
        isSelected,
        toggleSelect,
        selectAllFiltered,
        clearSelection,
        epicIdFor,
        storyIdFor,
        findIssue,
        openIssue,
        closeIssue,
        syncIssue,
        addIssue,
        removeIssue,
        addLabel,
        addSprint,
        issuesForStatus,
        setFilter,
        setFilters,
        setOnlyMine,
        resetFilters,
        load,
        refresh,
        moveIssue,
        bulkUpdate,
        bulkDelete,
        createStatus,
        updateStatus,
        reorderStatuses,
        deleteStatus,
    };
});
