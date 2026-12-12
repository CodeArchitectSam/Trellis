<script setup lang="ts">
import { nextTick, computed, ref } from 'vue';
import {
    Clock,
    CornerDownRight,
    History,
    MessageSquare,
    Pencil,
    Send,
    SmilePlus,
    Trash2,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import AttachmentBadgeList from '@/components/issues/AttachmentBadgeList.vue';
import IssueTimeTrackingSection from '@/components/issues/IssueTimeTrackingSection.vue';
import MentionTextarea from '@/components/issues/MentionTextarea.vue';
import PendingFilePicker from '@/components/issues/PendingFilePicker.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { getInitials } from '@/composables/useInitials';
import { api, apiErrorMessage } from '@/lib/api';
import { uploadIssueAttachments } from '@/lib/attachments';
import { formatDuration, priorityLabel, typeLabel } from '@/lib/board';
import { renderMarkdown } from '@/lib/markdown';
import { useAuthStore } from '@/stores/auth';
import type {
    BoardMember,
    CustomField,
    IssueActivity,
    IssueAttachment,
    IssueComment,
    IssuePriority,
    IssueType,
    IssueWorklog,
    Sprint,
    WorkflowStatus,
} from '@/types/board';

const props = withDefaults(
    defineProps<{
        projectId: number;
        issueId: number;
        comments: IssueComment[];
        activities: IssueActivity[];
        worklogs?: IssueWorklog[];
        originalEstimateMinutes?: number | null;
        remainingEstimateMinutes?: number | null;
        loggedMinutes?: number;
        statuses: WorkflowStatus[];
        members: BoardMember[];
        sprints: Sprint[];
        customFields?: CustomField[];
        canManageComments?: boolean;
        canEdit?: boolean;
    }>(),
    {
        worklogs: () => [],
        originalEstimateMinutes: null,
        remainingEstimateMinutes: null,
        loggedMinutes: 0,
        customFields: () => [],
        canManageComments: false,
        canEdit: true,
    },
);

const emit = defineEmits<{
    posted: [comment: IssueComment];
    updated: [comment: IssueComment];
    deleted: [commentId: number];
    'worklog-changed': [];
    'attachment-uploaded': [attachment: IssueAttachment];
    'attachment-deleted': [attachmentId: number];
}>();

const auth = useAuthStore();

type FeedItem =
    | {
          key: string;
          kind: 'comment';
          createdAt: string;
          comment: IssueComment;
      }
    | {
          key: string;
          kind: 'activity';
          createdAt: string;
          activity: IssueActivity;
      };

const REACTION_EMOJIS = ['👍', '🎉', '❤️', '👀', '🚀', '😄'] as const;

const filterTab = ref<'comments' | 'worklogs' | 'history' | 'all'>('comments');
const worklogsSectionRef = ref<InstanceType<
    typeof IssueTimeTrackingSection
> | null>(null);
const sectionRootRef = ref<HTMLElement | null>(null);
const commentDraft = ref('');
const commentFiles = ref<File[]>([]);
const posting = ref(false);
const editingCommentId = ref<number | null>(null);
const editBody = ref('');
const savingCommentId = ref<number | null>(null);
const deletingCommentId = ref<number | null>(null);
const replyingToId = ref<number | null>(null);
const replyDraft = ref('');
const replyFiles = ref<File[]>([]);
const postingReply = ref(false);
const reactionPickerId = ref<number | null>(null);
const reactingKey = ref<string | null>(null);

async function openWorklogsTab(openComposer = true): Promise<void> {
    filterTab.value = 'worklogs';
    await nextTick();
    if (openComposer) {
        worklogsSectionRef.value?.openComposer();
    }
    sectionRootRef.value?.scrollIntoView({
        behavior: 'smooth',
        block: 'nearest',
    });
}

defineExpose({ openWorklogsTab });

const topLevelComments = computed<IssueComment[]>(() =>
    props.comments.filter((comment) => comment.parent_id === null),
);

const repliesByParent = computed<Map<number, IssueComment[]>>(() => {
    const map = new Map<number, IssueComment[]>();

    for (const comment of props.comments) {
        if (comment.parent_id === null) {
            continue;
        }

        const existing = map.get(comment.parent_id) ?? [];
        existing.push(comment);
        map.set(comment.parent_id, existing);
    }

    for (const list of map.values()) {
        list.sort((left, right) =>
            (left.created_at ?? '').localeCompare(right.created_at ?? ''),
        );
    }

    return map;
});

const feed = computed<FeedItem[]>(() => {
    const commentItems: FeedItem[] =
        filterTab.value === 'history'
            ? []
            : topLevelComments.value.map((comment) => ({
                  key: `comment-${comment.id}`,
                  kind: 'comment' as const,
                  createdAt: comment.created_at ?? '',
                  comment,
              }));

    const activityItems: FeedItem[] =
        filterTab.value === 'comments'
            ? []
            : props.activities.map((activity) => ({
                  key: `activity-${activity.id}`,
                  kind: 'activity' as const,
                  createdAt: activity.created_at ?? '',
                  activity,
              }));

    return [...commentItems, ...activityItems].sort((left, right) =>
        right.createdAt.localeCompare(left.createdAt),
    );
});

function formatTime(value: string | null): string {
    if (value === null || value === '') {
        return '';
    }

    return new Date(value).toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function memberName(id: string | null): string {
    if (id === null) {
        return 'Unassigned';
    }

    return (
        props.members.find((member) => String(member.user.id) === id)?.user
            .name ?? `User #${id}`
    );
}

function statusName(id: string | null): string {
    if (id === null) {
        return 'No status';
    }

    return (
        props.statuses.find((status) => String(status.id) === id)?.name ??
        `Status #${id}`
    );
}

function sprintName(id: string | null): string {
    if (id === null) {
        return 'No sprint';
    }

    return (
        props.sprints.find((sprint) => String(sprint.id) === id)?.name ??
        `Sprint #${id}`
    );
}

function customFieldFor(
    field: IssueActivity['field'],
): CustomField | undefined {
    if (!field.startsWith('cf:')) {
        return undefined;
    }

    const id = Number(field.slice(3));

    return props.customFields.find((item) => item.id === id);
}

function truncateText(value: string, maxLength = 80): string {
    const collapsed = value.replace(/\s+/g, ' ').trim();

    if (collapsed.length <= maxLength) {
        return collapsed;
    }

    return `${collapsed.slice(0, maxLength - 1)}…`;
}

function formatValue(
    field: IssueActivity['field'],
    value: string | null,
): string {
    if (field.startsWith('cf:')) {
        if (value === null) {
            return 'None';
        }

        if (customFieldFor(field)?.field_type === 'user') {
            return memberName(value);
        }

        return truncateText(value, 80);
    }

    switch (field as Exclude<IssueActivity['field'], `cf:${number}`>) {
        case 'title':
            return value === null ? 'None' : `"${truncateText(value, 80)}"`;
        case 'description':
            return value === null ? 'None' : `"${truncateText(value, 80)}"`;
        case 'type':
            return value === null ? 'None' : typeLabel(value as IssueType);
        case 'parent_id':
            return value === null ? 'None' : `Issue #${value}`;
        case 'status_id':
            return statusName(value);
        case 'assignee_id':
            return memberName(value);
        case 'priority':
            return value === null
                ? 'No priority'
                : priorityLabel(value as IssuePriority);
        case 'sprint_id':
            return sprintName(value);
        case 'story_points':
            return value === null ? 'No estimate' : `${value} pts`;
        case 'start_date':
            return value ?? 'No start date';
        case 'due_date':
            return value ?? 'No due date';
        case 'original_estimate_minutes':
            return value === null ? 'None' : formatDuration(Number(value));
        case 'remaining_estimate_minutes':
            return value === null ? 'None' : formatDuration(Number(value));
        case 'labels':
            return value ?? 'None';
    }
}

function activityText(activity: IssueActivity): string {
    const labels: Record<
        Exclude<IssueActivity['field'], `cf:${number}`>,
        string
    > = {
        title: 'title',
        description: 'description',
        type: 'type',
        parent_id: 'parent',
        status_id: 'status',
        assignee_id: 'assignee',
        priority: 'priority',
        sprint_id: 'sprint',
        story_points: 'story points',
        start_date: 'start date',
        due_date: 'due date',
        original_estimate_minutes: 'original estimate',
        remaining_estimate_minutes: 'remaining estimate',
        labels: 'labels',
    };
    const label = activity.field.startsWith('cf:')
        ? (customFieldFor(activity.field)?.name ?? 'custom field')
        : labels[
              activity.field as Exclude<IssueActivity['field'], `cf:${number}`>
          ];
    const next = formatValue(activity.field, activity.new_value);

    if (activity.old_value === null) {
        return `set ${label} to ${next}`;
    }

    if (activity.new_value === null) {
        return `cleared ${label}`;
    }

    return `changed ${label} from ${formatValue(
        activity.field,
        activity.old_value,
    )} to ${next}`;
}

function canEditComment(comment: IssueComment): boolean {
    return auth.user !== null && comment.user?.id === auth.user.id;
}

function canDeleteComment(comment: IssueComment): boolean {
    return canEditComment(comment) || props.canManageComments;
}

function startEditComment(comment: IssueComment): void {
    editingCommentId.value = comment.id;
    editBody.value = comment.body;
}

function cancelEditComment(): void {
    editingCommentId.value = null;
    editBody.value = '';
}

async function saveComment(comment: IssueComment): Promise<void> {
    const body = editBody.value.trim();

    if (body === '' || savingCommentId.value !== null) {
        return;
    }

    savingCommentId.value = comment.id;

    try {
        const response = await api.patch<{ data: IssueComment }>(
            `/projects/${props.projectId}/issues/${props.issueId}/comments/${comment.id}`,
            { body },
        );
        emit('updated', response.data);
        cancelEditComment();
        toast.success('Comment updated');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        savingCommentId.value = null;
    }
}

async function deleteComment(comment: IssueComment): Promise<void> {
    if (deletingCommentId.value !== null) {
        return;
    }

    deletingCommentId.value = comment.id;

    try {
        await api.delete(
            `/projects/${props.projectId}/issues/${props.issueId}/comments/${comment.id}`,
        );
        emit('deleted', comment.id);
        toast.success('Comment deleted');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deletingCommentId.value = null;
    }
}

async function submitComment(): Promise<void> {
    const body = commentDraft.value.trim();

    if (body === '' || posting.value) {
        return;
    }

    posting.value = true;

    try {
        const response = await api.post<{ data: IssueComment }>(
            `/projects/${props.projectId}/issues/${props.issueId}/comments`,
            { body },
        );
        const created: IssueComment = {
            ...response.data,
            attachments: response.data.attachments ?? [],
        };

        if (commentFiles.value.length > 0) {
            const uploaded = await uploadIssueAttachments(
                props.projectId,
                props.issueId,
                commentFiles.value,
                { commentId: created.id },
            );
            created.attachments = [...(created.attachments ?? []), ...uploaded];
            for (const item of uploaded) {
                emit('attachment-uploaded', item);
            }
        }

        commentDraft.value = '';
        commentFiles.value = [];
        emit('posted', created);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        posting.value = false;
    }
}

function startReply(commentId: number): void {
    replyingToId.value = commentId;
    replyDraft.value = '';
    replyFiles.value = [];
}

function cancelReply(): void {
    replyingToId.value = null;
    replyDraft.value = '';
    replyFiles.value = [];
}

async function submitReply(parentId: number): Promise<void> {
    const body = replyDraft.value.trim();

    if (body === '' || postingReply.value) {
        return;
    }

    postingReply.value = true;

    try {
        const response = await api.post<{ data: IssueComment }>(
            `/projects/${props.projectId}/issues/${props.issueId}/comments`,
            { body, parent_id: parentId },
        );
        const created: IssueComment = {
            ...response.data,
            attachments: response.data.attachments ?? [],
        };

        if (replyFiles.value.length > 0) {
            const uploaded = await uploadIssueAttachments(
                props.projectId,
                props.issueId,
                replyFiles.value,
                { commentId: created.id },
            );
            created.attachments = [...(created.attachments ?? []), ...uploaded];
            for (const item of uploaded) {
                emit('attachment-uploaded', item);
            }
        }

        cancelReply();
        emit('posted', created);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        postingReply.value = false;
    }
}

async function toggleReaction(
    comment: IssueComment,
    emoji: string,
): Promise<void> {
    const key = `${comment.id}-${emoji}`;

    if (reactingKey.value === key) {
        return;
    }

    reactingKey.value = key;
    reactionPickerId.value = null;

    try {
        const response = await api.post<{ data: IssueComment }>(
            `/projects/${props.projectId}/issues/${props.issueId}/comments/${comment.id}/reactions`,
            { emoji },
        );
        emit('updated', response.data);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        reactingKey.value = null;
    }
}
</script>

<template>
    <section ref="sectionRootRef" class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="flex items-center gap-1.5 text-sm font-semibold">
                <MessageSquare class="size-4 text-muted-foreground" />
                Activity &amp; Work Logs
            </h3>

            <div
                class="inline-flex flex-wrap items-center rounded-lg border border-border bg-muted/40 p-0.5 text-xs"
                role="tablist"
                aria-label="Issue activity tabs"
            >
                <button
                    type="button"
                    role="tab"
                    :aria-selected="filterTab === 'comments'"
                    class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 font-medium transition"
                    :class="
                        filterTab === 'comments'
                            ? 'bg-background text-foreground shadow-2xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="filterTab = 'comments'"
                >
                    <MessageSquare class="size-3" />
                    Comments ({{ comments.length }})
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="filterTab === 'worklogs'"
                    class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 font-medium transition"
                    :class="
                        filterTab === 'worklogs'
                            ? 'bg-background text-foreground shadow-2xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="filterTab = 'worklogs'"
                >
                    <Clock class="size-3" />
                    Work Logs ({{ worklogs.length }})
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="filterTab === 'history'"
                    class="rounded-md px-2.5 py-1 font-medium transition"
                    :class="
                        filterTab === 'history'
                            ? 'bg-background text-foreground shadow-2xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="filterTab = 'history'"
                >
                    History ({{ activities.length }})
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="filterTab === 'all'"
                    class="rounded-md px-2.5 py-1 font-medium transition"
                    :class="
                        filterTab === 'all'
                            ? 'bg-background text-foreground shadow-2xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="filterTab = 'all'"
                >
                    All
                </button>
            </div>
        </div>

        <IssueTimeTrackingSection
            v-if="filterTab === 'worklogs'"
            ref="worklogsSectionRef"
            section-mode="worklogs"
            :project-id="projectId"
            :issue-id="issueId"
            :original-estimate-minutes="originalEstimateMinutes"
            :remaining-estimate-minutes="remainingEstimateMinutes"
            :logged-minutes="loggedMinutes"
            :worklogs="worklogs"
            :can-manage="canManageComments"
            :can-edit="canEdit"
            @changed="emit('worklog-changed')"
            @attachment-uploaded="(att) => emit('attachment-uploaded', att)"
            @attachment-deleted="(id) => emit('attachment-deleted', id)"
        />

        <template v-else>
            <ol v-if="feed.length > 0" class="space-y-3">
                <li
                    v-for="item in feed"
                    :key="item.key"
                    class="flex gap-2.5 text-sm"
                >
                    <template v-if="item.kind === 'comment'">
                        <div
                            class="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[10px] font-semibold text-primary"
                        >
                            {{ getInitials(item.comment.user?.name) }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-semibold">
                                    {{ item.comment.user?.name ?? 'Unknown' }}
                                </span>
                                <span class="text-[11px] text-muted-foreground">
                                    {{ formatTime(item.comment.created_at) }}
                                </span>
                                <MessageSquare
                                    class="size-3 text-muted-foreground"
                                />
                                <div
                                    v-if="editingCommentId !== item.comment.id"
                                    class="ml-auto flex items-center gap-1"
                                >
                                    <button
                                        v-if="canEditComment(item.comment)"
                                        type="button"
                                        class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                        aria-label="Edit comment"
                                        @click="startEditComment(item.comment)"
                                    >
                                        <Pencil class="size-3" />
                                    </button>
                                    <button
                                        v-if="canDeleteComment(item.comment)"
                                        type="button"
                                        class="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                        :disabled="
                                            deletingCommentId ===
                                            item.comment.id
                                        "
                                        aria-label="Delete comment"
                                        @click="deleteComment(item.comment)"
                                    >
                                        <Spinner
                                            v-if="
                                                deletingCommentId ===
                                                item.comment.id
                                            "
                                            class="size-3"
                                        />
                                        <Trash2 v-else class="size-3" />
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="editingCommentId === item.comment.id"
                                class="mt-1.5 space-y-2 rounded-lg border border-border p-2"
                            >
                                <MentionTextarea
                                    v-model="editBody"
                                    :members="members"
                                    :rows="2"
                                    textarea-class="w-full resize-y bg-transparent px-1 py-1 text-sm outline-none"
                                    aria-label="Edit comment"
                                    @submit="saveComment(item.comment)"
                                />
                                <div class="flex justify-end gap-1.5">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        class="h-7 px-2 text-xs"
                                        :disabled="
                                            savingCommentId === item.comment.id
                                        "
                                        @click="cancelEditComment"
                                    >
                                        Cancel
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        class="h-7 px-2.5 text-xs"
                                        :disabled="
                                            editBody.trim() === '' ||
                                            savingCommentId === item.comment.id
                                        "
                                        @click="saveComment(item.comment)"
                                    >
                                        <Spinner
                                            v-if="
                                                savingCommentId ===
                                                item.comment.id
                                            "
                                            class="size-3"
                                        />
                                        Save
                                    </Button>
                                </div>
                            </div>

                            <div
                                v-else
                                class="mt-1 space-y-2 text-sm break-words text-muted-foreground"
                                v-html="renderMarkdown(item.comment.body)"
                            />

                            <AttachmentBadgeList
                                :project-id="projectId"
                                :issue-id="issueId"
                                :attachments="item.comment.attachments ?? []"
                                :can-delete="
                                    canEdit && canDeleteComment(item.comment)
                                "
                                @deleted="
                                    (attachmentId) => {
                                        item.comment.attachments = (
                                            item.comment.attachments ?? []
                                        ).filter((a) => a.id !== attachmentId);
                                        emit(
                                            'attachment-deleted',
                                            attachmentId,
                                        );
                                    }
                                "
                            />

                            <div
                                class="mt-2 flex flex-wrap items-center gap-1.5"
                            >
                                <button
                                    v-for="reaction in item.comment.reactions ??
                                    []"
                                    :key="reaction.emoji"
                                    type="button"
                                    :title="reaction.users.join(', ')"
                                    class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium transition"
                                    :class="
                                        reaction.reacted
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : 'border-border bg-muted/40 text-muted-foreground hover:text-foreground'
                                    "
                                    @click="
                                        toggleReaction(
                                            item.comment,
                                            reaction.emoji,
                                        )
                                    "
                                >
                                    <span>{{ reaction.emoji }}</span>
                                    <span>{{ reaction.count }}</span>
                                </button>

                                <div class="relative">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-full border border-transparent px-1.5 py-0.5 text-[11px] text-muted-foreground hover:border-border hover:bg-muted/50 hover:text-foreground"
                                        aria-label="Add reaction"
                                        @click="
                                            reactionPickerId =
                                                reactionPickerId ===
                                                item.comment.id
                                                    ? null
                                                    : item.comment.id
                                        "
                                    >
                                        <SmilePlus class="size-3.5" />
                                    </button>
                                    <div
                                        v-if="
                                            reactionPickerId === item.comment.id
                                        "
                                        class="absolute bottom-full left-0 z-20 mb-1 flex items-center gap-0.5 rounded-lg border border-border bg-popover p-1 shadow-md"
                                    >
                                        <button
                                            v-for="emoji in REACTION_EMOJIS"
                                            :key="emoji"
                                            type="button"
                                            class="rounded p-1 text-sm hover:bg-muted"
                                            @click="
                                                toggleReaction(
                                                    item.comment,
                                                    emoji,
                                                )
                                            "
                                        >
                                            {{ emoji }}
                                        </button>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] text-muted-foreground hover:bg-muted hover:text-foreground"
                                    @click="startReply(item.comment.id)"
                                >
                                    <CornerDownRight class="size-3" />
                                    Reply
                                </button>
                            </div>

                            <div
                                v-if="
                                    (repliesByParent.get(item.comment.id) ?? [])
                                        .length > 0 ||
                                    replyingToId === item.comment.id
                                "
                                class="mt-2.5 space-y-2.5 border-l-2 border-border pl-3"
                            >
                                <div
                                    v-for="reply in repliesByParent.get(
                                        item.comment.id,
                                    ) ?? []"
                                    :key="reply.id"
                                    class="flex gap-2"
                                >
                                    <div
                                        class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[9px] font-semibold text-primary"
                                    >
                                        {{ getInitials(reply.user?.name) }}
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs font-semibold">
                                                {{
                                                    reply.user?.name ??
                                                    'Unknown'
                                                }}
                                            </span>
                                            <span
                                                class="text-[11px] text-muted-foreground"
                                            >
                                                {{
                                                    formatTime(reply.created_at)
                                                }}
                                            </span>
                                            <div
                                                v-if="
                                                    editingCommentId !==
                                                    reply.id
                                                "
                                                class="ml-auto flex items-center gap-1"
                                            >
                                                <button
                                                    v-if="canEditComment(reply)"
                                                    type="button"
                                                    class="rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                                    aria-label="Edit reply"
                                                    @click="
                                                        startEditComment(reply)
                                                    "
                                                >
                                                    <Pencil class="size-3" />
                                                </button>
                                                <button
                                                    v-if="
                                                        canDeleteComment(reply)
                                                    "
                                                    type="button"
                                                    class="rounded p-0.5 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                    :disabled="
                                                        deletingCommentId ===
                                                        reply.id
                                                    "
                                                    aria-label="Delete reply"
                                                    @click="
                                                        deleteComment(reply)
                                                    "
                                                >
                                                    <Spinner
                                                        v-if="
                                                            deletingCommentId ===
                                                            reply.id
                                                        "
                                                        class="size-3"
                                                    />
                                                    <Trash2
                                                        v-else
                                                        class="size-3"
                                                    />
                                                </button>
                                            </div>
                                        </div>

                                        <div
                                            v-if="editingCommentId === reply.id"
                                            class="mt-1 space-y-1.5 rounded-lg border border-border p-2"
                                        >
                                            <MentionTextarea
                                                v-model="editBody"
                                                :members="members"
                                                :rows="2"
                                                textarea-class="w-full resize-y bg-transparent px-1 py-1 text-xs outline-none"
                                                aria-label="Edit reply"
                                                @submit="saveComment(reply)"
                                            />
                                            <div class="flex justify-end gap-1">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    class="h-6 px-2 text-xs"
                                                    @click="cancelEditComment"
                                                >
                                                    Cancel
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    class="h-6 px-2 text-xs"
                                                    :disabled="
                                                        editBody.trim() ===
                                                            '' ||
                                                        savingCommentId ===
                                                            reply.id
                                                    "
                                                    @click="saveComment(reply)"
                                                >
                                                    Save
                                                </Button>
                                            </div>
                                        </div>

                                        <div
                                            v-else
                                            class="mt-0.5 space-y-1.5 text-xs break-words text-muted-foreground"
                                            v-html="renderMarkdown(reply.body)"
                                        />

                                        <AttachmentBadgeList
                                            :project-id="projectId"
                                            :issue-id="issueId"
                                            :attachments="
                                                reply.attachments ?? []
                                            "
                                            :can-delete="
                                                canEdit &&
                                                canDeleteComment(reply)
                                            "
                                            @deleted="
                                                (attachmentId) => {
                                                    reply.attachments = (
                                                        reply.attachments ?? []
                                                    ).filter(
                                                        (a) =>
                                                            a.id !==
                                                            attachmentId,
                                                    );
                                                    emit(
                                                        'attachment-deleted',
                                                        attachmentId,
                                                    );
                                                }
                                            "
                                        />

                                        <div
                                            class="mt-1.5 flex flex-wrap items-center gap-1"
                                        >
                                            <button
                                                v-for="reaction in reply.reactions ??
                                                []"
                                                :key="reaction.emoji"
                                                type="button"
                                                :title="
                                                    reaction.users.join(', ')
                                                "
                                                class="inline-flex items-center gap-1 rounded-full border px-1.5 py-0 text-[10px] font-medium transition"
                                                :class="
                                                    reaction.reacted
                                                        ? 'border-primary bg-primary/10 text-primary'
                                                        : 'border-border bg-muted/40 text-muted-foreground hover:text-foreground'
                                                "
                                                @click="
                                                    toggleReaction(
                                                        reply,
                                                        reaction.emoji,
                                                    )
                                                "
                                            >
                                                <span>{{
                                                    reaction.emoji
                                                }}</span>
                                                <span>{{
                                                    reaction.count
                                                }}</span>
                                            </button>
                                            <div class="relative">
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center rounded-full px-1 py-0.5 text-[10px] text-muted-foreground hover:bg-muted hover:text-foreground"
                                                    aria-label="Add reaction to reply"
                                                    @click="
                                                        reactionPickerId =
                                                            reactionPickerId ===
                                                            reply.id
                                                                ? null
                                                                : reply.id
                                                    "
                                                >
                                                    <SmilePlus class="size-3" />
                                                </button>
                                                <div
                                                    v-if="
                                                        reactionPickerId ===
                                                        reply.id
                                                    "
                                                    class="absolute bottom-full left-0 z-20 mb-1 flex items-center gap-0.5 rounded-lg border border-border bg-popover p-1 shadow-md"
                                                >
                                                    <button
                                                        v-for="emoji in REACTION_EMOJIS"
                                                        :key="emoji"
                                                        type="button"
                                                        class="rounded p-1 text-sm hover:bg-muted"
                                                        @click="
                                                            toggleReaction(
                                                                reply,
                                                                emoji,
                                                            )
                                                        "
                                                    >
                                                        {{ emoji }}
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div
                                    v-if="
                                        replyingToId === item.comment.id &&
                                        canEdit
                                    "
                                    class="space-y-2 rounded-lg border border-border p-2"
                                >
                                    <MentionTextarea
                                        v-model="replyDraft"
                                        :members="members"
                                        :rows="2"
                                        textarea-class="w-full resize-y bg-transparent px-1 py-1 text-xs outline-none placeholder:text-muted-foreground"
                                        placeholder="Write a reply… Use @ to mention"
                                        aria-label="Write a reply"
                                        @submit="submitReply(item.comment.id)"
                                    />
                                    <PendingFilePicker
                                        v-model="replyFiles"
                                        :disabled="postingReply"
                                        label="Attach"
                                    />
                                    <div class="flex justify-end gap-1.5 pt-1">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            class="h-6 px-2 text-xs"
                                            @click="cancelReply"
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            class="h-6 px-2 text-xs"
                                            :disabled="
                                                replyDraft.trim() === '' ||
                                                postingReply
                                            "
                                            @click="
                                                submitReply(item.comment.id)
                                            "
                                        >
                                            <Spinner
                                                v-if="postingReply"
                                                class="size-3"
                                            />
                                            Reply
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <template v-else>
                        <div
                            class="flex size-7 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground"
                        >
                            <History class="size-3.5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-muted-foreground">
                                <span class="font-semibold text-foreground">
                                    {{ item.activity.user?.name ?? 'Someone' }}
                                </span>
                                {{ activityText(item.activity) }}
                            </p>
                            <span class="text-[11px] text-muted-foreground">
                                {{ formatTime(item.activity.created_at) }}
                            </span>
                        </div>
                    </template>
                </li>
            </ol>

            <p v-else class="text-xs text-muted-foreground">
                {{
                    filterTab === 'comments'
                        ? 'No comments yet.'
                        : filterTab === 'history'
                          ? 'No history recorded yet.'
                          : 'No comments or activity yet.'
                }}
            </p>

            <div
                v-if="canEdit && filterTab !== 'history'"
                class="space-y-2 rounded-lg border border-border p-2.5"
            >
                <MentionTextarea
                    v-model="commentDraft"
                    :members="members"
                    :rows="2"
                    textarea-class="w-full resize-y bg-transparent px-1 py-1 text-sm outline-none placeholder:text-muted-foreground"
                    placeholder="Add a comment… Use @ to mention a teammate"
                    aria-label="Add a comment"
                    @submit="submitComment"
                />
                <PendingFilePicker
                    v-model="commentFiles"
                    :disabled="posting"
                    label="Attach files"
                />
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] text-muted-foreground">
                        Ctrl + Enter to send · Type @ to mention
                    </span>
                    <Button
                        size="sm"
                        :disabled="commentDraft.trim() === '' || posting"
                        @click="submitComment"
                    >
                        <Spinner v-if="posting" class="size-3.5" />
                        <Send v-else class="size-3.5" />
                        Comment
                    </Button>
                </div>
            </div>
        </template>
    </section>
</template>
