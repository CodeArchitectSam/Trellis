<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { Plus, X } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import { typeLabel } from '@/lib/board';
import type { BoardIssue, IssueType } from '@/types/board';

const props = withDefaults(
    defineProps<{
        projectId: number;
        statusId?: number;
        sprintId?: number | null;
        assigneeId?: number | null;
        parentId?: number | null;
        placeholder?: string;
    }>(),
    {
        statusId: undefined,
        sprintId: null,
        assigneeId: null,
        parentId: null,
        placeholder: 'What needs to be done?',
    },
);

const emit = defineEmits<{
    created: [issue: BoardIssue];
}>();

const INLINE_TYPES: IssueType[] = ['task', 'story', 'bug'];

const open = ref(false);
const title = ref('');
const type = ref<IssueType>('task');
const creating = ref(false);
const inputRef = ref<{ $el?: HTMLElement } | null>(null);

async function openForm(): Promise<void> {
    open.value = true;
    await nextTick();
    const el = inputRef.value?.$el;
    if (el instanceof HTMLInputElement) {
        el.focus();
    } else {
        el?.querySelector('input')?.focus();
    }
}

function closeForm(): void {
    open.value = false;
    title.value = '';
}

async function submit(): Promise<void> {
    const trimmed = title.value.trim();

    if (trimmed.length < 2 || creating.value) {
        return;
    }

    creating.value = true;

    try {
        const payload: Record<string, unknown> = {
            title: trimmed,
            type: type.value,
        };

        if (props.statusId !== undefined) {
            payload.status_id = props.statusId;
        }

        if (props.sprintId !== undefined) {
            payload.sprint_id = props.sprintId;
        }

        if (props.assigneeId !== null && props.assigneeId !== undefined) {
            payload.assignee_id = props.assigneeId;
        }

        if (props.parentId !== null && props.parentId !== undefined) {
            payload.parent_id = props.parentId;
        }

        const response = await api.post<{ data: BoardIssue }>(
            `/projects/${props.projectId}/issues`,
            payload,
        );

        emit('created', response.data);
        title.value = '';
        open.value = false;
        toast.success(`${response.data.key} created`);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creating.value = false;
    }
}
</script>

<template>
    <div>
        <button
            v-if="!open"
            type="button"
            class="flex w-full items-center gap-1.5 rounded-lg px-2 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
            @click="openForm"
        >
            <Plus class="size-3.5" />
            Create issue
        </button>

        <form
            v-else
            class="space-y-2 rounded-lg border border-border bg-card p-2 shadow-xs"
            @submit.prevent="submit"
        >
            <Input
                ref="inputRef"
                v-model="title"
                class="h-8 text-xs"
                maxlength="255"
                :placeholder="placeholder"
                :disabled="creating"
                @keydown.esc.prevent="closeForm"
            />
            <div class="flex items-center justify-between gap-1.5">
                <select
                    v-model="type"
                    class="h-7 rounded-md border border-input bg-background px-1.5 text-[11px]"
                    aria-label="Issue type"
                    :disabled="creating"
                >
                    <option
                        v-for="issueType in INLINE_TYPES"
                        :key="issueType"
                        :value="issueType"
                    >
                        {{ typeLabel(issueType) }}
                    </option>
                </select>

                <div class="flex items-center gap-1">
                    <Button
                        type="button"
                        size="icon-sm"
                        variant="ghost"
                        class="size-7"
                        aria-label="Cancel inline create"
                        :disabled="creating"
                        @click="closeForm"
                    >
                        <X class="size-3.5" />
                    </Button>
                    <Button
                        type="submit"
                        size="sm"
                        class="h-7 px-2.5 text-xs"
                        :disabled="creating || title.trim().length < 2"
                    >
                        <Spinner v-if="creating" class="size-3" />
                        <span v-else>Add</span>
                    </Button>
                </div>
            </div>
        </form>
    </div>
</template>
