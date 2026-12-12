<script setup lang="ts">
import { computed } from 'vue';
import { CalendarDays, Clock, ListChecks, UserRound } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { getInitials } from '@/composables/useInitials';
import {
    formatDuration,
    formatShortDate,
    isOverdue,
    priorityDotClass,
    priorityLabel,
    typeClass,
    typeLabel,
} from '@/lib/board';
import type { BoardIssue } from '@/types/board';

const props = withDefaults(
    defineProps<{
        issue: BoardIssue;
        moving?: boolean;
        selectable?: boolean;
        selected?: boolean;
    }>(),
    {
        moving: false,
        selectable: false,
        selected: false,
    },
);

const emit = defineEmits<{
    open: [issue: BoardIssue];
    'toggle-select': [issueId: number];
}>();

let pointerStart: { x: number; y: number } | null = null;

function onPointerDown(event: PointerEvent): void {
    pointerStart = { x: event.clientX, y: event.clientY };
}

function onCardClick(event: MouseEvent): void {
    if (pointerStart === null) {
        emit('open', props.issue);

        return;
    }

    const moved =
        Math.abs(event.clientX - pointerStart.x) > 6 ||
        Math.abs(event.clientY - pointerStart.y) > 6;

    pointerStart = null;

    if (!moved) {
        emit('open', props.issue);
    }
}

function onCardKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        emit('open', props.issue);
    }
}

const initials = computed(() => getInitials(props.issue.assignee?.name));

const subtaskLabel = computed(() => {
    if (props.issue.subtasks_count === 0) {
        return null;
    }

    return `${props.issue.completed_subtasks_count}/${props.issue.subtasks_count}`;
});

const subtaskPercent = computed(() => {
    if (props.issue.subtasks_count === 0) {
        return 0;
    }

    return Math.round(
        (props.issue.completed_subtasks_count / props.issue.subtasks_count) *
            100,
    );
});

const visibleLabels = computed(() => (props.issue.labels ?? []).slice(0, 3));
const extraLabelCount = computed(() =>
    Math.max(0, (props.issue.labels ?? []).length - 3),
);
const overdue = computed(() =>
    isOverdue(props.issue.due_date, props.issue.status?.category),
);

const timeLabel = computed<string | null>(() => {
    const est = props.issue.original_estimate_minutes ?? null;
    const logged = props.issue.logged_minutes ?? 0;

    if (est === null && logged === 0) {
        return null;
    }

    const loggedStr = formatDuration(logged) || '0m';

    if (est === null) {
        return loggedStr;
    }

    return `${loggedStr} / ${formatDuration(est)}`;
});
</script>

<template>
    <div
        class="group relative cursor-grab rounded-lg border bg-card p-3 text-card-foreground shadow-xs transition select-none hover:border-primary/40 hover:shadow-sm active:cursor-grabbing"
        :class="[
            selected
                ? 'border-primary bg-primary/5 ring-1 ring-primary/40'
                : 'border-border',
            { 'opacity-60 ring-2 ring-primary/40': moving },
        ]"
        role="button"
        tabindex="0"
        :aria-label="`Open ${issue.key}: ${issue.title}`"
        @pointerdown="onPointerDown"
        @click="onCardClick"
        @keydown="onCardKeydown"
    >
        <div class="flex items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-2">
                <input
                    v-if="selectable"
                    type="checkbox"
                    :checked="selected"
                    class="size-3.5 shrink-0 cursor-pointer accent-primary transition"
                    :class="
                        selected
                            ? 'opacity-100'
                            : 'opacity-40 group-hover:opacity-100'
                    "
                    :aria-label="`Select ${issue.key}`"
                    @pointerdown.stop
                    @click.stop="emit('toggle-select', issue.id)"
                />
                <span class="font-mono text-[11px] text-muted-foreground">
                    {{ issue.key }}
                </span>
                <Badge
                    variant="outline"
                    class="shrink-0 px-1.5 py-0 text-[10px]"
                    :class="typeClass(issue.type)"
                >
                    {{ typeLabel(issue.type) }}
                </Badge>
            </div>

            <span
                class="flex shrink-0 items-center gap-1"
                :title="`Priority: ${priorityLabel(issue.priority)}`"
            >
                <span
                    class="size-2 rounded-full"
                    :class="priorityDotClass(issue.priority)"
                />
                <span class="sr-only">{{ priorityLabel(issue.priority) }}</span>
            </span>
        </div>

        <p class="mt-2 text-sm leading-snug font-medium">
            {{ issue.title }}
        </p>

        <div
            v-if="visibleLabels.length > 0"
            class="mt-2 flex flex-wrap items-center gap-1"
        >
            <span
                v-for="label in visibleLabels"
                :key="label.id"
                class="inline-flex items-center gap-1 rounded-full border border-border/70 bg-muted/40 px-1.5 py-0 text-[10px] font-medium"
            >
                <span
                    class="size-1.5 rounded-full"
                    :style="{ backgroundColor: label.color }"
                />
                {{ label.name }}
            </span>
            <span
                v-if="extraLabelCount > 0"
                class="text-[10px] text-muted-foreground"
            >
                +{{ extraLabelCount }}
            </span>
        </div>

        <div class="mt-3 flex items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
                <span
                    v-if="issue.story_points !== null"
                    class="rounded-full bg-muted px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground"
                    title="Story points"
                >
                    {{ issue.story_points }} pts
                </span>

                <span
                    v-if="issue.due_date !== null"
                    class="inline-flex items-center gap-1 rounded-full px-1.5 py-0.5 text-[10px] font-medium"
                    :class="
                        overdue
                            ? 'bg-red-500/15 text-red-600 dark:text-red-400'
                            : 'bg-muted text-muted-foreground'
                    "
                    :title="`Due ${issue.due_date}`"
                >
                    <CalendarDays class="size-3" />
                    {{ formatShortDate(issue.due_date) }}
                </span>

                <span
                    v-if="timeLabel !== null"
                    class="inline-flex items-center gap-1 rounded-full bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground"
                    title="Time logged / original estimate"
                >
                    <Clock class="size-3" />
                    {{ timeLabel }}
                </span>

                <div
                    v-if="subtaskLabel !== null"
                    class="flex items-center gap-1.5 text-[11px] text-muted-foreground"
                    :title="`${issue.completed_subtasks_count} of ${issue.subtasks_count} subtasks complete`"
                >
                    <ListChecks class="size-3.5" />
                    <span>{{ subtaskLabel }}</span>
                    <span
                        class="relative h-1 w-10 overflow-hidden rounded-full bg-muted"
                    >
                        <span
                            class="absolute inset-y-0 left-0 rounded-full bg-primary"
                            :style="{ width: `${subtaskPercent}%` }"
                        />
                    </span>
                </div>
            </div>

            <div
                v-if="issue.assignee"
                class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[10px] font-semibold text-primary"
                :title="issue.assignee.name"
            >
                {{ initials }}
            </div>
            <div
                v-else
                class="flex size-6 shrink-0 items-center justify-center rounded-full border border-dashed border-muted-foreground/40 text-muted-foreground"
                title="Unassigned"
            >
                <UserRound class="size-3.5" />
            </div>
        </div>
    </div>
</template>
