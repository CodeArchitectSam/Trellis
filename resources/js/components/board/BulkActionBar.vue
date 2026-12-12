<script setup lang="ts">
import { ref } from 'vue';
import { CheckSquare, Trash2, X } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { ISSUE_PRIORITIES, priorityLabel } from '@/lib/board';
import type {
    BoardMember,
    IssuePriority,
    Sprint,
    WorkflowStatus,
} from '@/types/board';

const props = withDefaults(
    defineProps<{
        selectedCount: number;
        totalCount: number;
        statuses: WorkflowStatus[];
        sprints: Sprint[];
        members: BoardMember[];
        busy?: boolean;
        canDelete?: boolean;
    }>(),
    {
        busy: false,
        canDelete: false,
    },
);

const emit = defineEmits<{
    'select-all': [];
    clear: [];
    'move-status': [statusId: number];
    assign: [assigneeId: number | null];
    'move-sprint': [sprintId: number | null];
    'set-priority': [priority: IssuePriority];
    delete: [];
}>();

const deleteOpen = ref(false);

function onStatusChange(event: Event): void {
    const select = event.target as HTMLSelectElement;

    if (select.value !== '') {
        emit('move-status', Number(select.value));
        select.value = '';
    }
}

function onAssigneeChange(event: Event): void {
    const select = event.target as HTMLSelectElement;

    if (select.value !== '') {
        emit(
            'assign',
            select.value === 'unassigned' ? null : Number(select.value),
        );
        select.value = '';
    }
}

function onSprintChange(event: Event): void {
    const select = event.target as HTMLSelectElement;

    if (select.value !== '') {
        emit(
            'move-sprint',
            select.value === 'backlog' ? null : Number(select.value),
        );
        select.value = '';
    }
}

function onPriorityChange(event: Event): void {
    const select = event.target as HTMLSelectElement;

    if (select.value !== '') {
        emit('set-priority', select.value as IssuePriority);
        select.value = '';
    }
}

function confirmDelete(): void {
    deleteOpen.value = false;
    emit('delete');
}
</script>

<template>
    <div
        v-if="selectedCount > 0"
        class="fixed bottom-4 left-1/2 z-40 flex max-w-[95vw] -translate-x-1/2 flex-wrap items-center gap-2 rounded-2xl border border-[#B8A6EA] bg-white px-3 py-2.5 shadow-2xl"
        role="region"
        aria-label="Bulk issue actions"
    >
        <div class="flex items-center gap-2 pr-1">
            <span
                class="inline-flex items-center gap-1.5 rounded-full bg-[#EDE8FC] px-2.5 py-1 text-xs font-semibold text-[#3B2874]"
            >
                <CheckSquare class="size-3.5" />
                {{ selectedCount }} selected
            </span>
            <button
                v-if="selectedCount < totalCount"
                type="button"
                class="text-xs font-medium text-[#5B4699] hover:underline"
                :disabled="busy"
                @click="emit('select-all')"
            >
                Select all ({{ totalCount }})
            </button>
        </div>

        <select
            v-if="statuses.length > 0"
            class="h-8 rounded-lg border border-[#E6E2DA] bg-[#FAF9F6] px-2 text-xs"
            aria-label="Bulk move status"
            :disabled="busy"
            @change="onStatusChange"
        >
            <option value="">Move status…</option>
            <option
                v-for="status in statuses"
                :key="status.id"
                :value="String(status.id)"
            >
                {{ status.name }}
            </option>
        </select>

        <select
            class="h-8 rounded-lg border border-[#E6E2DA] bg-[#FAF9F6] px-2 text-xs"
            aria-label="Bulk assign"
            :disabled="busy"
            @change="onAssigneeChange"
        >
            <option value="">Assign…</option>
            <option value="unassigned">Unassigned</option>
            <option
                v-for="member in members"
                :key="member.user.id"
                :value="String(member.user.id)"
            >
                {{ member.user.name }}
            </option>
        </select>

        <select
            class="h-8 rounded-lg border border-[#E6E2DA] bg-[#FAF9F6] px-2 text-xs"
            aria-label="Bulk move sprint"
            :disabled="busy"
            @change="onSprintChange"
        >
            <option value="">Sprint…</option>
            <option value="backlog">Backlog</option>
            <option
                v-for="sprint in sprints.filter(
                    (item) => item.status !== 'completed',
                )"
                :key="sprint.id"
                :value="String(sprint.id)"
            >
                {{ sprint.name }}
            </option>
        </select>

        <select
            class="h-8 rounded-lg border border-[#E6E2DA] bg-[#FAF9F6] px-2 text-xs"
            aria-label="Bulk priority"
            :disabled="busy"
            @change="onPriorityChange"
        >
            <option value="">Priority…</option>
            <option
                v-for="priority in ISSUE_PRIORITIES"
                :key="priority"
                :value="priority"
            >
                {{ priorityLabel(priority) }}
            </option>
        </select>

        <Button
            v-if="canDelete"
            type="button"
            size="sm"
            variant="destructive"
            class="h-8 gap-1 px-2.5 text-xs"
            :disabled="busy"
            @click="deleteOpen = true"
        >
            <Spinner v-if="busy" class="size-3.5" />
            <Trash2 v-else class="size-3.5" />
            Delete
        </Button>

        <Button
            type="button"
            size="icon-sm"
            variant="ghost"
            class="size-7"
            aria-label="Clear selection"
            :disabled="busy"
            @click="emit('clear')"
        >
            <X class="size-4" />
        </Button>
    </div>

    <Dialog v-model:open="deleteOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    Delete {{ selectedCount }} selected issue{{
                        selectedCount === 1 ? '' : 's'
                    }}?
                </DialogTitle>
                <DialogDescription>
                    This permanently deletes the selected issues and any
                    attached subtasks, comments, and history.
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
                    @click="confirmDelete"
                >
                    Delete {{ selectedCount }} issue{{
                        selectedCount === 1 ? '' : 's'
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
