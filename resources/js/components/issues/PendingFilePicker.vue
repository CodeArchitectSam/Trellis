<script setup lang="ts">
import { Paperclip, X } from '@lucide/vue';
import { ref } from 'vue';
import { formatAttachmentSize } from '@/lib/attachments';

const props = withDefaults(
    defineProps<{
        modelValue: File[];
        disabled?: boolean;
        label?: string;
    }>(),
    {
        disabled: false,
        label: 'Attach files',
    },
);

const emit = defineEmits<{
    'update:modelValue': [files: File[]];
}>();

const fileInput = ref<HTMLInputElement | null>(null);

function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    const added = Array.from(input.files ?? []);

    if (added.length > 0) {
        emit('update:modelValue', [...props.modelValue, ...added]);
    }

    input.value = '';
}

function removeFile(index: number): void {
    emit(
        'update:modelValue',
        props.modelValue.filter((_, idx) => idx !== index),
    );
}
</script>

<template>
    <div class="space-y-1.5">
        <div class="flex flex-wrap items-center gap-1.5">
            <input
                ref="fileInput"
                type="file"
                multiple
                class="hidden"
                :disabled="disabled"
                @change="onFileChange"
            />
            <button
                type="button"
                class="inline-flex items-center gap-1 rounded-md border border-border bg-background px-2 py-1 text-[11px] font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground disabled:opacity-50"
                :disabled="disabled"
                @click="fileInput?.click()"
            >
                <Paperclip class="size-3" />
                {{ label }}
            </button>

            <span
                v-for="(file, index) in modelValue"
                :key="`${file.name}-${file.size}-${index}`"
                class="inline-flex max-w-[220px] items-center gap-1 rounded-md border border-[#B8A6EA] bg-[#EDE8FC]/60 px-2 py-0.5 text-[11px] text-[#3B2874]"
            >
                <span class="truncate">{{ file.name }}</span>
                <span class="shrink-0 text-[10px] text-[#5B4699]">
                    ({{ formatAttachmentSize(file.size) }})
                </span>
                <button
                    type="button"
                    class="ml-0.5 shrink-0 rounded hover:text-destructive"
                    aria-label="Remove pending file"
                    :disabled="disabled"
                    @click="removeFile(index)"
                >
                    <X class="size-3" />
                </button>
            </span>
        </div>
    </div>
</template>
