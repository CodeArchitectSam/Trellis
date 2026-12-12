<script setup lang="ts">
import { computed, ref } from 'vue';
import type { BoardMember } from '@/types/board';

const props = withDefaults(
    defineProps<{
        modelValue: string;
        members: BoardMember[];
        rows?: number;
        placeholder?: string;
        ariaLabel?: string;
        id?: string;
        textareaClass?: string;
    }>(),
    {
        rows: 3,
        placeholder: '',
        ariaLabel: undefined,
        id: undefined,
        textareaClass: '',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
    submit: [];
}>();

const textareaRef = ref<HTMLTextAreaElement | null>(null);
const activeIndex = ref(0);
const mentionRange = ref<{ start: number; end: number; query: string } | null>(
    null,
);

const suggestions = computed<BoardMember[]>(() => {
    if (mentionRange.value === null) {
        return [];
    }

    const q = mentionRange.value.query.toLowerCase();

    return props.members
        .filter(
            (member) =>
                q === '' ||
                member.user.name.toLowerCase().includes(q) ||
                member.user.email.toLowerCase().includes(q),
        )
        .slice(0, 6);
});

function detectMention(): void {
    const el = textareaRef.value;

    if (el === null) {
        mentionRange.value = null;

        return;
    }

    const cursor = el.selectionStart ?? props.modelValue.length;
    const before = props.modelValue.slice(0, cursor);
    const match = /(?:^|\s)@([^\s@]*)$/.exec(before);

    if (match === null) {
        mentionRange.value = null;

        return;
    }

    const atIndex = before.lastIndexOf('@');
    mentionRange.value = {
        start: atIndex,
        end: cursor,
        query: match[1] ?? '',
    };
    activeIndex.value = 0;
}

function onInput(event: Event): void {
    const value = (event.target as HTMLTextAreaElement).value;
    emit('update:modelValue', value);
    window.requestAnimationFrame(detectMention);
}

function selectMember(member: BoardMember): void {
    if (mentionRange.value === null) {
        return;
    }

    const token = `@[${member.user.name}](user:${member.user.id}) `;
    const next =
        props.modelValue.slice(0, mentionRange.value.start) +
        token +
        props.modelValue.slice(mentionRange.value.end);
    const nextCursor = mentionRange.value.start + token.length;

    emit('update:modelValue', next);
    mentionRange.value = null;

    window.requestAnimationFrame(() => {
        if (textareaRef.value !== null) {
            textareaRef.value.focus();
            textareaRef.value.setSelectionRange(nextCursor, nextCursor);
        }
    });
}

function onKeydown(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
        event.preventDefault();
        mentionRange.value = null;
        emit('submit');

        return;
    }

    if (suggestions.value.length === 0) {
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        activeIndex.value = (activeIndex.value + 1) % suggestions.value.length;
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        activeIndex.value =
            (activeIndex.value - 1 + suggestions.value.length) %
            suggestions.value.length;
    } else if (event.key === 'Enter' || event.key === 'Tab') {
        event.preventDefault();
        const chosen = suggestions.value[activeIndex.value];
        if (chosen !== undefined) {
            selectMember(chosen);
        }
    } else if (event.key === 'Escape') {
        mentionRange.value = null;
    }
}
</script>

<template>
    <div class="relative">
        <textarea
            :id="id"
            ref="textareaRef"
            :value="modelValue"
            :rows="rows"
            :placeholder="placeholder"
            :aria-label="ariaLabel"
            :class="textareaClass"
            @input="onInput"
            @click="detectMention"
            @keydown="onKeydown"
        />

        <div
            v-if="suggestions.length > 0"
            class="absolute bottom-full left-0 z-30 mb-1 w-64 overflow-hidden rounded-lg border border-border bg-popover p-1 shadow-lg"
        >
            <button
                v-for="(member, index) in suggestions"
                :key="member.user.id"
                type="button"
                class="flex w-full items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-left text-xs transition"
                :class="
                    index === activeIndex
                        ? 'bg-accent text-accent-foreground'
                        : 'hover:bg-muted'
                "
                @mousedown.prevent="selectMember(member)"
            >
                <span class="truncate font-medium">{{ member.user.name }}</span>
                <span class="truncate text-[10px] text-muted-foreground">
                    {{ member.user.email }}
                </span>
            </button>
        </div>
    </div>
</template>
