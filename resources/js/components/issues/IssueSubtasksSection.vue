<script setup lang="ts">
import { computed, ref } from 'vue';
import { ListChecks, Plus } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import { priorityDotClass } from '@/lib/board';
import type { BoardIssue, WorkflowStatus } from '@/types/board';

const props = defineProps<{
    projectId: number;
    issueId: number;
    subtasks: BoardIssue[];
    statuses: WorkflowStatus[];
}>();

const emit = defineEmits<{
    created: [subtask: BoardIssue];
    updated: [subtask: BoardIssue];
    'open-issue': [issueId: number];
}>();

const newTitle = ref('');
const creating = ref(false);
const pendingIds = ref<number[]>([]);

const total = computed(() => props.subtasks.length);

const completed = computed(
    () =>
        props.subtasks.filter((subtask) => subtask.status?.category === 'done')
            .length,
);

const percent = computed(() =>
    total.value === 0 ? 0 : Math.round((completed.value / total.value) * 100),
);

function isPending(subtaskId: number): boolean {
    return pendingIds.value.includes(subtaskId);
}

async function createSubtask(): Promise<void> {
    const title = newTitle.value.trim();

    if (title.length < 2 || creating.value) {
        return;
    }

    creating.value = true;

    try {
        const response = await api.post<{ data: BoardIssue }>(
            `/projects/${props.projectId}/issues`,
            {
                title,
                type: 'subtask',
                parent_id: props.issueId,
            },
        );

        newTitle.value = '';
        emit('created', response.data);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creating.value = false;
    }
}

async function updateStatus(
    subtask: BoardIssue,
    value: unknown,
): Promise<void> {
    const statusId = Number(value);

    if (
        !Number.isFinite(statusId) ||
        statusId === subtask.status_id ||
        isPending(subtask.id)
    ) {
        return;
    }

    pendingIds.value = [...pendingIds.value, subtask.id];

    try {
        const response = await api.patch<{ data: BoardIssue }>(
            `/projects/${props.projectId}/issues/${subtask.id}`,
            { status_id: statusId },
        );

        emit('updated', response.data);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        pendingIds.value = pendingIds.value.filter((id) => id !== subtask.id);
    }
}
</script>

<template>
    <section class="space-y-2">
        <div class="flex items-center justify-between gap-2">
            <h3 class="flex items-center gap-1.5 text-sm font-semibold">
                <ListChecks class="size-4 text-muted-foreground" />
                Sub-tasks
                <span class="text-xs font-normal text-muted-foreground">
                    {{ completed }}/{{ total }}
                </span>
            </h3>
            <span class="text-xs text-muted-foreground">{{ percent }}%</span>
        </div>

        <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
            <div
                class="h-full rounded-full bg-primary transition-all"
                :style="{ width: `${percent}%` }"
            />
        </div>

        <ul v-if="subtasks.length > 0" class="divide-y divide-border">
            <li
                v-for="subtask in subtasks"
                :key="subtask.id"
                class="flex items-center gap-2 py-2"
            >
                <span
                    class="size-2 shrink-0 rounded-full"
                    :class="priorityDotClass(subtask.priority)"
                    :title="`Priority: ${subtask.priority}`"
                />
                <button
                    type="button"
                    class="flex min-w-0 flex-1 items-center gap-2 text-left hover:underline"
                    @click="emit('open-issue', subtask.id)"
                >
                    <span
                        class="shrink-0 font-mono text-[11px] text-muted-foreground"
                    >
                        {{ subtask.key }}
                    </span>
                    <span
                        class="min-w-0 flex-1 truncate text-sm"
                        :class="{
                            'text-muted-foreground line-through':
                                subtask.status?.category === 'done',
                        }"
                    >
                        {{ subtask.title }}
                    </span>
                </button>

                <Select
                    :model-value="String(subtask.status_id)"
                    :disabled="isPending(subtask.id)"
                    @update:model-value="updateStatus(subtask, $event)"
                >
                    <SelectTrigger size="sm" class="w-32 shrink-0">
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
            </li>
        </ul>

        <p v-else class="text-xs text-muted-foreground">
            No sub-tasks yet. Break this issue down into smaller pieces.
        </p>

        <form class="flex items-center gap-2" @submit.prevent="createSubtask">
            <Input
                v-model="newTitle"
                class="h-8 flex-1"
                maxlength="255"
                placeholder="+ Add sub-task"
                aria-label="New sub-task title"
            />
            <Button
                type="submit"
                size="sm"
                variant="outline"
                :disabled="newTitle.trim().length < 2 || creating"
            >
                <Spinner v-if="creating" class="size-3.5" />
                <Plus v-else class="size-4" />
                Add
            </Button>
        </form>
    </section>
</template>
