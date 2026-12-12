<script setup lang="ts">
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type FilterOption = {
    value: string;
    label: string;
};

withDefaults(
    defineProps<{
        modelValue: string;
        options: FilterOption[];
        placeholder?: string;
        ariaLabel?: string;
        class?: string;
    }>(),
    {
        placeholder: 'Select…',
        ariaLabel: undefined,
        class: undefined,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

function handleUpdate(value: unknown): void {
    emit('update:modelValue', value === null ? '' : String(value));
}
</script>

<template>
    <Select :model-value="modelValue" @update:model-value="handleUpdate">
        <SelectTrigger
            size="sm"
            :aria-label="ariaLabel"
            :class="['w-[150px] bg-background', $props.class]"
        >
            <SelectValue :placeholder="placeholder" />
        </SelectTrigger>
        <SelectContent>
            <SelectItem
                v-for="option in options"
                :key="option.value"
                :value="option.value"
            >
                {{ option.label }}
            </SelectItem>
        </SelectContent>
    </Select>
</template>
