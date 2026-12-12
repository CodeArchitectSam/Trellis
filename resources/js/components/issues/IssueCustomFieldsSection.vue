<script setup lang="ts">
import { computed, ref } from 'vue';
import { SlidersHorizontal } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import type {
    BoardMember,
    CustomField,
    IssueCustomFieldValue,
} from '@/types/board';

const EMPTY = '__empty__';

const props = defineProps<{
    projectId: number;
    issueId: number;
    fields: CustomField[];
    values: IssueCustomFieldValue[];
    members: BoardMember[];
}>();

const emit = defineEmits<{
    saved: [fieldId: number, value: IssueCustomFieldValue | null];
}>();

function currentValue(field: CustomField): string {
    const stored = props.values.find(
        (value) => value.custom_field_id === field.id,
    );

    if (stored === undefined || stored.value === null) {
        return field.field_type === 'select' || field.field_type === 'user'
            ? EMPTY
            : '';
    }

    return String(stored.value);
}

function buildDrafts(): Record<number, string> {
    const drafts: Record<number, string> = {};

    for (const field of props.fields) {
        drafts[field.id] = currentValue(field);
    }

    return drafts;
}

const drafts = ref<Record<number, string>>(buildDrafts());
const savingIds = ref<number[]>([]);

const sortedMembers = computed(() =>
    [...props.members].sort((left, right) =>
        left.user.name.localeCompare(right.user.name),
    ),
);

function isSaving(fieldId: number): boolean {
    return savingIds.value.includes(fieldId);
}

function isDirty(field: CustomField): boolean {
    return (drafts.value[field.id] ?? '') !== currentValue(field);
}

function payloadValue(field: CustomField, raw: string): string | number | null {
    if (raw === '' || raw === EMPTY) {
        return null;
    }

    if (field.field_type === 'number') {
        const parsed = Number(raw);

        return Number.isFinite(parsed) ? parsed : null;
    }

    if (field.field_type === 'user') {
        const parsed = Number(raw);

        return Number.isFinite(parsed) ? parsed : null;
    }

    return raw;
}

async function save(field: CustomField): Promise<void> {
    if (isSaving(field.id) || !isDirty(field)) {
        return;
    }

    const value = payloadValue(field, drafts.value[field.id] ?? '');

    if (value === null && field.is_required) {
        drafts.value[field.id] = currentValue(field);
        toast.error(`${field.name} is required.`);

        return;
    }

    savingIds.value = [...savingIds.value, field.id];

    try {
        if (value === null) {
            await api.delete(
                `/projects/${props.projectId}/issues/${props.issueId}/custom-field-values/${field.id}`,
            );

            emit('saved', field.id, null);

            return;
        }

        const response = await api.put<{ data: IssueCustomFieldValue }>(
            `/projects/${props.projectId}/issues/${props.issueId}/custom-field-values/${field.id}`,
            { value },
        );

        drafts.value[field.id] = String(response.data.value ?? '');
        emit('saved', field.id, response.data);
    } catch (caught) {
        drafts.value[field.id] = currentValue(field);
        toast.error(apiErrorMessage(caught));
    } finally {
        savingIds.value = savingIds.value.filter((id) => id !== field.id);
    }
}

function onSelect(field: CustomField, value: unknown): void {
    drafts.value[field.id] = String(value);
    void save(field);
}

function onInputChange(field: CustomField): void {
    if (field.field_type === 'date') {
        void save(field);
    }
}
</script>

<template>
    <section v-if="fields.length > 0" class="space-y-2">
        <h3 class="flex items-center gap-1.5 text-sm font-semibold">
            <SlidersHorizontal class="size-4 text-muted-foreground" />
            Custom fields
        </h3>

        <div class="grid gap-3 sm:grid-cols-2">
            <div v-for="field in fields" :key="field.id" class="space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <Label :for="`custom-field-${field.id}`" class="text-xs">
                        {{ field.name }}
                        <span v-if="field.is_required" class="text-destructive">
                            *
                        </span>
                    </Label>
                    <Spinner v-if="isSaving(field.id)" class="size-3.5" />
                </div>

                <Select
                    v-if="field.field_type === 'select'"
                    :model-value="drafts[field.id] ?? EMPTY"
                    :disabled="isSaving(field.id)"
                    @update:model-value="onSelect(field, $event)"
                >
                    <SelectTrigger
                        :id="`custom-field-${field.id}`"
                        class="w-full"
                    >
                        <SelectValue placeholder="Select…" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="EMPTY">—</SelectItem>
                        <SelectItem
                            v-for="option in field.options ?? []"
                            :key="option"
                            :value="option"
                        >
                            {{ option }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Select
                    v-else-if="field.field_type === 'user'"
                    :model-value="drafts[field.id] ?? EMPTY"
                    :disabled="isSaving(field.id)"
                    @update:model-value="onSelect(field, $event)"
                >
                    <SelectTrigger
                        :id="`custom-field-${field.id}`"
                        class="w-full"
                    >
                        <SelectValue placeholder="Unassigned" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="EMPTY">Unassigned</SelectItem>
                        <SelectItem
                            v-for="member in sortedMembers"
                            :key="member.user.id"
                            :value="String(member.user.id)"
                        >
                            {{ member.user.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Input
                    v-else
                    :id="`custom-field-${field.id}`"
                    v-model="drafts[field.id]"
                    :type="
                        field.field_type === 'number'
                            ? 'number'
                            : field.field_type === 'date'
                              ? 'date'
                              : 'text'
                    "
                    :step="field.field_type === 'number' ? 'any' : undefined"
                    :disabled="isSaving(field.id)"
                    :class="{ 'border-primary/50': isDirty(field) }"
                    @blur="save(field)"
                    @change="onInputChange(field)"
                />
            </div>
        </div>
    </section>
</template>
