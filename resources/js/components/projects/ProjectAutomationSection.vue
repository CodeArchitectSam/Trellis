<script setup lang="ts">
import { Plus, Trash2, Zap } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import type {
    AutomationRule,
    AutomationTrigger,
    BoardMember,
    WorkflowStatus,
} from '@/types/board';

const props = defineProps<{
    projectId: number;
    canManage: boolean;
    statuses: WorkflowStatus[];
    members: BoardMember[];
}>();

const rules = ref<AutomationRule[]>([]);
const loading = ref(false);
const creating = ref(false);
const togglingId = ref<number | null>(null);
const deletingId = ref<number | null>(null);

const form = ref<{
    name: string;
    trigger: AutomationTrigger;
    actionType:
        | 'parent_done'
        | 'parent_in_progress'
        | 'move_to_status'
        | 'assign_user';
    targetStatusId: string;
    assignUserId: string;
}>({
    name: '',
    trigger: 'subtask_status_changed',
    actionType: 'parent_done',
    targetStatusId: '',
    assignUserId: '',
});

const TRIGGER_LABELS: Record<AutomationTrigger, string> = {
    subtask_status_changed: 'When a subtask status changes',
    issue_status_changed: 'When an issue status changes',
    issue_created: 'When an issue is created',
    git_pr_merged: 'When a linked PR / MR is merged',
};

async function load(): Promise<void> {
    loading.value = true;

    try {
        const response = await api.get<{ data: AutomationRule[] }>(
            `/projects/${props.projectId}/automation-rules`,
        );
        rules.value = response.data;
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        loading.value = false;
    }
}

async function createPreset(
    name: string,
    trigger: AutomationTrigger,
    actions: Record<string, unknown>,
    conditions: Record<string, unknown> = {},
): Promise<void> {
    if (!props.canManage || creating.value) {
        return;
    }

    creating.value = true;

    try {
        const response = await api.post<{ data: AutomationRule }>(
            `/projects/${props.projectId}/automation-rules`,
            {
                name,
                trigger,
                conditions,
                actions,
                is_active: true,
            },
        );
        rules.value = [...rules.value, response.data];
        toast.success('Automation rule added');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creating.value = false;
    }
}

async function submitRule(): Promise<void> {
    if (
        !props.canManage ||
        creating.value ||
        form.value.name.trim().length < 2
    ) {
        return;
    }

    const actions: Record<string, unknown> = {};

    if (form.value.actionType === 'parent_done') {
        actions.mode = 'parent_done_when_all_subtasks_done';

        if (form.value.targetStatusId !== '') {
            actions.target_status_id = Number(form.value.targetStatusId);
        }
    } else if (form.value.actionType === 'parent_in_progress') {
        actions.mode = 'parent_in_progress_when_subtask_started';

        if (form.value.targetStatusId !== '') {
            actions.target_status_id = Number(form.value.targetStatusId);
        }
    } else if (form.value.actionType === 'move_to_status') {
        if (form.value.targetStatusId !== '') {
            actions.move_to_status_id = Number(form.value.targetStatusId);
        } else {
            actions.target_category = 'done';
        }
    } else if (
        form.value.actionType === 'assign_user' &&
        form.value.assignUserId !== ''
    ) {
        actions.assign_user_id = Number(form.value.assignUserId);
    }

    await createPreset(form.value.name.trim(), form.value.trigger, actions);
    form.value.name = '';
}

async function toggleRule(rule: AutomationRule): Promise<void> {
    if (!props.canManage || togglingId.value !== null) {
        return;
    }

    togglingId.value = rule.id;

    try {
        const response = await api.patch<{ data: AutomationRule }>(
            `/projects/${props.projectId}/automation-rules/${rule.id}`,
            { is_active: !rule.is_active },
        );
        rules.value = rules.value.map((candidate) =>
            candidate.id === rule.id ? response.data : candidate,
        );
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        togglingId.value = null;
    }
}

async function deleteRule(rule: AutomationRule): Promise<void> {
    if (!props.canManage || deletingId.value !== null) {
        return;
    }

    deletingId.value = rule.id;

    try {
        await api.delete(
            `/projects/${props.projectId}/automation-rules/${rule.id}`,
        );
        rules.value = rules.value.filter(
            (candidate) => candidate.id !== rule.id,
        );
        toast.success('Automation rule deleted');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deletingId.value = null;
    }
}

onMounted(() => {
    void load();
});
</script>

<template>
    <section class="rounded-2xl border border-[#E6E2DA] bg-white">
        <div class="border-b border-[#E6E2DA] px-5 py-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <Zap class="size-4 text-[#5B4699]" />
                    <h2 class="font-semibold text-[#3B2874]">
                        Workflow automation rules
                    </h2>
                </div>
                <span class="text-xs text-[#78716C]">
                    {{ rules.length }} configured
                </span>
            </div>
            <p class="mt-1 text-sm text-[#78716C]">
                Automate parent-child rollups, issue assignments, and PR merge
                transitions without manual updates.
            </p>
        </div>

        <div class="space-y-4 p-5">
            <div
                v-if="canManage"
                class="flex flex-wrap items-center gap-2 text-xs"
            >
                <span class="font-medium text-[#78716C]">Quick presets:</span>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    class="h-7 text-xs"
                    :disabled="creating"
                    @click="
                        createPreset(
                            'Auto-complete parent when all subtasks finish',
                            'subtask_status_changed',
                            { mode: 'parent_done_when_all_subtasks_done' },
                        )
                    "
                >
                    + Subtasks done → Parent Done
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    class="h-7 text-xs"
                    :disabled="creating"
                    @click="
                        createPreset(
                            'Start parent when a subtask enters progress',
                            'subtask_status_changed',
                            {
                                mode: 'parent_in_progress_when_subtask_started',
                            },
                        )
                    "
                >
                    + Subtask started → Parent In Progress
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    class="h-7 text-xs"
                    :disabled="creating"
                    @click="
                        createPreset(
                            'Move issue to Done when PR merges',
                            'git_pr_merged',
                            { target_category: 'done' },
                        )
                    "
                >
                    + PR merged → Issue Done
                </Button>
            </div>

            <div v-if="loading" class="py-4 text-center text-xs text-[#78716C]">
                Loading automation rules…
            </div>

            <div
                v-else-if="rules.length === 0"
                class="rounded-xl border border-dashed border-[#E6E2DA] p-4 text-center text-xs text-[#78716C]"
            >
                No automation rules yet. Use a preset above or build a custom
                rule below.
            </div>

            <div v-else class="space-y-2">
                <div
                    v-for="rule in rules"
                    :key="rule.id"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#E6E2DA] px-3.5 py-2.5"
                >
                    <div class="min-w-0 space-y-0.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-medium">{{
                                rule.name
                            }}</span>
                            <Badge variant="outline" class="text-[10px]">
                                {{ TRIGGER_LABELS[rule.trigger] }}
                            </Badge>
                            <Badge variant="secondary" class="text-[10px]">
                                {{ rule.executions_count }} runs
                            </Badge>
                        </div>
                    </div>

                    <div v-if="canManage" class="flex items-center gap-2">
                        <label
                            class="flex cursor-pointer items-center gap-1.5 text-xs"
                        >
                            <input
                                type="checkbox"
                                :checked="rule.is_active"
                                :disabled="togglingId === rule.id"
                                class="size-3.5 accent-[#5B4699]"
                                @change="toggleRule(rule)"
                            />
                            <span>{{
                                rule.is_active ? 'Active' : 'Paused'
                            }}</span>
                        </label>
                        <Button
                            type="button"
                            size="icon-sm"
                            variant="ghost"
                            class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                            :disabled="deletingId === rule.id"
                            aria-label="Delete automation rule"
                            @click="deleteRule(rule)"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </div>
                </div>
            </div>

            <form
                v-if="canManage"
                class="grid gap-2 rounded-xl border border-[#E6E2DA] bg-[#FAF9F6] p-3 sm:grid-cols-[1.2fr_1fr_1fr_auto]"
                @submit.prevent="submitRule"
            >
                <Input
                    v-model="form.name"
                    placeholder="Rule name (e.g. Auto-assign new bugs)"
                    minlength="2"
                    maxlength="120"
                    class="h-9 bg-white text-xs"
                />
                <select
                    v-model="form.trigger"
                    aria-label="Automation trigger"
                    class="h-9 rounded-md border border-input bg-white px-2 text-xs"
                >
                    <option
                        v-for="(label, key) in TRIGGER_LABELS"
                        :key="key"
                        :value="key"
                    >
                        {{ label }}
                    </option>
                </select>
                <select
                    v-model="form.actionType"
                    aria-label="Automation action"
                    class="h-9 rounded-md border border-input bg-white px-2 text-xs"
                >
                    <option value="parent_done">Move parent to Done</option>
                    <option value="parent_in_progress">
                        Move parent to In Progress
                    </option>
                    <option value="move_to_status">Move issue to status</option>
                    <option value="assign_user">Assign to teammate</option>
                </select>
                <Button
                    type="submit"
                    size="sm"
                    class="h-9"
                    :disabled="creating || form.name.trim().length < 2"
                >
                    <Spinner v-if="creating" class="size-3.5" />
                    <Plus v-else class="size-3.5" />
                    Add rule
                </Button>

                <select
                    v-if="form.actionType === 'move_to_status'"
                    v-model="form.targetStatusId"
                    aria-label="Target status"
                    class="h-8 rounded-md border border-input bg-white px-2 text-xs sm:col-span-2"
                >
                    <option value="">First status in Done category</option>
                    <option
                        v-for="status in statuses"
                        :key="status.id"
                        :value="String(status.id)"
                    >
                        {{ status.name }}
                    </option>
                </select>

                <select
                    v-if="form.actionType === 'assign_user'"
                    v-model="form.assignUserId"
                    aria-label="Assignee teammate"
                    class="h-8 rounded-md border border-input bg-white px-2 text-xs sm:col-span-2"
                >
                    <option value="">Select assignee…</option>
                    <option
                        v-for="member in members"
                        :key="member.user.id"
                        :value="String(member.user.id)"
                    >
                        {{ member.user.name }}
                    </option>
                </select>
            </form>
        </div>
    </section>
</template>
