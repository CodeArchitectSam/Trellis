<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { GripVertical, Plus, Trash2 } from '@lucide/vue';
import draggable from 'vuedraggable';
import { toast } from 'vue-sonner';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { apiErrorMessage } from '@/lib/api';
import { STATUS_CATEGORIES, categoryLabel } from '@/lib/board';
import { useBoardStore } from '@/stores/board';
import type { StatusCategory, WorkflowStatus } from '@/types/board';

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const board = useBoardStore();

const editing = ref<WorkflowStatus[]>([]);
const savingId = ref<number | null>(null);
const reordering = ref(false);
const creating = ref(false);
const newName = ref('');
const newCategory = ref<StatusCategory>('todo');
const newColor = ref('#6b7280');
const newWipLimit = ref<string>('');
const deleteTarget = ref<WorkflowStatus | null>(null);
const migrationTargetId = ref('');
const deleting = ref(false);
const deleteError = ref<string | null>(null);

const migrationCandidates = computed<WorkflowStatus[]>(() =>
    editing.value.filter((status) => status.id !== deleteTarget.value?.id),
);

const categories = STATUS_CATEGORIES;

watch(
    () => props.open,
    (open) => {
        if (open) {
            editing.value = board.statuses.map((status) => ({ ...status }));
        }
    },
    { immediate: true },
);

function close(): void {
    emit('update:open', false);
}

function normalizeWip(value: unknown): number | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const parsed = Number(value);

    return Number.isInteger(parsed) && parsed > 0 ? parsed : null;
}

function isDirty(row: WorkflowStatus): boolean {
    const original = board.statuses.find((status) => status.id === row.id);

    if (original === undefined) {
        return true;
    }

    return (
        row.name !== original.name ||
        row.category !== original.category ||
        row.color !== original.color ||
        normalizeWip(row.wip_limit) !== normalizeWip(original.wip_limit)
    );
}

async function saveRow(row: WorkflowStatus): Promise<void> {
    if (!isDirty(row) || savingId.value !== null) {
        return;
    }

    savingId.value = row.id;

    try {
        const updated = await board.updateStatus(row.id, {
            name: row.name.trim(),
            category: row.category,
            color: row.color,
            wip_limit: normalizeWip(row.wip_limit),
        });

        const index = editing.value.findIndex(
            (status) => status.id === updated.id,
        );

        if (index !== -1) {
            editing.value[index] = { ...updated };
        }

        toast.success('Workflow column updated');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        savingId.value = null;
    }
}

async function persistOrder(): Promise<void> {
    if (reordering.value) {
        return;
    }

    reordering.value = true;

    try {
        const statuses = await board.reorderStatuses(
            editing.value.map((status) => status.id),
        );
        const positionById = new Map(
            statuses.map((status) => [status.id, status.position]),
        );

        editing.value = [...editing.value].sort(
            (left, right) =>
                (positionById.get(left.id) ?? left.position) -
                (positionById.get(right.id) ?? right.position),
        );

        toast.success('Workflow order saved');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        reordering.value = false;
    }
}

async function addStatus(): Promise<void> {
    const name = newName.value.trim();

    if (name.length < 2 || creating.value) {
        return;
    }

    creating.value = true;

    try {
        const created = await board.createStatus({
            name,
            category: newCategory.value,
            color: newColor.value,
            wip_limit: normalizeWip(newWipLimit.value),
        });

        editing.value = [...editing.value, { ...created }];
        newName.value = '';
        newCategory.value = 'todo';
        newColor.value = '#6b7280';
        newWipLimit.value = '';

        toast.success('Workflow column added');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creating.value = false;
    }
}

function openDelete(status: WorkflowStatus): void {
    deleteTarget.value = status;
    deleteError.value = null;
    const firstAlternative = editing.value.find(
        (candidate) => candidate.id !== status.id,
    );
    migrationTargetId.value = firstAlternative
        ? String(firstAlternative.id)
        : '';
}

async function confirmDelete(): Promise<void> {
    const target = deleteTarget.value;

    if (target === null || deleting.value) {
        return;
    }

    deleting.value = true;
    deleteError.value = null;

    try {
        await board.deleteStatus(
            target.id,
            migrationTargetId.value === ''
                ? undefined
                : Number(migrationTargetId.value),
        );
        editing.value = board.statuses.map((status) => ({ ...status }));
        deleteTarget.value = null;
        toast.success('Workflow column deleted');
    } catch (caught) {
        deleteError.value = apiErrorMessage(caught);
    } finally {
        deleting.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle>Workflow settings</DialogTitle>
                <DialogDescription>
                    Add, rename, recolor, and reorder the columns on this
                    project's board. Drag the handle to change the order.
                </DialogDescription>
            </DialogHeader>

            <div class="max-h-[55vh] space-y-2 overflow-y-auto pr-1">
                <draggable
                    v-model="editing"
                    item-key="id"
                    handle=".status-drag-handle"
                    :animation="150"
                    ghost-class="opacity-40"
                    class="space-y-2"
                    @end="persistOrder"
                >
                    <template #item="{ element }">
                        <div
                            class="flex items-center gap-2 rounded-lg border border-border bg-card p-2"
                        >
                            <button
                                type="button"
                                class="status-drag-handle cursor-grab rounded p-1 text-muted-foreground hover:bg-accent hover:text-foreground active:cursor-grabbing"
                                aria-label="Drag to reorder column"
                            >
                                <GripVertical class="size-4" />
                            </button>

                            <input
                                v-model="element.color"
                                type="color"
                                class="h-8 w-8 shrink-0 cursor-pointer rounded border border-input bg-transparent"
                                aria-label="Column color"
                            />

                            <Input
                                v-model="element.name"
                                class="h-8 flex-1"
                                maxlength="80"
                                aria-label="Column name"
                            />

                            <Select v-model="element.category">
                                <SelectTrigger size="sm" class="w-36">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="category in categories"
                                        :key="category"
                                        :value="category"
                                    >
                                        {{ categoryLabel(category) }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>

                            <Input
                                v-model="element.wip_limit"
                                type="number"
                                min="1"
                                max="999"
                                placeholder="WIP"
                                title="WIP limit (optional)"
                                class="h-8 w-20"
                                aria-label="WIP limit"
                            />

                            <Button
                                size="sm"
                                variant="outline"
                                class="w-16"
                                :disabled="
                                    !isDirty(element) || savingId === element.id
                                "
                                @click="saveRow(element)"
                            >
                                <Spinner
                                    v-if="savingId === element.id"
                                    class="size-3.5"
                                />
                                <span v-else>Save</span>
                            </Button>

                            <Button
                                size="icon-sm"
                                variant="ghost"
                                class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                aria-label="Delete column"
                                @click="openDelete(element)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </template>
                </draggable>

                <p
                    v-if="editing.length === 0"
                    class="rounded-lg border border-dashed border-border p-4 text-center text-sm text-muted-foreground"
                >
                    No workflow columns yet.
                </p>
            </div>

            <div class="rounded-lg border border-dashed border-border p-3">
                <p class="mb-2 text-sm font-medium">Add a column</p>
                <div class="flex items-center gap-2">
                    <input
                        v-model="newColor"
                        type="color"
                        class="h-8 w-8 shrink-0 cursor-pointer rounded border border-input bg-transparent"
                        aria-label="New column color"
                    />

                    <Input
                        v-model="newName"
                        class="h-8 flex-1"
                        maxlength="80"
                        placeholder="Column name"
                        @keyup.enter="addStatus"
                    />

                    <Select v-model="newCategory">
                        <SelectTrigger size="sm" class="w-36">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="category in categories"
                                :key="category"
                                :value="category"
                            >
                                {{ categoryLabel(category) }}
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Input
                        v-model="newWipLimit"
                        type="number"
                        min="1"
                        max="999"
                        placeholder="WIP"
                        title="WIP limit (optional)"
                        class="h-8 w-20"
                        aria-label="New column WIP limit"
                    />

                    <Button
                        size="sm"
                        :disabled="newName.trim().length < 2 || creating"
                        @click="addStatus"
                    >
                        <Spinner v-if="creating" class="size-3.5" />
                        <Plus v-else class="size-4" />
                        Add
                    </Button>
                </div>
            </div>

            <div class="flex justify-end">
                <Button variant="secondary" size="sm" @click="close">
                    Done
                </Button>
            </div>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="deleteTarget !== null"
        @update:open="(value) => !value && (deleteTarget = null)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Delete “{{ deleteTarget?.name }}”?</DialogTitle>
                <DialogDescription>
                    Choose where to move any issues currently in “{{
                        deleteTarget?.name
                    }}”.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-3">
                <p
                    v-if="deleteError"
                    class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700"
                    role="alert"
                >
                    {{ deleteError }}
                </p>

                <div v-if="migrationCandidates.length > 0" class="space-y-1.5">
                    <label
                        for="modal-migration-status"
                        class="text-xs font-medium"
                    >
                        Move existing issues to
                    </label>
                    <select
                        id="modal-migration-status"
                        v-model="migrationTargetId"
                        class="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
                    >
                        <option value="">No migration (only if empty)</option>
                        <option
                            v-for="candidate in migrationCandidates"
                            :key="candidate.id"
                            :value="String(candidate.id)"
                        >
                            {{ candidate.name }} ({{
                                categoryLabel(candidate.category)
                            }})
                        </option>
                    </select>
                </div>

                <p v-else class="text-xs text-muted-foreground">
                    This is the only column left; it can only be deleted when
                    empty.
                </p>
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="deleting"
                    @click="deleteTarget = null"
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
                    Delete column
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
