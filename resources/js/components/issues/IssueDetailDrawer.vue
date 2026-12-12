<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import {
    AlignLeft,
    CalendarDays,
    CircleDot,
    Eye,
    EyeOff,
    Gauge,
    Maximize2,
    Pencil,
    Plus,
    RefreshCw,
    Tag,
    Trash2,
    UserRound,
    X,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import IssueActivityFeed from '@/components/issues/IssueActivityFeed.vue';
import IssueAttachmentsSection from '@/components/issues/IssueAttachmentsSection.vue';
import IssueCustomFieldsSection from '@/components/issues/IssueCustomFieldsSection.vue';
import IssueGitLinksSection from '@/components/issues/IssueGitLinksSection.vue';
import IssueLinksSection from '@/components/issues/IssueLinksSection.vue';
import IssueSubtasksSection from '@/components/issues/IssueSubtasksSection.vue';
import IssueTimeTrackingSection from '@/components/issues/IssueTimeTrackingSection.vue';
import MentionTextarea from '@/components/issues/MentionTextarea.vue';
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import {
    ISSUE_PRIORITIES,
    ISSUE_TYPES,
    categoryClass,
    priorityLabel,
    typeClass,
    typeLabel,
} from '@/lib/board';
import { renderMarkdown } from '@/lib/markdown';
import { useAuthStore } from '@/stores/auth';
import { useBoardStore } from '@/stores/board';
import type { User } from '@/types';
import type {
    BoardIssue,
    BoardMember,
    BoardProject,
    IssueAttachment,
    IssueComment,
    IssueCustomFieldValue,
    IssueDetail,
    IssueExternalLink,
    IssueLabel,
    IssueLink,
    Paginated,
    Sprint,
    WorkflowStatus,
} from '@/types/board';

const props = withDefaults(
    defineProps<{
        open: boolean;
        issueId: number | null;
        projectId: number;
        workspaceId?: number;
        canManageSprints?: boolean;
        canEdit?: boolean;
    }>(),
    {
        canManageSprints: false,
        canEdit: true,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    deleted: [issueId: number];
    'select-issue': [issueId: number];
}>();

const auth = useAuthStore();
const board = useBoardStore();
const router = useRouter();

const activityFeedRef = ref<InstanceType<typeof IssueActivityFeed> | null>(
    null,
);
const detail = ref<IssueDetail | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const titleDraft = ref('');
const descriptionDraft = ref('');
const storyPointsDraft = ref('');
const startDateDraft = ref('');
const dueDateDraft = ref('');
const editingDescription = ref(false);
const descriptionTab = ref<'write' | 'preview'>('write');
const pending = ref<Record<string, boolean>>({});
const addingSprint = ref(false);
const newSprintName = ref('');
const creatingSprint = ref(false);
const addingLabel = ref(false);
const newLabelName = ref('');
const newLabelColor = ref('#6366f1');
const creatingLabel = ref(false);
const deleteOpen = ref(false);
const deleting = ref(false);
const localStatuses = ref<WorkflowStatus[]>([]);
const localMembers = ref<BoardMember[]>([]);
const togglingWatch = ref(false);
const addingWatcher = ref(false);

const issueUrl = computed<string>(() =>
    detail.value === null
        ? ''
        : `/projects/${props.projectId}/issues/${detail.value.id}`,
);

function openFullPage(): void {
    if (issueUrl.value === '') {
        return;
    }

    emit('update:open', false);
    void router.push(issueUrl.value);
}

const canHaveSubtasks = computed<boolean>(() =>
    ['story', 'task', 'bug'].includes(detail.value?.type ?? ''),
);

const descriptionDirty = computed<boolean>(
    () => descriptionDraft.value !== (detail.value?.description ?? ''),
);

const renderedDescription = computed<string>(() =>
    renderMarkdown(detail.value?.description ?? ''),
);

const renderedDescriptionDraft = computed<string>(() =>
    renderMarkdown(descriptionDraft.value),
);

const canDelete = computed<boolean>(
    () => detail.value !== null && props.canManageSprints,
);

const statuses = computed<WorkflowStatus[]>(() =>
    board.project?.id === props.projectId && board.statuses.length > 0
        ? board.statuses
        : localStatuses.value,
);
const members = computed<BoardMember[]>(() =>
    board.project?.id === props.projectId && board.members.length > 0
        ? board.members
        : localMembers.value,
);
const sprints = computed<Sprint[]>(() => detail.value?.sprints ?? []);

const parentOptions = computed<BoardIssue[]>(() => {
    if (detail.value === null) {
        return [];
    }

    if (detail.value.type === 'subtask') {
        return board.issues.filter(
            (issue) =>
                issue.id !== detail.value?.id &&
                ['story', 'task', 'bug'].includes(issue.type),
        );
    }

    return board.epics;
});

const parentLabel = computed(() =>
    detail.value?.type === 'subtask' ? 'Parent issue' : 'Epic',
);

const statusValue = computed<string>({
    get: () => (detail.value === null ? '' : String(detail.value.status_id)),
    set: (value) => {
        if (detail.value === null || value === '') {
            return;
        }

        if (Number(value) === detail.value.status_id) {
            return;
        }

        void savePatch({ status_id: Number(value) }, 'status');
    },
});

const typeValue = computed<string>({
    get: () => detail.value?.type ?? 'task',
    set: (value) => {
        if (detail.value === null || value === detail.value.type) {
            return;
        }

        const payload: Record<string, unknown> = { type: value };

        if (value === 'epic') {
            payload.parent_id = null;
        }

        void savePatch(payload, 'type');
    },
});

const priorityValue = computed<string>({
    get: () => detail.value?.priority ?? 'medium',
    set: (value) => {
        if (detail.value === null || value === detail.value.priority) {
            return;
        }

        void savePatch({ priority: value }, 'priority');
    },
});

const assigneeValue = computed<string>({
    get: () =>
        detail.value?.assignee_id === null ||
        detail.value?.assignee_id === undefined
            ? 'unassigned'
            : String(detail.value.assignee_id),
    set: (value) => {
        if (detail.value === null) {
            return;
        }

        const assigneeId = value === 'unassigned' ? null : Number(value);

        if (assigneeId === detail.value.assignee_id) {
            return;
        }

        void savePatch({ assignee_id: assigneeId }, 'assignee');
    },
});

const sprintValue = computed<string>({
    get: () =>
        detail.value?.sprint_id === null ||
        detail.value?.sprint_id === undefined
            ? 'none'
            : String(detail.value.sprint_id),
    set: (value) => {
        if (detail.value === null) {
            return;
        }

        const sprintId = value === 'none' ? null : Number(value);

        if (sprintId === detail.value.sprint_id) {
            return;
        }

        void savePatch({ sprint_id: sprintId }, 'sprint');
    },
});

const parentValue = computed<string>({
    get: () =>
        detail.value?.parent_id === null ||
        detail.value?.parent_id === undefined
            ? 'none'
            : String(detail.value.parent_id),
    set: (value) => {
        if (detail.value === null) {
            return;
        }

        const parentId = value === 'none' ? null : Number(value);

        if (parentId === detail.value.parent_id) {
            return;
        }

        void savePatch({ parent_id: parentId }, 'parent');
    },
});

function isPending(key: string): boolean {
    return pending.value[key] === true;
}

function applyDetail(updated: IssueDetail): void {
    detail.value = updated;

    board.syncIssue({
        id: updated.id,
        title: updated.title,
        description: updated.description,
        type: updated.type,
        status_id: updated.status_id,
        priority: updated.priority,
        story_points: updated.story_points,
        start_date: updated.start_date,
        due_date: updated.due_date,
        assignee_id: updated.assignee_id,
        sprint_id: updated.sprint_id,
        parent_id: updated.parent_id,
        subtasks_count: updated.subtasks_count,
        completed_subtasks_count: updated.completed_subtasks_count,
        status: updated.status,
        assignee: updated.assignee,
        labels: updated.labels,
    });
}

async function refreshDetail(): Promise<void> {
    if (detail.value === null) {
        return;
    }

    try {
        const response = await api.get<{ data: IssueDetail }>(
            `/projects/${props.projectId}/issues/${detail.value.id}`,
        );

        if (detail.value?.id === response.data.id) {
            applyDetail(response.data);
        }
    } catch {
        // Silent background refresh; callers already updated optimistically.
    }
}

async function patchIssue(
    payload: Record<string, unknown>,
    key: string,
): Promise<IssueDetail | null> {
    if (detail.value === null || isPending(key)) {
        return null;
    }

    pending.value = { ...pending.value, [key]: true };

    try {
        const response = await api.patch<{ data: IssueDetail }>(
            issueUrl.value,
            payload,
        );

        applyDetail(response.data);

        return response.data;
    } catch (caught) {
        toast.error(apiErrorMessage(caught));

        return null;
    } finally {
        const next = { ...pending.value };
        delete next[key];
        pending.value = next;
    }
}

async function savePatch(
    payload: Record<string, unknown>,
    key: string,
): Promise<void> {
    await patchIssue(payload, key);
}

async function saveTitle(): Promise<void> {
    if (detail.value === null || isPending('title')) {
        return;
    }

    const title = titleDraft.value.trim();

    if (title === detail.value.title) {
        titleDraft.value = detail.value.title;

        return;
    }

    if (title.length < 2) {
        titleDraft.value = detail.value.title;
        toast.error('The title must be at least 2 characters.');

        return;
    }

    const updated = await patchIssue({ title }, 'title');

    if (updated !== null) {
        titleDraft.value = updated.title;
    }
}

async function saveDescription(): Promise<void> {
    if (detail.value === null) {
        return;
    }

    if (!descriptionDirty.value) {
        editingDescription.value = false;

        return;
    }

    const updated = await patchIssue(
        {
            description:
                descriptionDraft.value === '' ? null : descriptionDraft.value,
        },
        'description',
    );

    if (updated !== null) {
        descriptionDraft.value = updated.description ?? '';
        editingDescription.value = false;
    }
}

function startEditingDescription(): void {
    descriptionDraft.value = detail.value?.description ?? '';
    descriptionTab.value = 'write';
    editingDescription.value = true;
}

function cancelEditingDescription(): void {
    descriptionDraft.value = detail.value?.description ?? '';
    editingDescription.value = false;
}

async function deleteIssue(): Promise<void> {
    if (detail.value === null || deleting.value) {
        return;
    }

    const target = detail.value;
    deleting.value = true;

    try {
        await api.delete(issueUrl.value);
        board.removeIssue(target.id);
        deleteOpen.value = false;
        emit('deleted', target.id);
        emit('update:open', false);
        toast.success(`${target.key} deleted`);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deleting.value = false;
    }
}

function onTitleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter') {
        event.preventDefault();
        (event.target as HTMLInputElement).blur();
    }
}

async function saveStoryPoints(): Promise<void> {
    if (detail.value === null || isPending('story_points')) {
        return;
    }

    const raw = storyPointsDraft.value.trim();
    const next = raw === '' ? null : Number(raw);

    if (next !== null && (!Number.isFinite(next) || next < 0)) {
        storyPointsDraft.value =
            detail.value.story_points === null
                ? ''
                : String(detail.value.story_points);
        toast.error('Story points must be 0 or greater.');

        return;
    }

    if (next === detail.value.story_points) {
        return;
    }

    const updated = await patchIssue({ story_points: next }, 'story_points');

    if (updated !== null) {
        storyPointsDraft.value =
            updated.story_points === null ? '' : String(updated.story_points);
    }
}

async function saveStartDate(): Promise<void> {
    if (detail.value === null || isPending('start_date')) {
        return;
    }

    const next = startDateDraft.value === '' ? null : startDateDraft.value;

    if (next === detail.value.start_date) {
        return;
    }

    const updated = await patchIssue({ start_date: next }, 'start_date');

    if (updated !== null) {
        startDateDraft.value = updated.start_date ?? '';
    }
}

async function saveDueDate(): Promise<void> {
    if (detail.value === null || isPending('due_date')) {
        return;
    }

    const next = dueDateDraft.value === '' ? null : dueDateDraft.value;

    if (next === detail.value.due_date) {
        return;
    }

    const updated = await patchIssue({ due_date: next }, 'due_date');

    if (updated !== null) {
        dueDateDraft.value = updated.due_date ?? '';
    }
}

async function toggleLabel(labelId: number): Promise<void> {
    if (detail.value === null || isPending('labels')) {
        return;
    }

    const currentIds = detail.value.labels.map((label) => label.id);
    const nextIds = currentIds.includes(labelId)
        ? currentIds.filter((id) => id !== labelId)
        : [...currentIds, labelId];

    await patchIssue({ label_ids: nextIds }, 'labels');
}

async function createInlineLabel(): Promise<void> {
    const name = newLabelName.value.trim();

    if (name === '' || creatingLabel.value || detail.value === null) {
        return;
    }

    creatingLabel.value = true;

    try {
        const response = await api.post<{ data: IssueLabel }>(
            `/projects/${props.projectId}/labels`,
            { name, color: newLabelColor.value },
        );

        detail.value.project_labels = [
            ...detail.value.project_labels,
            response.data,
        ].sort((left, right) => left.name.localeCompare(right.name));
        board.addLabel(response.data);
        newLabelName.value = '';
        addingLabel.value = false;

        const nextIds = [
            ...detail.value.labels.map((label) => label.id),
            response.data.id,
        ];
        await patchIssue({ label_ids: nextIds }, 'labels');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creatingLabel.value = false;
    }
}

function onAttachmentUploaded(attachment: IssueAttachment): void {
    if (detail.value === null) {
        return;
    }

    detail.value.attachments = [attachment, ...detail.value.attachments];
}

function onAttachmentDeleted(attachmentId: number): void {
    if (detail.value === null) {
        return;
    }

    detail.value.attachments = detail.value.attachments.filter(
        (attachment) => attachment.id !== attachmentId,
    );
}

function onLinkAdded(link: IssueLink): void {
    if (detail.value === null) {
        return;
    }

    detail.value.links = [...detail.value.links, link];
}

function onLinkRemoved(linkId: number): void {
    if (detail.value === null) {
        return;
    }

    detail.value.links = detail.value.links.filter(
        (link) => link.id !== linkId,
    );
}

function openRelatedIssue(issueId: number): void {
    emit('select-issue', issueId);
}

function refreshSubtaskProgress(): void {
    if (detail.value === null) {
        return;
    }

    const total = detail.value.subtasks.length;
    const completed = detail.value.subtasks.filter(
        (subtask) => subtask.status?.category === 'done',
    ).length;

    detail.value.subtasks_count = total;
    detail.value.completed_subtasks_count = completed;

    board.syncIssue({
        id: detail.value.id,
        subtasks_count: total,
        completed_subtasks_count: completed,
    });
}

function onSubtaskCreated(subtask: BoardIssue): void {
    if (detail.value === null) {
        return;
    }

    detail.value.subtasks = [...detail.value.subtasks, subtask];
    board.addIssue(subtask);
    refreshSubtaskProgress();
}

function onSubtaskUpdated(subtask: BoardIssue): void {
    if (detail.value === null) {
        return;
    }

    detail.value.subtasks = detail.value.subtasks.map((current) =>
        current.id === subtask.id ? subtask : current,
    );
    board.syncIssue(subtask);
    refreshSubtaskProgress();
}

function onWorklogChanged(): void {
    if (detail.value !== null) {
        void load(detail.value.id);
    }
}

const availableWatchers = computed<BoardMember[]>(() => {
    const watcherIds = new Set(
        (detail.value?.watchers ?? []).map((watcher) => watcher.id),
    );

    return members.value.filter((member) => !watcherIds.has(member.user.id));
});

function canRemoveWatcher(watcherId: number): boolean {
    return (
        props.canManageSprints ||
        (auth.user !== null && auth.user.id === watcherId)
    );
}

async function toggleWatch(): Promise<void> {
    if (detail.value === null || auth.user === null || togglingWatch.value) {
        return;
    }

    togglingWatch.value = true;

    try {
        const watching = detail.value.is_watching ?? false;
        const response = watching
            ? await api.delete<{
                  data: User[];
                  meta: { watchers_count: number; is_watching: boolean };
              }>(`${issueUrl.value}/watchers/${auth.user.id}`)
            : await api.post<{
                  data: User[];
                  meta: { watchers_count: number; is_watching: boolean };
              }>(`${issueUrl.value}/watchers`);

        detail.value.watchers = response.data;
        detail.value.watchers_count = response.meta.watchers_count;
        detail.value.is_watching = response.meta.is_watching;
        board.syncIssue({
            id: detail.value.id,
            watchers_count: response.meta.watchers_count,
            is_watching: response.meta.is_watching,
        });
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        togglingWatch.value = false;
    }
}

async function addWatcher(event: Event): Promise<void> {
    const select = event.target as HTMLSelectElement;
    const raw = select.value;
    select.value = '';

    if (raw === '' || detail.value === null || togglingWatch.value) {
        return;
    }

    togglingWatch.value = true;

    try {
        const response = await api.post<{
            data: User[];
            meta: { watchers_count: number; is_watching: boolean };
        }>(`${issueUrl.value}/watchers`, { user_id: Number(raw) });

        detail.value.watchers = response.data;
        detail.value.watchers_count = response.meta.watchers_count;
        detail.value.is_watching = response.meta.is_watching;
        addingWatcher.value = false;
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        togglingWatch.value = false;
    }
}

async function removeWatcher(userId: number): Promise<void> {
    if (detail.value === null || togglingWatch.value) {
        return;
    }

    togglingWatch.value = true;

    try {
        const response = await api.delete<{
            data: User[];
            meta: { watchers_count: number; is_watching: boolean };
        }>(`${issueUrl.value}/watchers/${userId}`);

        detail.value.watchers = response.data;
        detail.value.watchers_count = response.meta.watchers_count;
        detail.value.is_watching = response.meta.is_watching;
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        togglingWatch.value = false;
    }
}

function onEstimatesUpdated(updated: IssueDetail): void {
    detail.value = updated;
    applyDetail(updated);
}

function onGitLinkAdded(link: IssueExternalLink): void {
    if (detail.value === null) {
        return;
    }

    const current = detail.value.external_links ?? [];
    detail.value.external_links = [
        link,
        ...current.filter((item) => item.id !== link.id),
    ];
    board.syncIssue({
        id: detail.value.id,
        external_links_count: detail.value.external_links.length,
    });
}

function onGitLinkUpdated(link: IssueExternalLink): void {
    if (detail.value === null) {
        return;
    }

    detail.value.external_links = (detail.value.external_links ?? []).map(
        (item) => (item.id === link.id ? link : item),
    );
}

function onGitLinkRemoved(linkId: number): void {
    if (detail.value === null) {
        return;
    }

    detail.value.external_links = (detail.value.external_links ?? []).filter(
        (item) => item.id !== linkId,
    );
    board.syncIssue({
        id: detail.value.id,
        external_links_count: detail.value.external_links.length,
    });
}

function onCustomFieldSaved(
    fieldId: number,
    value: IssueCustomFieldValue | null,
): void {
    if (detail.value === null) {
        return;
    }

    const remaining = detail.value.custom_field_values.filter(
        (current) => current.custom_field_id !== fieldId,
    );

    detail.value.custom_field_values =
        value === null ? remaining : [...remaining, value];

    void refreshDetail();
}

function onCommentPosted(comment: IssueComment): void {
    if (detail.value === null) {
        return;
    }

    detail.value.comments = [...detail.value.comments, comment];
}

function onCommentUpdated(comment: IssueComment): void {
    if (detail.value === null) {
        return;
    }

    detail.value.comments = detail.value.comments.map((current) =>
        current.id === comment.id ? comment : current,
    );
}

function onCommentDeleted(commentId: number): void {
    if (detail.value === null) {
        return;
    }

    detail.value.comments = detail.value.comments.filter(
        (current) =>
            current.id !== commentId && current.parent_id !== commentId,
    );
}

async function createSprint(): Promise<void> {
    const name = newSprintName.value.trim();

    if (name.length < 2 || creatingSprint.value) {
        return;
    }

    creatingSprint.value = true;

    try {
        const response = await api.post<{ data: Sprint }>(
            `/projects/${props.projectId}/sprints`,
            { name },
        );

        if (detail.value !== null) {
            detail.value.sprints = [...detail.value.sprints, response.data];
        }

        board.addSprint(response.data);
        newSprintName.value = '';
        addingSprint.value = false;

        await savePatch({ sprint_id: response.data.id }, 'sprint');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creatingSprint.value = false;
    }
}

async function ensureDrawerContext(): Promise<void> {
    if (
        board.project?.id === props.projectId &&
        board.statuses.length > 0 &&
        board.members.length > 0
    ) {
        return;
    }

    let workspaceId = props.workspaceId;

    if (workspaceId === undefined) {
        const projectResponse = await api.get<{ data: BoardProject }>(
            `/projects/${props.projectId}`,
        );
        workspaceId = projectResponse.data.workspace_id;
    }

    const [statusResponse, memberResponse] = await Promise.all([
        api.get<{ data: WorkflowStatus[] }>(
            `/projects/${props.projectId}/workflow-statuses`,
        ),
        api.get<Paginated<BoardMember>>(`/workspaces/${workspaceId}/members`, {
            query: { per_page: 100 },
        }),
    ]);

    localStatuses.value = statusResponse.data.sort(
        (left, right) => left.position - right.position,
    );
    localMembers.value = memberResponse.data;
}

async function load(issueId: number): Promise<void> {
    loading.value = true;
    error.value = null;
    detail.value = null;
    pending.value = {};

    try {
        const [response] = await Promise.all([
            api.get<{ data: IssueDetail }>(
                `/projects/${props.projectId}/issues/${issueId}`,
            ),
            ensureDrawerContext(),
        ]);

        if (!props.open || props.issueId !== issueId) {
            return;
        }

        detail.value = response.data;
        titleDraft.value = response.data.title;
        descriptionDraft.value = response.data.description ?? '';
        storyPointsDraft.value =
            response.data.story_points === null
                ? ''
                : String(response.data.story_points);
        startDateDraft.value = response.data.start_date ?? '';
        dueDateDraft.value = response.data.due_date ?? '';
        editingDescription.value = false;
        applyDetail(response.data);
    } catch (caught) {
        if (!props.open || props.issueId !== issueId) {
            return;
        }

        error.value = apiErrorMessage(caught);
    } finally {
        if (props.open && props.issueId === issueId) {
            loading.value = false;
        }
    }
}

watch(
    () => [props.open, props.issueId] as const,
    ([open, issueId]) => {
        if (open && issueId !== null) {
            addingSprint.value = false;
            newSprintName.value = '';
            addingLabel.value = false;
            newLabelName.value = '';
            void load(issueId);
        }
    },
    { immediate: true },
);
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="w-full gap-0 p-0 sm:max-w-2xl">
            <SheetHeader class="gap-3 border-b border-border pr-12">
                <div
                    v-if="detail !== null"
                    class="flex flex-wrap items-center gap-2"
                >
                    <span class="font-mono text-xs text-muted-foreground">
                        {{ detail.key }}
                    </span>
                    <Badge
                        variant="outline"
                        class="px-1.5 py-0 text-[10px]"
                        :class="typeClass(detail.type)"
                    >
                        {{ typeLabel(detail.type) }}
                    </Badge>
                    <Badge
                        v-if="detail.status"
                        variant="outline"
                        class="px-1.5 py-0 text-[10px]"
                        :class="categoryClass(detail.status.category)"
                    >
                        {{ detail.status.name }}
                    </Badge>
                    <Spinner v-if="isPending('title')" class="size-3.5" />
                    <div class="ml-auto flex items-center gap-1">
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 gap-1 px-2 text-xs"
                            aria-label="Open full issue page"
                            @click="openFullPage"
                        >
                            <Maximize2 class="size-3.5" />
                            <span>Full page</span>
                        </Button>
                        <Button
                            size="sm"
                            :variant="
                                detail.is_watching ? 'secondary' : 'outline'
                            "
                            class="h-7 gap-1 px-2 text-xs"
                            :disabled="togglingWatch"
                            :aria-label="
                                detail.is_watching
                                    ? 'Stop watching issue'
                                    : 'Watch issue'
                            "
                            @click="toggleWatch"
                        >
                            <Eye v-if="detail.is_watching" class="size-3.5" />
                            <EyeOff v-else class="size-3.5" />
                            <span>{{
                                detail.is_watching ? 'Watching' : 'Watch'
                            }}</span>
                            <span
                                class="rounded-full bg-background/80 px-1.5 text-[10px] font-semibold"
                            >
                                {{
                                    detail.watchers_count ??
                                    detail.watchers?.length ??
                                    0
                                }}
                            </span>
                        </Button>
                        <Button
                            v-if="canDelete && canEdit"
                            size="sm"
                            variant="ghost"
                            class="h-7 gap-1 px-2 text-xs text-destructive hover:bg-destructive/10 hover:text-destructive"
                            aria-label="Delete issue"
                            @click="deleteOpen = true"
                        >
                            <Trash2 class="size-3.5" />
                            Delete
                        </Button>
                    </div>
                </div>

                <div
                    v-if="detail !== null && !canEdit"
                    class="rounded-md border border-border bg-muted/40 px-2.5 py-1.5 text-xs text-muted-foreground"
                >
                    You have read-only <strong>Viewer</strong> access on this
                    project. You can still watch issues and react to comments.
                </div>

                <SheetTitle class="sr-only">
                    {{ detail?.key ?? 'Issue' }} details
                </SheetTitle>

                <Input
                    v-if="detail !== null"
                    v-model="titleDraft"
                    :disabled="!canEdit"
                    class="h-auto rounded-none border-0 bg-transparent px-0 py-0 text-lg font-semibold shadow-none focus-visible:ring-0"
                    maxlength="255"
                    aria-label="Issue title"
                    @blur="saveTitle"
                    @keydown="onTitleKeydown"
                />

                <Skeleton v-else class="h-7 w-2/3" />
            </SheetHeader>

            <div v-if="loading" class="flex-1 space-y-4 overflow-y-auto p-4">
                <div class="grid grid-cols-2 gap-3">
                    <Skeleton v-for="index in 6" :key="index" class="h-9" />
                </div>
                <Skeleton class="h-24" />
                <Skeleton class="h-32" />
            </div>

            <div
                v-else-if="error !== null"
                class="flex flex-1 flex-col items-center justify-center gap-3 p-8 text-center"
            >
                <p class="text-sm font-medium">Unable to load this issue</p>
                <p class="max-w-md text-sm text-muted-foreground">
                    {{ error }}
                </p>
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="issueId === null"
                    @click="issueId !== null && load(issueId)"
                >
                    <RefreshCw class="size-4" />
                    Try again
                </Button>
            </div>

            <div
                v-else-if="detail !== null"
                class="min-w-0 flex-1 space-y-6 overflow-x-hidden overflow-y-auto p-4"
            >
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <Label
                            for="issue-description"
                            class="flex items-center gap-1.5 text-xs"
                        >
                            <AlignLeft class="size-3.5 text-muted-foreground" />
                            Description
                        </Label>
                        <div class="flex items-center gap-1.5">
                            <Spinner
                                v-if="isPending('description')"
                                class="size-3.5"
                            />
                            <template v-if="editingDescription">
                                <div
                                    class="inline-flex rounded-md border border-border bg-muted/40 p-0.5 text-xs"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded px-2 py-0.5 transition"
                                        :class="
                                            descriptionTab === 'write'
                                                ? 'bg-background font-medium shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground'
                                        "
                                        @click="descriptionTab = 'write'"
                                    >
                                        <Pencil class="size-3" />
                                        Write
                                    </button>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded px-2 py-0.5 transition"
                                        :class="
                                            descriptionTab === 'preview'
                                                ? 'bg-background font-medium shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground'
                                        "
                                        @click="descriptionTab = 'preview'"
                                    >
                                        <Eye class="size-3" />
                                        Preview
                                    </button>
                                </div>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    class="h-7 px-2 text-xs"
                                    :disabled="isPending('description')"
                                    @click="cancelEditingDescription"
                                >
                                    Cancel
                                </Button>
                                <Button
                                    size="sm"
                                    class="h-7 px-2.5 text-xs"
                                    :disabled="isPending('description')"
                                    @click="saveDescription"
                                >
                                    Save
                                </Button>
                            </template>
                            <Button
                                v-else
                                size="sm"
                                variant="ghost"
                                class="h-7 gap-1 px-2 text-xs"
                                @click="startEditingDescription"
                            >
                                <Pencil class="size-3" />
                                Edit
                            </Button>
                        </div>
                    </div>

                    <template v-if="editingDescription">
                        <MentionTextarea
                            v-if="descriptionTab === 'write'"
                            id="issue-description"
                            v-model="descriptionDraft"
                            :members="members"
                            :rows="5"
                            textarea-class="w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 font-mono text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            placeholder="Describe the issue… Markdown and @mentions supported."
                            @submit="saveDescription"
                        />
                        <div
                            v-else
                            class="min-h-28 rounded-md border border-border bg-muted/20 px-3 py-2 text-sm"
                        >
                            <div
                                v-if="renderedDescriptionDraft !== ''"
                                class="space-y-2 break-words"
                                v-html="renderedDescriptionDraft"
                            />
                            <p v-else class="text-xs text-muted-foreground">
                                Nothing to preview.
                            </p>
                        </div>
                    </template>

                    <div
                        v-else
                        role="button"
                        tabindex="0"
                        class="min-h-16 cursor-pointer rounded-md border border-transparent bg-muted/25 px-3 py-2.5 text-sm transition hover:border-border"
                        @click="startEditingDescription"
                        @keydown.enter.prevent="startEditingDescription"
                    >
                        <div
                            v-if="renderedDescription !== ''"
                            class="space-y-2 break-words"
                            v-html="renderedDescription"
                        />
                        <p v-else class="text-xs text-muted-foreground">
                            Add a description… Markdown is supported.
                        </p>
                    </div>
                </div>

                <div class="grid min-w-0 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label class="flex items-center gap-1.5 text-xs">
                            <CircleDot class="size-3.5 text-muted-foreground" />
                            Status
                        </Label>
                        <Select
                            v-model="statusValue"
                            :disabled="isPending('status')"
                        >
                            <SelectTrigger class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="status in statuses"
                                    :key="status.id"
                                    :value="String(status.id)"
                                >
                                    {{ status.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label class="text-xs">Type</Label>
                        <Select
                            v-model="typeValue"
                            :disabled="
                                isPending('type') || detail.subtasks.length > 0
                            "
                        >
                            <SelectTrigger class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="issueType in ISSUE_TYPES"
                                    :key="issueType"
                                    :value="issueType"
                                >
                                    {{ typeLabel(issueType) }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="detail.subtasks.length > 0"
                            class="text-[10px] text-muted-foreground"
                        >
                            Remove sub-tasks before changing type.
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label class="text-xs">Priority</Label>
                        <Select
                            v-model="priorityValue"
                            :disabled="isPending('priority')"
                        >
                            <SelectTrigger class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="priority in ISSUE_PRIORITIES"
                                    :key="priority"
                                    :value="priority"
                                >
                                    {{ priorityLabel(priority) }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label class="flex items-center gap-1.5 text-xs">
                            <UserRound class="size-3.5 text-muted-foreground" />
                            Assignee
                        </Label>
                        <Select
                            v-model="assigneeValue"
                            :disabled="isPending('assignee')"
                        >
                            <SelectTrigger class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="unassigned">
                                    Unassigned
                                </SelectItem>
                                <SelectItem
                                    v-for="member in members"
                                    :key="member.user.id"
                                    :value="String(member.user.id)"
                                >
                                    {{ member.user.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="min-w-0 space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <Label class="flex items-center gap-1.5 text-xs">
                                <CalendarDays
                                    class="size-3.5 text-muted-foreground"
                                />
                                Sprint
                            </Label>
                            <button
                                v-if="canManageSprints"
                                type="button"
                                class="text-[11px] text-primary hover:underline"
                                @click="addingSprint = !addingSprint"
                            >
                                New sprint
                            </button>
                        </div>

                        <Select
                            v-model="sprintValue"
                            :disabled="isPending('sprint')"
                        >
                            <SelectTrigger class="w-full min-w-0">
                                <SelectValue placeholder="No sprint" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">No sprint</SelectItem>
                                <SelectItem
                                    v-for="sprint in sprints"
                                    :key="sprint.id"
                                    :value="String(sprint.id)"
                                >
                                    {{ sprint.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>

                        <form
                            v-if="addingSprint"
                            class="flex items-center gap-1.5 pt-1"
                            @submit.prevent="createSprint"
                        >
                            <Input
                                v-model="newSprintName"
                                class="h-8 flex-1"
                                maxlength="120"
                                placeholder="Sprint name"
                                aria-label="New sprint name"
                            />
                            <Button
                                type="submit"
                                size="icon-sm"
                                variant="outline"
                                :disabled="
                                    newSprintName.trim().length < 2 ||
                                    creatingSprint
                                "
                            >
                                <Spinner
                                    v-if="creatingSprint"
                                    class="size-3.5"
                                />
                                <Plus v-else class="size-4" />
                            </Button>
                        </form>
                    </div>

                    <div
                        v-if="detail.type !== 'epic'"
                        class="min-w-0 space-y-1.5"
                    >
                        <Label class="text-xs">{{ parentLabel }}</Label>
                        <Select
                            v-model="parentValue"
                            :disabled="isPending('parent')"
                        >
                            <SelectTrigger class="w-full min-w-0">
                                <SelectValue placeholder="None" />
                            </SelectTrigger>
                            <SelectContent
                                class="max-w-[calc(100vw-2rem)] sm:max-w-lg"
                            >
                                <SelectItem value="none">None</SelectItem>
                                <SelectItem
                                    v-for="option in parentOptions"
                                    :key="option.id"
                                    :value="String(option.id)"
                                >
                                    <span class="block truncate">
                                        {{ option.key }} · {{ option.title }}
                                    </span>
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="space-y-1.5">
                        <Label
                            for="drawer-story-points"
                            class="flex items-center gap-1.5 text-xs"
                        >
                            <Gauge class="size-3.5 text-muted-foreground" />
                            Story points
                        </Label>
                        <div class="flex items-center gap-1.5">
                            <Input
                                id="drawer-story-points"
                                v-model="storyPointsDraft"
                                type="number"
                                min="0"
                                max="999"
                                step="0.5"
                                placeholder="Unestimated"
                                :disabled="isPending('story_points')"
                                @blur="saveStoryPoints"
                                @keydown.enter.prevent="saveStoryPoints"
                            />
                            <Spinner
                                v-if="isPending('story_points')"
                                class="size-3.5 shrink-0"
                            />
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label
                            for="drawer-start-date"
                            class="flex items-center gap-1.5 text-xs"
                        >
                            <CalendarDays
                                class="size-3.5 text-muted-foreground"
                            />
                            Start date
                        </Label>
                        <div class="flex items-center gap-1.5">
                            <Input
                                id="drawer-start-date"
                                v-model="startDateDraft"
                                type="date"
                                :disabled="isPending('start_date')"
                                @change="saveStartDate"
                            />
                            <Spinner
                                v-if="isPending('start_date')"
                                class="size-3.5 shrink-0"
                            />
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label
                            for="drawer-due-date"
                            class="flex items-center gap-1.5 text-xs"
                        >
                            <CalendarDays
                                class="size-3.5 text-muted-foreground"
                            />
                            Due date
                        </Label>
                        <div class="flex items-center gap-1.5">
                            <Input
                                id="drawer-due-date"
                                v-model="dueDateDraft"
                                type="date"
                                :disabled="isPending('due_date')"
                                @change="saveDueDate"
                            />
                            <Spinner
                                v-if="isPending('due_date')"
                                class="size-3.5 shrink-0"
                            />
                        </div>
                    </div>
                </div>

                <IssueTimeTrackingSection
                    section-mode="estimates"
                    :project-id="projectId"
                    :issue-id="detail.id"
                    :original-estimate-minutes="
                        detail.original_estimate_minutes ?? null
                    "
                    :remaining-estimate-minutes="
                        detail.remaining_estimate_minutes ?? null
                    "
                    :logged-minutes="detail.logged_minutes ?? 0"
                    :worklogs="detail.worklogs ?? []"
                    :can-manage="canManageSprints"
                    :can-edit="canEdit"
                    @estimates-updated="onEstimatesUpdated"
                    @changed="onWorklogChanged"
                    @open-worklogs-tab="activityFeedRef?.openWorklogsTab(true)"
                />

                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <Label class="flex items-center gap-1.5 text-xs">
                            <Eye class="size-3.5 text-muted-foreground" />
                            Watchers ({{
                                detail.watchers_count ??
                                detail.watchers?.length ??
                                0
                            }})
                        </Label>
                        <button
                            v-if="availableWatchers.length > 0"
                            type="button"
                            class="text-[11px] text-primary hover:underline"
                            @click="addingWatcher = !addingWatcher"
                        >
                            + Add watcher
                        </button>
                    </div>

                    <div
                        v-if="(detail.watchers ?? []).length > 0"
                        class="flex flex-wrap gap-1.5"
                    >
                        <span
                            v-for="watcher in detail.watchers"
                            :key="watcher.id"
                            class="inline-flex items-center gap-1.5 rounded-full border border-border bg-background px-2.5 py-0.5 text-xs"
                        >
                            <span>{{ watcher.name }}</span>
                            <button
                                v-if="canRemoveWatcher(watcher.id)"
                                type="button"
                                class="rounded-full text-muted-foreground hover:text-destructive"
                                :aria-label="`Remove ${watcher.name} from watchers`"
                                :disabled="togglingWatch"
                                @click="removeWatcher(watcher.id)"
                            >
                                <X class="size-3" />
                            </button>
                        </span>
                    </div>
                    <p v-else class="text-xs text-muted-foreground">
                        No watchers yet. Click Watch to follow updates.
                    </p>

                    <select
                        v-if="addingWatcher && availableWatchers.length > 0"
                        aria-label="Add watcher"
                        class="h-8 w-full rounded-md border border-input bg-background px-2 text-xs"
                        @change="addWatcher"
                    >
                        <option value="">Select teammate to notify…</option>
                        <option
                            v-for="member in availableWatchers"
                            :key="member.user.id"
                            :value="member.user.id"
                        >
                            {{ member.user.name }}
                        </option>
                    </select>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <Label class="flex items-center gap-1.5 text-xs">
                            <Tag class="size-3.5 text-muted-foreground" />
                            Labels
                        </Label>
                        <button
                            type="button"
                            class="text-[11px] text-primary hover:underline"
                            @click="addingLabel = !addingLabel"
                        >
                            + New label
                        </button>
                    </div>

                    <div
                        v-if="detail.project_labels.length > 0"
                        class="flex flex-wrap gap-1.5"
                    >
                        <button
                            v-for="label in detail.project_labels"
                            :key="label.id"
                            type="button"
                            :disabled="isPending('labels')"
                            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium transition"
                            :class="
                                detail.labels.some(
                                    (selected) => selected.id === label.id,
                                )
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border bg-background text-muted-foreground hover:text-foreground'
                            "
                            @click="toggleLabel(label.id)"
                        >
                            <span
                                class="size-2 rounded-full"
                                :style="{ backgroundColor: label.color }"
                            />
                            {{ label.name }}
                        </button>
                    </div>
                    <p v-else class="text-xs text-muted-foreground">
                        No labels in this project yet.
                    </p>

                    <form
                        v-if="addingLabel"
                        class="flex items-center gap-1.5 pt-1"
                        @submit.prevent="createInlineLabel"
                    >
                        <input
                            v-model="newLabelColor"
                            type="color"
                            class="h-8 w-8 shrink-0 cursor-pointer rounded border border-input bg-transparent"
                            aria-label="New label color"
                        />
                        <Input
                            v-model="newLabelName"
                            class="h-8 flex-1"
                            maxlength="60"
                            placeholder="Label name"
                            aria-label="New label name"
                        />
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            class="h-8"
                            :disabled="
                                newLabelName.trim() === '' || creatingLabel
                            "
                        >
                            <Spinner v-if="creatingLabel" class="size-3.5" />
                            <Plus v-else class="size-4" />
                            Add
                        </Button>
                    </form>
                </div>

                <IssueSubtasksSection
                    v-if="canHaveSubtasks"
                    :project-id="projectId"
                    :issue-id="detail.id"
                    :subtasks="detail.subtasks"
                    :statuses="statuses"
                    @created="onSubtaskCreated"
                    @updated="onSubtaskUpdated"
                    @open-issue="openRelatedIssue"
                />

                <IssueLinksSection
                    :project-id="projectId"
                    :issue-id="detail.id"
                    :links="detail.links"
                    @added="onLinkAdded"
                    @removed="onLinkRemoved"
                    @open-issue="openRelatedIssue"
                />

                <IssueGitLinksSection
                    :project-id="projectId"
                    :issue-id="detail.id"
                    :links="detail.external_links ?? []"
                    :can-edit="canEdit"
                    @added="onGitLinkAdded"
                    @updated="onGitLinkUpdated"
                    @removed="onGitLinkRemoved"
                />

                <IssueAttachmentsSection
                    :project-id="projectId"
                    :issue-id="detail.id"
                    :attachments="detail.attachments"
                    @uploaded="onAttachmentUploaded"
                    @deleted="onAttachmentDeleted"
                />

                <IssueCustomFieldsSection
                    :project-id="projectId"
                    :issue-id="detail.id"
                    :fields="detail.custom_fields"
                    :values="detail.custom_field_values"
                    :members="members"
                    @saved="onCustomFieldSaved"
                />

                <IssueActivityFeed
                    ref="activityFeedRef"
                    :project-id="projectId"
                    :issue-id="detail.id"
                    :comments="detail.comments"
                    :activities="detail.activities"
                    :worklogs="detail.worklogs ?? []"
                    :original-estimate-minutes="
                        detail.original_estimate_minutes ?? null
                    "
                    :remaining-estimate-minutes="
                        detail.remaining_estimate_minutes ?? null
                    "
                    :logged-minutes="detail.logged_minutes ?? 0"
                    :statuses="statuses"
                    :members="members"
                    :sprints="sprints"
                    :custom-fields="detail.custom_fields"
                    :can-manage-comments="canManageSprints"
                    :can-edit="canEdit"
                    @posted="onCommentPosted"
                    @updated="onCommentUpdated"
                    @deleted="onCommentDeleted"
                    @worklog-changed="onWorklogChanged"
                    @attachment-uploaded="onAttachmentUploaded"
                    @attachment-deleted="onAttachmentDeleted"
                />
            </div>
        </SheetContent>
    </Sheet>

    <Dialog v-model:open="deleteOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Delete {{ detail?.key }}?</DialogTitle>
                <DialogDescription>
                    This permanently deletes “{{ detail?.title }}” and all of
                    its comments and activity history.
                    <template v-if="(detail?.subtasks.length ?? 0) > 0">
                        Its {{ detail?.subtasks.length }} sub-task{{
                            detail?.subtasks.length === 1 ? '' : 's'
                        }}
                        will also be deleted.
                    </template>
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="deleting"
                    @click="deleteOpen = false"
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="deleting"
                    @click="deleteIssue"
                >
                    <Spinner v-if="deleting" class="size-4" />
                    Delete issue
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
