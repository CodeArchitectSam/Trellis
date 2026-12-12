<script setup lang="ts">
import {
    AlignLeft,
    ArrowLeft,
    CalendarDays,
    Check,
    CheckCircle2,
    CircleDot,
    Copy,
    Eye,
    EyeOff,
    Gauge,
    Layers,
    Pencil,
    Plus,
    RefreshCw,
    Tag,
    Trash2,
    UserRound,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { toast } from 'vue-sonner';
import IssueActivityFeed from '@/components/issues/IssueActivityFeed.vue';
import IssueAttachmentsSection from '@/components/issues/IssueAttachmentsSection.vue';
import IssueCustomFieldsSection from '@/components/issues/IssueCustomFieldsSection.vue';
import IssueGitLinksSection from '@/components/issues/IssueGitLinksSection.vue';
import IssueLinksSection from '@/components/issues/IssueLinksSection.vue';
import IssueSubtasksSection from '@/components/issues/IssueSubtasksSection.vue';
import IssueTimeTrackingSection from '@/components/issues/IssueTimeTrackingSection.vue';
import MentionTextarea from '@/components/issues/MentionTextarea.vue';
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import {
    ISSUE_PRIORITIES,
    ISSUE_TYPES,
    categoryClass,
    priorityDotClass,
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

const NONE = '__none__';

const props = withDefaults(
    defineProps<{
        project: BoardProject;
        canManageSprints?: boolean;
        canEdit?: boolean;
    }>(),
    {
        canManageSprints: false,
        canEdit: true,
    },
);

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const board = useBoardStore();

const issueId = computed<number>(() => Number(route.params.issueId));

const activityFeedRef = ref<InstanceType<typeof IssueActivityFeed> | null>(
    null,
);
const detail = ref<IssueDetail | null>(null);
const statuses = ref<WorkflowStatus[]>([]);
const members = ref<BoardMember[]>([]);
const candidateParents = ref<BoardIssue[]>([]);
const loading = ref(true);
const error = ref<string | null>(null);
const pending = ref<Record<string, boolean>>({});

const titleDraft = ref('');
const descriptionDraft = ref('');
const storyPointsDraft = ref('');
const startDateDraft = ref('');
const dueDateDraft = ref('');
const editingDescription = ref(false);
const descriptionTab = ref<'write' | 'preview'>('write');

const addingSprint = ref(false);
const newSprintName = ref('');
const creatingSprint = ref(false);
const addingLabel = ref(false);
const newLabelName = ref('');
const newLabelColor = ref('#6366f1');
const creatingLabel = ref(false);

const newChildTitle = ref('');
const newChildType = ref<'task' | 'story' | 'bug'>('task');
const creatingChild = ref(false);

const deleteOpen = ref(false);
const deleting = ref(false);
const togglingWatch = ref(false);
const addingWatcher = ref(false);
const copied = ref(false);

const canHaveSubtasks = computed<boolean>(() =>
    ['story', 'task', 'bug'].includes(detail.value?.type ?? ''),
);

const isEpic = computed<boolean>(() => detail.value?.type === 'epic');

const completedEpicChildren = computed<number>(
    () =>
        (detail.value?.subtasks ?? []).filter(
            (child) => child.status?.category === 'done',
        ).length,
);

const epicProgressPercent = computed<number>(() => {
    const total = detail.value?.subtasks.length ?? 0;

    return total === 0
        ? 0
        : Math.round((completedEpicChildren.value / total) * 100);
});

const canDelete = computed<boolean>(
    () => detail.value !== null && props.canManageSprints,
);

const sprints = computed<Sprint[]>(() => detail.value?.sprints ?? []);

const parentOptions = computed<BoardIssue[]>(() => {
    if (detail.value === null) {
        return [];
    }

    if (detail.value.type === 'subtask') {
        return candidateParents.value.filter(
            (issue) =>
                issue.id !== detail.value?.id &&
                ['story', 'task', 'bug'].includes(issue.type),
        );
    }

    if (['story', 'task', 'bug'].includes(detail.value.type)) {
        return candidateParents.value.filter(
            (issue) => issue.id !== detail.value?.id && issue.type === 'epic',
        );
    }

    return [];
});

const availableWatchers = computed<BoardMember[]>(() => {
    const watcherIds = new Set(
        (detail.value?.watchers ?? []).map((user) => user.id),
    );

    return members.value.filter((member) => !watcherIds.has(member.user.id));
});

const renderedDescription = computed<string>(() =>
    renderMarkdown(detail.value?.description ?? ''),
);

const renderedDescriptionDraft = computed<string>(() =>
    renderMarkdown(descriptionDraft.value),
);

const descriptionDirty = computed<boolean>(
    () => descriptionDraft.value !== (detail.value?.description ?? ''),
);

function isPending(field: string): boolean {
    return pending.value[field] === true;
}

function setPending(field: string, active: boolean): void {
    if (active) {
        pending.value = { ...pending.value, [field]: true };
    } else {
        const next = { ...pending.value };
        delete next[field];
        pending.value = next;
    }
}

function goBack(): void {
    if (window.history.length > 1) {
        router.back();
    } else {
        void router.push(`/projects/${props.project.id}/board`);
    }
}

function navigateToIssue(targetIssueId: number): void {
    void router.push(`/projects/${props.project.id}/issues/${targetIssueId}`);
}

async function copyLink(): Promise<void> {
    if (detail.value === null) {
        return;
    }

    const url = `${window.location.origin}/projects/${props.project.id}/issues/${detail.value.id}`;
    try {
        await navigator.clipboard.writeText(url);
        copied.value = true;
        toast.success(`Copied ${detail.value.key} link`);
        window.setTimeout(() => {
            copied.value = false;
        }, 1800);
    } catch {
        toast.error('Unable to copy link');
    }
}

function syncDrafts(issue: IssueDetail): void {
    detail.value = issue;
    titleDraft.value = issue.title;
    descriptionDraft.value = issue.description ?? '';
    storyPointsDraft.value =
        issue.story_points === null ? '' : String(issue.story_points);
    startDateDraft.value = issue.start_date ?? '';
    dueDateDraft.value = issue.due_date ?? '';
}

async function load(id: number): Promise<void> {
    if (!Number.isInteger(id) || id <= 0) {
        error.value = 'Invalid issue ID.';
        loading.value = false;

        return;
    }

    loading.value = true;
    error.value = null;

    try {
        const [issueRes, statusRes, memberRes, issuesRes] = await Promise.all([
            api.get<{ data: IssueDetail }>(
                `/projects/${props.project.id}/issues/${id}`,
            ),
            api.get<{ data: WorkflowStatus[] }>(
                `/projects/${props.project.id}/workflow-statuses`,
            ),
            api.get<Paginated<BoardMember>>(
                `/workspaces/${props.project.workspace_id}/members`,
                { query: { per_page: 100 } },
            ),
            api.get<Paginated<BoardIssue>>(
                `/projects/${props.project.id}/issues`,
                { query: { per_page: 100 } },
            ),
        ]);

        statuses.value = statusRes.data.sort(
            (left, right) => left.position - right.position,
        );
        members.value = memberRes.data;
        candidateParents.value = issuesRes.data;
        syncDrafts(issueRes.data);
        editingDescription.value = false;
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}

async function refreshDetail(): Promise<void> {
    if (detail.value === null) {
        return;
    }

    try {
        const res = await api.get<{ data: IssueDetail }>(
            `/projects/${props.project.id}/issues/${detail.value.id}`,
        );
        syncDrafts(res.data);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    }
}

async function savePatch(
    payload: Record<string, unknown>,
    field: string,
): Promise<boolean> {
    if (detail.value === null || !props.canEdit || isPending(field)) {
        return false;
    }

    setPending(field, true);

    try {
        const res = await api.patch<{ data: IssueDetail }>(
            `/projects/${props.project.id}/issues/${detail.value.id}`,
            payload,
        );
        syncDrafts(res.data);
        if (board.project?.id === props.project.id) {
            board.syncIssue(res.data);
        }

        return true;
    } catch (caught) {
        toast.error(apiErrorMessage(caught));

        return false;
    } finally {
        setPending(field, false);
    }
}

const statusValue = computed<string>({
    get: () => String(detail.value?.status_id ?? ''),
    set: (value) => {
        const nextId = Number(value);
        if (
            Number.isFinite(nextId) &&
            detail.value !== null &&
            nextId !== detail.value.status_id
        ) {
            void savePatch({ status_id: nextId }, 'status');
        }
    },
});

const typeValue = computed<string>({
    get: () => detail.value?.type ?? 'task',
    set: (value) => {
        if (detail.value !== null && value !== detail.value.type) {
            void savePatch(
                {
                    type: value,
                    ...(value === 'epic' ? { parent_id: null } : {}),
                },
                'type',
            );
        }
    },
});

const priorityValue = computed<string>({
    get: () => detail.value?.priority ?? 'medium',
    set: (value) => {
        if (detail.value !== null && value !== detail.value.priority) {
            void savePatch({ priority: value }, 'priority');
        }
    },
});

const assigneeValue = computed<string>({
    get: () =>
        detail.value?.assignee_id === null ||
        detail.value?.assignee_id === undefined
            ? NONE
            : String(detail.value.assignee_id),
    set: (value) => {
        if (detail.value === null) {
            return;
        }
        const nextId = value === NONE ? null : Number(value);
        if (nextId !== detail.value.assignee_id) {
            void savePatch({ assignee_id: nextId }, 'assignee');
        }
    },
});

const sprintValue = computed<string>({
    get: () =>
        detail.value?.sprint_id === null ||
        detail.value?.sprint_id === undefined
            ? NONE
            : String(detail.value.sprint_id),
    set: (value) => {
        if (detail.value === null) {
            return;
        }
        const nextId = value === NONE ? null : Number(value);
        if (nextId !== detail.value.sprint_id) {
            void savePatch({ sprint_id: nextId }, 'sprint');
        }
    },
});

const parentValue = computed<string>({
    get: () =>
        detail.value?.parent_id === null ||
        detail.value?.parent_id === undefined
            ? NONE
            : String(detail.value.parent_id),
    set: (value) => {
        if (detail.value === null) {
            return;
        }
        const nextId = value === NONE ? null : Number(value);
        if (nextId !== detail.value.parent_id) {
            void savePatch({ parent_id: nextId }, 'parent');
        }
    },
});

async function saveTitle(): Promise<void> {
    if (detail.value === null || !props.canEdit) {
        return;
    }

    const trimmed = titleDraft.value.trim();
    if (trimmed.length < 2 || trimmed === detail.value.title) {
        titleDraft.value = detail.value.title;

        return;
    }

    await savePatch({ title: trimmed }, 'title');
}

function saveDescription(): void {
    if (detail.value === null || !props.canEdit) {
        return;
    }

    const trimmed = descriptionDraft.value.trim();
    const next = trimmed === '' ? null : trimmed;

    if (next === detail.value.description) {
        editingDescription.value = false;

        return;
    }

    void savePatch({ description: next }, 'description').then((ok) => {
        if (ok) {
            editingDescription.value = false;
        }
    });
}

function saveStoryPoints(): void {
    if (detail.value === null || !props.canEdit) {
        return;
    }

    const trimmed = storyPointsDraft.value.trim();
    const next = trimmed === '' ? null : Number(trimmed);
    if (next !== null && (!Number.isFinite(next) || next < 0)) {
        storyPointsDraft.value =
            detail.value.story_points === null
                ? ''
                : String(detail.value.story_points);

        return;
    }

    if (next !== detail.value.story_points) {
        void savePatch({ story_points: next }, 'story_points');
    }
}

function saveStartDate(): void {
    if (detail.value === null || !props.canEdit) {
        return;
    }

    const next = startDateDraft.value || null;
    if (next !== detail.value.start_date) {
        void savePatch({ start_date: next }, 'start_date');
    }
}

function saveDueDate(): void {
    if (detail.value === null || !props.canEdit) {
        return;
    }

    const next = dueDateDraft.value || null;
    if (next !== detail.value.due_date) {
        void savePatch({ due_date: next }, 'due_date');
    }
}

function hasLabel(labelId: number): boolean {
    return (detail.value?.labels ?? []).some((label) => label.id === labelId);
}

async function toggleLabel(label: IssueLabel): Promise<void> {
    if (detail.value === null || !props.canEdit || isPending('labels')) {
        return;
    }

    const currentIds = (detail.value.labels ?? []).map((item) => item.id);
    const nextIds = currentIds.includes(label.id)
        ? currentIds.filter((id) => id !== label.id)
        : [...currentIds, label.id];

    await savePatch({ label_ids: nextIds }, 'labels');
}

async function createInlineLabel(): Promise<void> {
    const name = newLabelName.value.trim();
    if (name === '' || creatingLabel.value || detail.value === null) {
        return;
    }

    creatingLabel.value = true;
    try {
        const res = await api.post<{ data: IssueLabel }>(
            `/projects/${props.project.id}/labels`,
            { name, color: newLabelColor.value },
        );
        detail.value.project_labels = [
            ...detail.value.project_labels,
            res.data,
        ];
        newLabelName.value = '';
        addingLabel.value = false;
        await toggleLabel(res.data);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creatingLabel.value = false;
    }
}

async function createSprint(): Promise<void> {
    const name = newSprintName.value.trim();
    if (name.length < 2 || creatingSprint.value || detail.value === null) {
        return;
    }

    creatingSprint.value = true;
    try {
        const res = await api.post<{ data: Sprint }>(
            `/projects/${props.project.id}/sprints`,
            { name },
        );
        detail.value.sprints = [...detail.value.sprints, res.data];
        newSprintName.value = '';
        addingSprint.value = false;
        await savePatch({ sprint_id: res.data.id }, 'sprint');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creatingSprint.value = false;
    }
}

async function createEpicChild(): Promise<void> {
    if (detail.value === null || creatingChild.value) {
        return;
    }
    const title = newChildTitle.value.trim();
    if (title.length < 2) {
        return;
    }

    creatingChild.value = true;
    try {
        const res = await api.post<{ data: BoardIssue }>(
            `/projects/${props.project.id}/issues`,
            {
                title,
                type: newChildType.value,
                parent_id: detail.value.id,
            },
        );
        newChildTitle.value = '';
        detail.value.subtasks = [...detail.value.subtasks, res.data];
        toast.success(`${res.data.key} created`);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creatingChild.value = false;
    }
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
              }>(
                  `/projects/${props.project.id}/issues/${detail.value.id}/watchers/${auth.user.id}`,
              )
            : await api.post<{
                  data: User[];
                  meta: { watchers_count: number; is_watching: boolean };
              }>(
                  `/projects/${props.project.id}/issues/${detail.value.id}/watchers`,
              );

        detail.value.watchers = response.data;
        detail.value.watchers_count = response.meta.watchers_count;
        detail.value.is_watching = response.meta.is_watching;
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
        }>(`/projects/${props.project.id}/issues/${detail.value.id}/watchers`, {
            user_id: Number(raw),
        });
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
        }>(
            `/projects/${props.project.id}/issues/${detail.value.id}/watchers/${userId}`,
        );
        detail.value.watchers = response.data;
        detail.value.watchers_count = response.meta.watchers_count;
        detail.value.is_watching = response.meta.is_watching;
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        togglingWatch.value = false;
    }
}

async function confirmDelete(): Promise<void> {
    if (detail.value === null || deleting.value) {
        return;
    }

    deleting.value = true;
    try {
        await api.delete(
            `/projects/${props.project.id}/issues/${detail.value.id}`,
        );
        toast.success(`${detail.value.key} deleted`);
        deleteOpen.value = false;
        void router.push(`/projects/${props.project.id}/board`);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deleting.value = false;
    }
}

function onAttachmentUploaded(attachment: IssueAttachment): void {
    if (detail.value === null) {
        return;
    }
    if (!detail.value.attachments.some((a) => a.id === attachment.id)) {
        detail.value.attachments = [attachment, ...detail.value.attachments];
    }
    if (attachment.comment_id != null) {
        detail.value.comments = detail.value.comments.map((comment) =>
            comment.id === attachment.comment_id
                ? {
                      ...comment,
                      attachments: [
                          ...(comment.attachments ?? []).filter(
                              (a) => a.id !== attachment.id,
                          ),
                          attachment,
                      ],
                  }
                : comment,
        );
    }
}

function onAttachmentDeleted(attachmentId: number): void {
    if (detail.value === null) {
        return;
    }
    detail.value.attachments = detail.value.attachments.filter(
        (a) => a.id !== attachmentId,
    );
    detail.value.comments = detail.value.comments.map((comment) => ({
        ...comment,
        attachments: (comment.attachments ?? []).filter(
            (a) => a.id !== attachmentId,
        ),
    }));
}

function onCommentPosted(comment: IssueComment): void {
    if (detail.value !== null) {
        detail.value.comments = [...detail.value.comments, comment];
    }
}

function onCommentUpdated(comment: IssueComment): void {
    if (detail.value !== null) {
        detail.value.comments = detail.value.comments.map((c) =>
            c.id === comment.id ? comment : c,
        );
    }
}

function onCommentDeleted(commentId: number): void {
    if (detail.value !== null) {
        detail.value.comments = detail.value.comments.filter(
            (c) => c.id !== commentId && c.parent_id !== commentId,
        );
    }
}

function onSubtaskCreated(subtask: BoardIssue): void {
    if (detail.value !== null) {
        detail.value.subtasks = [...detail.value.subtasks, subtask];
    }
}

function onSubtaskUpdated(subtask: BoardIssue): void {
    if (detail.value !== null) {
        detail.value.subtasks = detail.value.subtasks.map((s) =>
            s.id === subtask.id ? subtask : s,
        );
    }
}

function onLinkAdded(link: IssueLink): void {
    if (detail.value !== null) {
        detail.value.links = [...detail.value.links, link];
    }
}

function onLinkRemoved(linkId: number): void {
    if (detail.value !== null) {
        detail.value.links = detail.value.links.filter((l) => l.id !== linkId);
    }
}

function onGitLinkAdded(link: IssueExternalLink): void {
    if (detail.value !== null) {
        detail.value.external_links = [
            link,
            ...(detail.value.external_links ?? []),
        ];
    }
}

function onGitLinkUpdated(link: IssueExternalLink): void {
    if (detail.value !== null) {
        detail.value.external_links = (detail.value.external_links ?? []).map(
            (item) => (item.id === link.id ? link : item),
        );
    }
}

function onGitLinkRemoved(linkId: number): void {
    if (detail.value !== null) {
        detail.value.external_links = (
            detail.value.external_links ?? []
        ).filter((item) => item.id !== linkId);
    }
}

function onCustomFieldSaved(
    fieldId: number,
    value: IssueCustomFieldValue | null,
): void {
    if (detail.value === null) {
        return;
    }
    const rest = detail.value.custom_field_values.filter(
        (v) => v.custom_field_id !== fieldId,
    );
    detail.value.custom_field_values = value === null ? rest : [...rest, value];
    void refreshDetail();
}

watch(
    () => [props.project.id, issueId.value] as const,
    ([, id]) => {
        void load(id);
    },
    { immediate: true },
);
</script>

<template>
    <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-5 p-4 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    class="h-8 gap-1 px-2.5 text-xs"
                    @click="goBack"
                >
                    <ArrowLeft class="size-3.5" />
                    Back
                </Button>

                <template v-if="detail !== null">
                    <template v-if="detail.parent">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-md border border-border bg-muted/40 px-2 py-0.5 text-xs hover:border-[#B8A6EA] hover:bg-[#EDE8FC]/50"
                            @click="navigateToIssue(detail.parent.id)"
                        >
                            <span class="font-mono text-[#5B4699]">{{
                                detail.parent.key
                            }}</span>
                            <span class="max-w-[180px] truncate">{{
                                detail.parent.title
                            }}</span>
                        </button>
                        <span class="text-xs text-muted-foreground">/</span>
                    </template>

                    <span
                        class="font-mono text-xs font-semibold text-[#5B4699]"
                    >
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
                </template>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <ProjectNav
                    :project-id="project.id"
                    active="board"
                    :can-manage="canManageSprints"
                />

                <template v-if="detail !== null">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-8 gap-1 px-2.5 text-xs"
                        @click="copyLink"
                    >
                        <Check
                            v-if="copied"
                            class="size-3.5 text-emerald-600"
                        />
                        <Copy v-else class="size-3.5" />
                        Copy link
                    </Button>

                    <Button
                        type="button"
                        size="sm"
                        :variant="detail.is_watching ? 'secondary' : 'outline'"
                        class="h-8 gap-1 px-2.5 text-xs"
                        :disabled="togglingWatch"
                        @click="toggleWatch"
                    >
                        <Eye v-if="detail.is_watching" class="size-3.5" />
                        <EyeOff v-else class="size-3.5" />
                        {{ detail.is_watching ? 'Watching' : 'Watch' }} ({{
                            detail.watchers_count ?? detail.watchers.length
                        }})
                    </Button>

                    <Button
                        v-if="canDelete"
                        type="button"
                        size="sm"
                        variant="ghost"
                        class="h-8 gap-1 px-2.5 text-xs text-destructive hover:bg-destructive/10 hover:text-destructive"
                        @click="deleteOpen = true"
                    >
                        <Trash2 class="size-3.5" />
                        Delete
                    </Button>
                </template>
            </div>
        </div>

        <div
            v-if="detail !== null && !canEdit"
            class="rounded-xl border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground"
        >
            You have read-only <strong>Viewer</strong> access on this project.
            You can watch issues and react to comments.
        </div>

        <div
            v-if="loading"
            class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]"
        >
            <div class="space-y-4">
                <Skeleton class="h-10 w-3/4" />
                <Skeleton class="h-36 w-full" />
                <Skeleton class="h-48 w-full" />
            </div>
            <div class="space-y-4">
                <Skeleton class="h-72 w-full" />
                <Skeleton class="h-40 w-full" />
            </div>
        </div>

        <div
            v-else-if="error !== null"
            class="flex flex-1 flex-col items-center justify-center gap-3 rounded-2xl border border-dashed border-border p-10 text-center"
        >
            <p class="text-sm font-medium">Unable to load this issue</p>
            <p class="max-w-md text-sm text-muted-foreground">{{ error }}</p>
            <Button size="sm" variant="outline" @click="load(issueId)">
                <RefreshCw class="size-4" />
                Try again
            </Button>
        </div>

        <div
            v-else-if="detail !== null"
            class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_350px]"
        >
            <div class="min-w-0 space-y-6">
                <div
                    class="space-y-4 rounded-2xl border border-border bg-card p-5"
                >
                    <div class="flex items-center gap-2">
                        <Input
                            v-model="titleDraft"
                            :disabled="!canEdit"
                            maxlength="255"
                            class="h-auto border-0 bg-transparent px-0 py-0 text-xl font-semibold shadow-none focus-visible:ring-0"
                            aria-label="Issue title"
                            @blur="saveTitle"
                            @keydown.enter.prevent="saveTitle"
                        />
                        <Spinner
                            v-if="isPending('title')"
                            class="size-4 shrink-0"
                        />
                    </div>

                    <div class="space-y-2 border-t border-border pt-4">
                        <div class="flex items-center justify-between gap-2">
                            <Label class="flex items-center gap-1.5 text-xs">
                                <AlignLeft
                                    class="size-3.5 text-muted-foreground"
                                />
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
                                                    ? 'bg-background font-medium shadow-2xs'
                                                    : 'text-muted-foreground'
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
                                                    ? 'bg-background font-medium shadow-2xs'
                                                    : 'text-muted-foreground'
                                            "
                                            @click="descriptionTab = 'preview'"
                                        >
                                            <Eye class="size-3" />
                                            Preview
                                        </button>
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        class="h-7 px-2 text-xs"
                                        @click="
                                            descriptionDraft =
                                                detail.description ?? '';
                                            editingDescription = false;
                                        "
                                    >
                                        Cancel
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        class="h-7 px-2.5 text-xs"
                                        :disabled="!descriptionDirty"
                                        @click="saveDescription"
                                    >
                                        Save
                                    </Button>
                                </template>
                                <Button
                                    v-else-if="canEdit"
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    class="h-7 gap-1 px-2 text-xs"
                                    @click="
                                        descriptionDraft =
                                            detail.description ?? '';
                                        descriptionTab = 'write';
                                        editingDescription = true;
                                    "
                                >
                                    <Pencil class="size-3" />
                                    Edit
                                </Button>
                            </div>
                        </div>

                        <template v-if="editingDescription">
                            <MentionTextarea
                                v-if="descriptionTab === 'write'"
                                v-model="descriptionDraft"
                                :members="members"
                                :rows="6"
                                textarea-class="w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 font-mono text-sm outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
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
                            class="min-h-16 rounded-md border border-transparent bg-muted/20 px-3 py-2.5 text-sm"
                            :class="
                                canEdit
                                    ? 'cursor-pointer hover:border-border'
                                    : ''
                            "
                            @click="
                                canEdit &&
                                ((descriptionDraft = detail.description ?? ''),
                                (descriptionTab = 'write'),
                                (editingDescription = true))
                            "
                        >
                            <div
                                v-if="renderedDescription !== ''"
                                class="space-y-2 break-words"
                                v-html="renderedDescription"
                            />
                            <p v-else class="text-xs text-muted-foreground">
                                No description yet.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-border bg-card p-5">
                    <IssueAttachmentsSection
                        :project-id="project.id"
                        :issue-id="detail.id"
                        :attachments="detail.attachments"
                        @uploaded="onAttachmentUploaded"
                        @deleted="onAttachmentDeleted"
                    />
                </div>

                <section
                    v-if="isEpic"
                    class="space-y-3 rounded-2xl border border-border bg-card p-5"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div
                            class="flex items-center gap-2 text-sm font-semibold"
                        >
                            <Layers class="size-4 text-[#5B4699]" />
                            Child issues ({{ completedEpicChildren }}/{{
                                detail.subtasks.length
                            }}
                            done)
                        </div>
                        <span class="text-xs text-muted-foreground">
                            {{ epicProgressPercent }}% complete
                        </span>
                    </div>

                    <div class="h-2 overflow-hidden rounded-full bg-muted">
                        <div
                            class="h-full rounded-full bg-[#5B4699] transition-all"
                            :style="{ width: `${epicProgressPercent}%` }"
                        />
                    </div>

                    <ul
                        v-if="detail.subtasks.length > 0"
                        class="divide-y divide-border rounded-lg border border-border"
                    >
                        <li v-for="child in detail.subtasks" :key="child.id">
                            <button
                                type="button"
                                class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs transition hover:bg-muted/40"
                                @click="navigateToIssue(child.id)"
                            >
                                <CheckCircle2
                                    v-if="child.status?.category === 'done'"
                                    class="size-3.5 shrink-0 text-emerald-600"
                                />
                                <span
                                    v-else
                                    class="size-2 shrink-0 rounded-full"
                                    :class="priorityDotClass(child.priority)"
                                />
                                <span
                                    class="shrink-0 font-mono font-semibold text-[#5B4699]"
                                >
                                    {{ child.key }}
                                </span>
                                <Badge
                                    variant="outline"
                                    class="shrink-0 px-1 py-0 text-[10px]"
                                    :class="typeClass(child.type)"
                                >
                                    {{ typeLabel(child.type) }}
                                </Badge>
                                <span
                                    class="min-w-0 flex-1 truncate font-medium"
                                >
                                    {{ child.title }}
                                </span>
                                <Badge
                                    v-if="child.status"
                                    variant="outline"
                                    class="shrink-0 px-1.5 py-0 text-[10px]"
                                    :class="
                                        categoryClass(child.status.category)
                                    "
                                >
                                    {{ child.status.name }}
                                </Badge>
                            </button>
                        </li>
                    </ul>
                    <p v-else class="text-xs text-muted-foreground">
                        No stories, tasks, or bugs linked to this epic yet.
                    </p>

                    <form
                        v-if="canEdit"
                        class="flex flex-wrap items-center gap-2 pt-1"
                        @submit.prevent="createEpicChild"
                    >
                        <select
                            v-model="newChildType"
                            class="h-8 rounded-md border border-input bg-background px-2 text-xs"
                        >
                            <option value="task">Task</option>
                            <option value="story">Story</option>
                            <option value="bug">Bug</option>
                        </select>
                        <Input
                            v-model="newChildTitle"
                            placeholder="Add child story, task, or bug…"
                            class="h-8 min-w-[200px] flex-1 text-xs"
                        />
                        <Button
                            type="submit"
                            size="sm"
                            class="h-8 gap-1 text-xs"
                            :disabled="
                                creatingChild || newChildTitle.trim().length < 2
                            "
                        >
                            <Spinner v-if="creatingChild" class="size-3" />
                            <Plus v-else class="size-3.5" />
                            Add child
                        </Button>
                    </form>
                </section>

                <div
                    v-if="canHaveSubtasks"
                    class="rounded-2xl border border-border bg-card p-5"
                >
                    <IssueSubtasksSection
                        :project-id="project.id"
                        :issue-id="detail.id"
                        :subtasks="detail.subtasks"
                        :statuses="statuses"
                        @created="onSubtaskCreated"
                        @updated="onSubtaskUpdated"
                        @open-issue="navigateToIssue"
                    />
                </div>

                <div class="rounded-2xl border border-border bg-card p-5">
                    <IssueLinksSection
                        :project-id="project.id"
                        :issue-id="detail.id"
                        :links="detail.links"
                        @added="onLinkAdded"
                        @removed="onLinkRemoved"
                        @open-issue="navigateToIssue"
                    />
                </div>

                <div class="rounded-2xl border border-border bg-card p-5">
                    <IssueGitLinksSection
                        :project-id="project.id"
                        :issue-id="detail.id"
                        :links="detail.external_links ?? []"
                        :can-edit="canEdit"
                        @added="onGitLinkAdded"
                        @updated="onGitLinkUpdated"
                        @removed="onGitLinkRemoved"
                    />
                </div>

                <div class="rounded-2xl border border-border bg-card p-5">
                    <IssueActivityFeed
                        ref="activityFeedRef"
                        :project-id="project.id"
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
                        @worklog-changed="refreshDetail"
                        @attachment-uploaded="onAttachmentUploaded"
                        @attachment-deleted="onAttachmentDeleted"
                    />
                </div>
            </div>

            <aside class="space-y-4">
                <section
                    class="space-y-3 rounded-2xl border border-border bg-card p-4"
                >
                    <h2
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Details
                    </h2>

                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
                        <div class="space-y-1">
                            <Label class="flex items-center gap-1.5 text-xs">
                                <CircleDot
                                    class="size-3.5 text-muted-foreground"
                                />
                                Status
                            </Label>
                            <Select
                                v-model="statusValue"
                                :disabled="!canEdit || isPending('status')"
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

                        <div class="space-y-1">
                            <Label class="text-xs">Type</Label>
                            <Select
                                v-model="typeValue"
                                :disabled="
                                    !canEdit ||
                                    isPending('type') ||
                                    detail.subtasks.length > 0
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
                        </div>

                        <div class="space-y-1">
                            <Label class="text-xs">Priority</Label>
                            <Select
                                v-model="priorityValue"
                                :disabled="!canEdit || isPending('priority')"
                            >
                                <SelectTrigger class="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="prio in ISSUE_PRIORITIES"
                                        :key="prio"
                                        :value="prio"
                                    >
                                        {{ priorityLabel(prio) }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="space-y-1">
                            <Label class="flex items-center gap-1.5 text-xs">
                                <UserRound
                                    class="size-3.5 text-muted-foreground"
                                />
                                Assignee
                            </Label>
                            <Select
                                v-model="assigneeValue"
                                :disabled="!canEdit || isPending('assignee')"
                            >
                                <SelectTrigger class="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem :value="NONE">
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

                        <div class="space-y-1">
                            <div class="flex items-center justify-between">
                                <Label class="text-xs">Sprint</Label>
                                <button
                                    v-if="canManageSprints"
                                    type="button"
                                    class="text-[11px] text-primary hover:underline"
                                    @click="addingSprint = !addingSprint"
                                >
                                    + New sprint
                                </button>
                            </div>
                            <Select
                                v-model="sprintValue"
                                :disabled="!canEdit || isPending('sprint')"
                            >
                                <SelectTrigger class="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem :value="NONE"
                                        >Backlog</SelectItem
                                    >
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
                                    placeholder="Sprint name"
                                    class="h-8 flex-1 text-xs"
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="outline"
                                    class="h-8 text-xs"
                                    :disabled="
                                        creatingSprint ||
                                        newSprintName.trim().length < 2
                                    "
                                >
                                    Create
                                </Button>
                            </form>
                        </div>

                        <div
                            v-if="detail.type !== 'epic'"
                            class="min-w-0 space-y-1"
                        >
                            <Label class="text-xs">
                                {{
                                    detail.type === 'subtask'
                                        ? 'Parent issue'
                                        : 'Parent epic'
                                }}
                            </Label>
                            <Select
                                v-model="parentValue"
                                :disabled="!canEdit || isPending('parent')"
                            >
                                <SelectTrigger class="w-full min-w-0">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent
                                    class="max-w-[calc(100vw-2rem)] sm:max-w-lg"
                                >
                                    <SelectItem
                                        v-if="detail.type !== 'subtask'"
                                        :value="NONE"
                                    >
                                        None
                                    </SelectItem>
                                    <SelectItem
                                        v-for="opt in parentOptions"
                                        :key="opt.id"
                                        :value="String(opt.id)"
                                    >
                                        <span class="block truncate">
                                            {{ opt.key }} · {{ opt.title }}
                                        </span>
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="space-y-1">
                            <Label class="flex items-center gap-1.5 text-xs">
                                <Gauge class="size-3.5 text-muted-foreground" />
                                Story points
                            </Label>
                            <Input
                                v-model="storyPointsDraft"
                                type="number"
                                min="0"
                                max="999"
                                step="0.5"
                                :disabled="
                                    !canEdit || isPending('story_points')
                                "
                                @blur="saveStoryPoints"
                                @keydown.enter.prevent="saveStoryPoints"
                            />
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div class="space-y-1">
                                <Label class="flex items-center gap-1 text-xs">
                                    <CalendarDays
                                        class="size-3 text-muted-foreground"
                                    />
                                    Start date
                                </Label>
                                <Input
                                    v-model="startDateDraft"
                                    type="date"
                                    :disabled="
                                        !canEdit || isPending('start_date')
                                    "
                                    @change="saveStartDate"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label class="flex items-center gap-1 text-xs">
                                    <CalendarDays
                                        class="size-3 text-muted-foreground"
                                    />
                                    Due date
                                </Label>
                                <Input
                                    v-model="dueDateDraft"
                                    type="date"
                                    :disabled="
                                        !canEdit || isPending('due_date')
                                    "
                                    @change="saveDueDate"
                                />
                            </div>
                        </div>
                    </div>
                </section>

                <IssueTimeTrackingSection
                    section-mode="estimates"
                    :project-id="project.id"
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
                    @estimates-updated="syncDrafts"
                    @changed="refreshDetail"
                    @open-worklogs-tab="activityFeedRef?.openWorklogsTab(true)"
                />

                <section
                    class="space-y-2 rounded-2xl border border-border bg-card p-4"
                >
                    <div class="flex items-center justify-between gap-2">
                        <Label class="flex items-center gap-1.5 text-xs">
                            <Eye class="size-3.5 text-muted-foreground" />
                            Watchers ({{ detail.watchers.length }})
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
                        v-if="detail.watchers.length > 0"
                        class="flex flex-wrap gap-1.5"
                    >
                        <span
                            v-for="watcher in detail.watchers"
                            :key="watcher.id"
                            class="inline-flex items-center gap-1 rounded-full border border-border bg-background px-2 py-0.5 text-xs"
                        >
                            {{ watcher.name }}
                            <button
                                v-if="
                                    canManageSprints ||
                                    watcher.id === auth.user?.id
                                "
                                type="button"
                                class="text-muted-foreground hover:text-destructive"
                                @click="removeWatcher(watcher.id)"
                            >
                                <X class="size-3" />
                            </button>
                        </span>
                    </div>
                    <select
                        v-if="addingWatcher && availableWatchers.length > 0"
                        class="h-8 w-full rounded-md border border-input bg-background px-2 text-xs"
                        @change="addWatcher"
                    >
                        <option value="">Select teammate…</option>
                        <option
                            v-for="m in availableWatchers"
                            :key="m.user.id"
                            :value="m.user.id"
                        >
                            {{ m.user.name }}
                        </option>
                    </select>
                </section>

                <section
                    class="space-y-2 rounded-2xl border border-border bg-card p-4"
                >
                    <div class="flex items-center justify-between gap-2">
                        <Label class="flex items-center gap-1.5 text-xs">
                            <Tag class="size-3.5 text-muted-foreground" />
                            Labels
                        </Label>
                        <button
                            v-if="canEdit"
                            type="button"
                            class="text-[11px] text-primary hover:underline"
                            @click="addingLabel = !addingLabel"
                        >
                            + New label
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="label in detail.project_labels"
                            :key="label.id"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs transition"
                            :class="
                                hasLabel(label.id)
                                    ? 'border-[#5B4699] bg-[#EDE8FC] font-medium text-[#3B2874]'
                                    : 'border-border bg-background text-muted-foreground hover:text-foreground'
                            "
                            :disabled="!canEdit"
                            @click="toggleLabel(label)"
                        >
                            <span
                                class="size-2 rounded-full"
                                :style="{ backgroundColor: label.color }"
                            />
                            {{ label.name }}
                        </button>
                    </div>

                    <form
                        v-if="addingLabel && canEdit"
                        class="flex items-center gap-1.5 pt-1"
                        @submit.prevent="createInlineLabel"
                    >
                        <input
                            v-model="newLabelColor"
                            type="color"
                            class="h-8 w-8 shrink-0 cursor-pointer rounded border border-input"
                        />
                        <Input
                            v-model="newLabelName"
                            placeholder="Label name"
                            class="h-8 flex-1 text-xs"
                        />
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            class="h-8 text-xs"
                            :disabled="
                                creatingLabel || newLabelName.trim() === ''
                            "
                        >
                            Add
                        </Button>
                    </form>
                </section>

                <div
                    v-if="detail.custom_fields.length > 0"
                    class="rounded-2xl border border-border bg-card p-4"
                >
                    <IssueCustomFieldsSection
                        :project-id="project.id"
                        :issue-id="detail.id"
                        :fields="detail.custom_fields"
                        :values="detail.custom_field_values"
                        :members="members"
                        @saved="onCustomFieldSaved"
                    />
                </div>

                <section
                    class="space-y-1 rounded-2xl border border-border bg-card p-4 text-xs text-muted-foreground"
                >
                    <p>
                        Reporter:
                        <strong class="text-foreground">{{
                            detail.reporter?.name ?? 'Unknown'
                        }}</strong>
                    </p>
                    <p v-if="detail.created_at">
                        Created:
                        {{ new Date(detail.created_at).toLocaleString() }}
                    </p>
                    <p v-if="detail.updated_at">
                        Updated:
                        {{ new Date(detail.updated_at).toLocaleString() }}
                    </p>
                </section>
            </aside>
        </div>
    </div>

    <Dialog v-model:open="deleteOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Delete {{ detail?.key }}?</DialogTitle>
                <DialogDescription>
                    This permanently deletes this issue and any subtasks,
                    comments, work logs, and attachments attached to it.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    @click="deleteOpen = false"
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="deleting"
                    @click="confirmDelete"
                >
                    <Spinner v-if="deleting" class="size-4" />
                    Delete issue
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
