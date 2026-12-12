<script setup lang="ts">
import { Clock, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AttachmentBadgeList from '@/components/issues/AttachmentBadgeList.vue';
import PendingFilePicker from '@/components/issues/PendingFilePicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { getInitials } from '@/composables/useInitials';
import { api, apiErrorMessage } from '@/lib/api';
import { uploadIssueAttachments } from '@/lib/attachments';
import {
    formatDuration,
    formatShortDate,
    parseDurationToMinutes,
} from '@/lib/board';
import { useAuthStore } from '@/stores/auth';
import type { IssueAttachment, IssueDetail, IssueWorklog } from '@/types/board';

const props = withDefaults(
    defineProps<{
        projectId: number;
        issueId: number;
        originalEstimateMinutes: number | null;
        remainingEstimateMinutes: number | null;
        loggedMinutes: number;
        worklogs: IssueWorklog[];
        canManage?: boolean;
        canEdit?: boolean;
        sectionMode?: 'full' | 'estimates' | 'worklogs';
    }>(),
    {
        canManage: false,
        canEdit: true,
        sectionMode: 'full',
    },
);

const emit = defineEmits<{
    'estimates-updated': [issue: IssueDetail];
    changed: [];
    'open-worklogs-tab': [];
    'attachment-uploaded': [attachment: IssueAttachment];
    'attachment-deleted': [attachmentId: number];
}>();

const auth = useAuthStore();

const originalDraft = ref('');
const remainingDraft = ref('');
const savingOriginal = ref(false);
const savingRemaining = ref(false);

const loggingOpen = ref(false);
const logStartTimeDraft = ref('09:00');
const logEndTimeDraft = ref('10:00');
const logDateDraft = ref(new Date().toISOString().slice(0, 10));
const logDescDraft = ref('');
const logFiles = ref<File[]>([]);
const submittingLog = ref(false);

function parseTimeOfDayToMinutes(value: string): number | null {
    const match = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(value.trim());

    if (!match) {
        return null;
    }

    return Number(match[1]) * 60 + Number(match[2]);
}

const calculatedLogMinutes = computed<number | null>(() => {
    const startMins = parseTimeOfDayToMinutes(logStartTimeDraft.value);
    const endMins = parseTimeOfDayToMinutes(logEndTimeDraft.value);

    if (startMins === null || endMins === null) {
        return null;
    }

    const diff = endMins - startMins;

    return diff > 0 ? diff : null;
});

const calculatedHoursAndMinutesLabel = computed<string>(() => {
    const mins = calculatedLogMinutes.value;

    if (mins === null) {
        return '';
    }

    const hours = Math.floor(mins / 60);
    const remMins = mins % 60;

    return `${hours}h ${remMins}m`;
});

const editingWorklogId = ref<number | null>(null);
const editTimeDraft = ref('');
const editDateDraft = ref('');
const editDescDraft = ref('');
const editFiles = ref<File[]>([]);
const savingEdit = ref(false);
const deletingId = ref<number | null>(null);

function openComposer(): void {
    loggingOpen.value = true;
}

defineExpose({ openComposer });

watch(
    () => [props.originalEstimateMinutes, props.remainingEstimateMinutes],
    ([original, remaining]) => {
        originalDraft.value = original === null ? '' : formatDuration(original);
        remainingDraft.value =
            remaining === null ? '' : formatDuration(remaining);
    },
    { immediate: true },
);

const effectiveRemaining = computed<number>(() => {
    if (props.remainingEstimateMinutes !== null) {
        return props.remainingEstimateMinutes;
    }

    if (props.originalEstimateMinutes !== null) {
        return Math.max(0, props.originalEstimateMinutes - props.loggedMinutes);
    }

    return 0;
});

const barDenominator = computed<number>(() =>
    Math.max(
        1,
        props.originalEstimateMinutes ?? 0,
        props.loggedMinutes + effectiveRemaining.value,
    ),
);

const loggedPercent = computed<number>(() =>
    Math.min(
        100,
        Math.round((props.loggedMinutes / barDenominator.value) * 100),
    ),
);

const remainingPercent = computed<number>(() =>
    Math.min(
        100 - loggedPercent.value,
        Math.round((effectiveRemaining.value / barDenominator.value) * 100),
    ),
);

const isOverEstimate = computed<boolean>(
    () =>
        props.originalEstimateMinutes !== null &&
        props.loggedMinutes + effectiveRemaining.value >
            props.originalEstimateMinutes,
);

function canModifyWorklog(worklog: IssueWorklog): boolean {
    return (
        props.canManage ||
        (auth.user !== null && worklog.user_id === auth.user.id)
    );
}

async function saveOriginalEstimate(): Promise<void> {
    if (savingOriginal.value) {
        return;
    }

    const trimmed = originalDraft.value.trim();
    const parsed = trimmed === '' ? null : parseDurationToMinutes(trimmed);

    if (trimmed !== '' && parsed === null) {
        originalDraft.value = formatDuration(props.originalEstimateMinutes);
        toast.error('Use a duration like 2h 30m, 1d, or 45m.');

        return;
    }

    if (parsed === props.originalEstimateMinutes) {
        originalDraft.value = formatDuration(props.originalEstimateMinutes);

        return;
    }

    savingOriginal.value = true;

    try {
        const patch: {
            original_estimate_minutes: number | null;
            remaining_estimate_minutes?: number | null;
        } = {
            original_estimate_minutes: parsed,
        };

        if (
            parsed !== null &&
            props.remainingEstimateMinutes === null &&
            props.loggedMinutes === 0
        ) {
            patch.remaining_estimate_minutes = parsed;
        }

        const response = await api.patch<{ data: IssueDetail }>(
            `/projects/${props.projectId}/issues/${props.issueId}`,
            patch,
        );
        emit('estimates-updated', response.data);
    } catch (caught) {
        originalDraft.value = formatDuration(props.originalEstimateMinutes);
        toast.error(apiErrorMessage(caught));
    } finally {
        savingOriginal.value = false;
    }
}

async function saveRemainingEstimate(): Promise<void> {
    if (savingRemaining.value) {
        return;
    }

    const trimmed = remainingDraft.value.trim();
    const parsed = trimmed === '' ? null : parseDurationToMinutes(trimmed);

    if (trimmed !== '' && parsed === null) {
        remainingDraft.value = formatDuration(props.remainingEstimateMinutes);
        toast.error('Use a duration like 2h 30m, 1d, or 45m.');

        return;
    }

    if (parsed === props.remainingEstimateMinutes) {
        remainingDraft.value = formatDuration(props.remainingEstimateMinutes);

        return;
    }

    savingRemaining.value = true;

    try {
        const response = await api.patch<{ data: IssueDetail }>(
            `/projects/${props.projectId}/issues/${props.issueId}`,
            { remaining_estimate_minutes: parsed },
        );
        emit('estimates-updated', response.data);
    } catch (caught) {
        remainingDraft.value = formatDuration(props.remainingEstimateMinutes);
        toast.error(apiErrorMessage(caught));
    } finally {
        savingRemaining.value = false;
    }
}

async function submitWorklog(): Promise<void> {
    if (submittingLog.value) {
        return;
    }

    const minutes = calculatedLogMinutes.value;

    if (minutes === null || minutes < 1) {
        toast.error('End time must be after start time.');

        return;
    }

    submittingLog.value = true;

    try {
        const response = await api.post<{ data: IssueWorklog }>(
            `/projects/${props.projectId}/issues/${props.issueId}/worklogs`,
            {
                minutes,
                logged_at: logDateDraft.value || undefined,
                description: logDescDraft.value.trim() || null,
                adjust_remaining: true,
            },
        );
        const created = response.data;

        if (logFiles.value.length > 0) {
            const uploaded = await uploadIssueAttachments(
                props.projectId,
                props.issueId,
                logFiles.value,
                { worklogId: created.id },
            );
            for (const item of uploaded) {
                emit('attachment-uploaded', item);
            }
        }

        logStartTimeDraft.value = '09:00';
        logEndTimeDraft.value = '10:00';
        logDescDraft.value = '';
        logFiles.value = [];
        loggingOpen.value = false;
        toast.success(`Logged ${formatDuration(minutes)}`);
        emit('changed');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        submittingLog.value = false;
    }
}

function startEdit(worklog: IssueWorklog): void {
    editingWorklogId.value = worklog.id;
    editTimeDraft.value = formatDuration(worklog.minutes);
    editDateDraft.value = worklog.logged_at;
    editDescDraft.value = worklog.description ?? '';
    editFiles.value = [];
}

function cancelEdit(): void {
    editingWorklogId.value = null;
    editFiles.value = [];
}

async function saveEdit(worklog: IssueWorklog): Promise<void> {
    if (savingEdit.value) {
        return;
    }

    const minutes = parseDurationToMinutes(editTimeDraft.value);

    if (minutes === null || minutes < 1) {
        toast.error('Enter a valid duration (at least 1m).');

        return;
    }

    savingEdit.value = true;

    try {
        await api.patch(
            `/projects/${props.projectId}/issues/${props.issueId}/worklogs/${worklog.id}`,
            {
                minutes,
                logged_at: editDateDraft.value,
                description: editDescDraft.value.trim() || null,
            },
        );

        if (editFiles.value.length > 0) {
            const uploaded = await uploadIssueAttachments(
                props.projectId,
                props.issueId,
                editFiles.value,
                { worklogId: worklog.id },
            );
            for (const item of uploaded) {
                emit('attachment-uploaded', item);
            }
        }

        editingWorklogId.value = null;
        editFiles.value = [];
        toast.success('Worklog updated');
        emit('changed');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        savingEdit.value = false;
    }
}

async function deleteWorklog(worklog: IssueWorklog): Promise<void> {
    if (deletingId.value !== null) {
        return;
    }

    deletingId.value = worklog.id;

    try {
        await api.delete(
            `/projects/${props.projectId}/issues/${props.issueId}/worklogs/${worklog.id}`,
        );
        toast.success('Worklog deleted');
        emit('changed');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deletingId.value = null;
    }
}
</script>

<template>
    <div
        :class="
            sectionMode === 'worklogs'
                ? 'space-y-3'
                : 'space-y-3 rounded-lg border border-border/80 bg-muted/20 p-3'
        "
    >
        <div
            v-if="sectionMode !== 'worklogs'"
            class="flex items-center justify-between gap-2"
        >
            <div class="flex items-center gap-1.5 text-xs font-medium">
                <Clock class="size-3.5 text-muted-foreground" />
                <span>Time tracking</span>
            </div>
            <Button
                v-if="canEdit"
                type="button"
                size="sm"
                variant="outline"
                class="h-7 gap-1 px-2 text-xs"
                @click="
                    sectionMode === 'estimates'
                        ? emit('open-worklogs-tab')
                        : (loggingOpen = !loggingOpen)
                "
            >
                <Plus class="size-3.5" />
                Log work
            </Button>
        </div>

        <template v-if="sectionMode !== 'worklogs'">
            <div class="space-y-1.5">
                <div
                    class="flex h-2 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    :aria-valuenow="loggedPercent"
                    aria-valuemin="0"
                    aria-valuemax="100"
                >
                    <div
                        class="h-full transition-all"
                        :class="
                            isOverEstimate ? 'bg-amber-500' : 'bg-emerald-500'
                        "
                        :style="{ width: `${loggedPercent}%` }"
                    />
                    <div
                        class="h-full bg-sky-400/70 transition-all"
                        :style="{ width: `${remainingPercent}%` }"
                    />
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-muted-foreground"
                >
                    <span>
                        Logged:
                        <strong class="text-foreground">{{
                            formatDuration(loggedMinutes) || '0m'
                        }}</strong>
                    </span>
                    <span v-if="originalEstimateMinutes !== null">
                        Est:
                        <strong class="text-foreground">{{
                            formatDuration(originalEstimateMinutes)
                        }}</strong>
                    </span>
                    <span v-if="remainingEstimateMinutes !== null">
                        Rem:
                        <strong
                            :class="
                                isOverEstimate
                                    ? 'text-amber-600 dark:text-amber-400'
                                    : 'text-foreground'
                            "
                        >
                            {{ formatDuration(remainingEstimateMinutes) }}
                        </strong>
                    </span>
                </div>
            </div>

            <div class="grid gap-2.5 sm:grid-cols-2">
                <div class="space-y-1">
                    <Label
                        for="drawer-original-estimate"
                        class="text-[11px] text-muted-foreground"
                    >
                        Original estimate (e.g. 1d 4h)
                    </Label>
                    <div class="flex items-center gap-1.5">
                        <Input
                            id="drawer-original-estimate"
                            v-model="originalDraft"
                            placeholder="e.g. 4h"
                            class="h-8 bg-background text-xs"
                            :disabled="!canEdit || savingOriginal"
                            @blur="saveOriginalEstimate"
                            @keydown.enter.prevent="saveOriginalEstimate"
                        />
                        <Spinner
                            v-if="savingOriginal"
                            class="size-3.5 shrink-0"
                        />
                    </div>
                </div>

                <div class="space-y-1">
                    <Label
                        for="drawer-remaining-estimate"
                        class="text-[11px] text-muted-foreground"
                    >
                        Remaining estimate
                    </Label>
                    <div class="flex items-center gap-1.5">
                        <Input
                            id="drawer-remaining-estimate"
                            v-model="remainingDraft"
                            placeholder="Auto or e.g. 2h"
                            class="h-8 bg-background text-xs"
                            :disabled="!canEdit || savingRemaining"
                            @blur="saveRemainingEstimate"
                            @keydown.enter.prevent="saveRemainingEstimate"
                        />
                        <Spinner
                            v-if="savingRemaining"
                            class="size-3.5 shrink-0"
                        />
                    </div>
                </div>
            </div>
        </template>

        <div
            v-if="sectionMode === 'worklogs' && canEdit"
            class="flex items-center justify-between gap-2"
        >
            <span class="text-xs text-muted-foreground">
                Total logged:
                <strong class="text-foreground">{{
                    formatDuration(loggedMinutes) || '0m'
                }}</strong>
            </span>
            <Button
                type="button"
                size="sm"
                variant="outline"
                class="h-7 gap-1 px-2.5 text-xs"
                @click="loggingOpen = !loggingOpen"
            >
                <Plus class="size-3.5" />
                Log work
            </Button>
        </div>

        <form
            v-if="sectionMode !== 'estimates' && loggingOpen && canEdit"
            class="space-y-2.5 rounded-lg border border-border bg-background p-3"
            @submit.prevent="submitWorklog"
        >
            <div class="grid gap-2 sm:grid-cols-3">
                <div class="space-y-1">
                    <Label for="worklog-date" class="text-[11px]">Date</Label>
                    <Input
                        id="worklog-date"
                        v-model="logDateDraft"
                        type="date"
                        class="h-8 text-xs"
                        required
                    />
                </div>
                <div class="space-y-1">
                    <Label for="worklog-start-time" class="text-[11px]">
                        Start time
                    </Label>
                    <Input
                        id="worklog-start-time"
                        v-model="logStartTimeDraft"
                        type="time"
                        class="h-8 text-xs"
                        required
                    />
                </div>
                <div class="space-y-1">
                    <Label for="worklog-end-time" class="text-[11px]">
                        End time
                    </Label>
                    <Input
                        id="worklog-end-time"
                        v-model="logEndTimeDraft"
                        type="time"
                        class="h-8 text-xs"
                        required
                    />
                </div>
            </div>
            <div
                class="flex items-center justify-between rounded-md border px-2.5 py-1.5 text-xs"
                :class="
                    calculatedLogMinutes !== null
                        ? 'border-[#B8A6EA] bg-[#EDE8FC]/40 text-[#3B2874]'
                        : 'border-amber-300 bg-amber-50 text-amber-800'
                "
            >
                <span>Calculated duration</span>
                <strong v-if="calculatedLogMinutes !== null" class="font-mono">
                    {{ calculatedHoursAndMinutesLabel }} ({{
                        calculatedLogMinutes
                    }}
                    min)
                </strong>
                <span v-else class="font-medium">
                    End time must be after start time
                </span>
            </div>
            <Input
                v-model="logDescDraft"
                placeholder="Work description (optional)"
                maxlength="500"
                class="h-8 text-xs"
            />
            <PendingFilePicker
                v-model="logFiles"
                :disabled="submittingLog"
                label="Attach files"
            />
            <div class="flex justify-end gap-1.5">
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    class="h-7 px-2 text-xs"
                    @click="loggingOpen = false"
                >
                    Cancel
                </Button>
                <Button
                    type="submit"
                    size="sm"
                    class="h-7 px-2.5 text-xs"
                    :disabled="submittingLog || calculatedLogMinutes === null"
                >
                    <Spinner v-if="submittingLog" class="size-3" />
                    Save log
                </Button>
            </div>
        </form>

        <div
            v-if="sectionMode !== 'estimates' && worklogs.length > 0"
            class="space-y-1.5 pt-1"
        >
            <div
                v-for="entry in worklogs"
                :key="entry.id"
                class="rounded-md border border-border/70 bg-background px-2.5 py-2 text-xs"
            >
                <template v-if="editingWorklogId === entry.id">
                    <form class="space-y-2" @submit.prevent="saveEdit(entry)">
                        <div class="grid gap-2 sm:grid-cols-2">
                            <Input
                                v-model="editTimeDraft"
                                placeholder="e.g. 1h 30m"
                                class="h-7 text-xs"
                                required
                            />
                            <Input
                                v-model="editDateDraft"
                                type="date"
                                class="h-7 text-xs"
                                required
                            />
                        </div>
                        <Input
                            v-model="editDescDraft"
                            placeholder="Description"
                            maxlength="500"
                            class="h-7 text-xs"
                        />
                        <PendingFilePicker
                            v-model="editFiles"
                            :disabled="savingEdit"
                            label="Attach files"
                        />
                        <div class="flex justify-end gap-1">
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="h-6 px-2 text-[11px]"
                                @click="cancelEdit"
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                size="sm"
                                class="h-6 px-2 text-[11px]"
                                :disabled="savingEdit"
                            >
                                Save
                            </Button>
                        </div>
                    </form>
                </template>

                <div v-else class="flex items-start justify-between gap-2">
                    <div class="min-w-0 flex-1 space-y-0.5">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span
                                class="inline-flex size-5 items-center justify-center rounded-full bg-primary/15 text-[10px] font-semibold text-primary"
                            >
                                {{ getInitials(entry.user?.name ?? 'User') }}
                            </span>
                            <span class="font-medium">
                                {{ entry.user?.name ?? 'Member' }}
                            </span>
                            <span
                                class="rounded bg-emerald-500/15 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-emerald-700 dark:text-emerald-300"
                            >
                                {{ formatDuration(entry.minutes) }}
                            </span>
                            <span class="text-[11px] text-muted-foreground">
                                {{ formatShortDate(entry.logged_at) }}
                            </span>
                        </div>
                        <p
                            v-if="entry.description"
                            class="pl-6.5 text-muted-foreground"
                        >
                            {{ entry.description }}
                        </p>
                        <div class="pl-6.5">
                            <AttachmentBadgeList
                                :project-id="projectId"
                                :issue-id="issueId"
                                :attachments="entry.attachments ?? []"
                                :can-delete="canEdit && canModifyWorklog(entry)"
                                @deleted="
                                    (attachmentId) => {
                                        emit(
                                            'attachment-deleted',
                                            attachmentId,
                                        );
                                        emit('changed');
                                    }
                                "
                            />
                        </div>
                    </div>

                    <div
                        v-if="canEdit && canModifyWorklog(entry)"
                        class="flex shrink-0 items-center gap-0.5"
                    >
                        <button
                            type="button"
                            class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                            aria-label="Edit worklog"
                            @click="startEdit(entry)"
                        >
                            <Pencil class="size-3" />
                        </button>
                        <button
                            type="button"
                            class="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                            aria-label="Delete worklog"
                            :disabled="deletingId === entry.id"
                            @click="deleteWorklog(entry)"
                        >
                            <Trash2 class="size-3" />
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <p
            v-else-if="sectionMode === 'worklogs' && worklogs.length === 0"
            class="text-xs text-muted-foreground"
        >
            No work logs recorded yet.
        </p>
    </div>
</template>
