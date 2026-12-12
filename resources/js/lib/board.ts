import type {
    IssueLinkType,
    IssuePriority,
    IssueType,
    SprintStatus,
    StatusCategory,
} from '@/types/board';

export const STATUS_CATEGORIES: StatusCategory[] = [
    'todo',
    'in_progress',
    'done',
];

export const ISSUE_TYPES: IssueType[] = [
    'epic',
    'story',
    'task',
    'bug',
    'subtask',
];

export const ISSUE_PRIORITIES: IssuePriority[] = [
    'low',
    'medium',
    'high',
    'urgent',
];

export const ISSUE_LINK_TYPES: IssueLinkType[] = [
    'blocks',
    'is_blocked_by',
    'relates_to',
    'duplicates',
    'is_duplicated_by',
];

export function linkTypeLabel(type: IssueLinkType): string {
    return {
        blocks: 'Blocks',
        is_blocked_by: 'Is blocked by',
        relates_to: 'Relates to',
        duplicates: 'Duplicates',
        is_duplicated_by: 'Is duplicated by',
    }[type];
}

export function isOverdue(
    dueDate: string | null | undefined,
    category?: StatusCategory,
): boolean {
    if (!dueDate || category === 'done') {
        return false;
    }

    const today = new Date().toISOString().slice(0, 10);

    return dueDate < today;
}

export function formatShortDate(value: string | null | undefined): string {
    if (!value) {
        return '';
    }

    const date = new Date(`${value}T00:00:00`);

    return Number.isNaN(date.getTime())
        ? value
        : date.toLocaleDateString(undefined, {
              month: 'short',
              day: 'numeric',
          });
}

const MINUTES_PER_HOUR = 60;
const MINUTES_PER_DAY = 8 * MINUTES_PER_HOUR;
const MINUTES_PER_WEEK = 5 * MINUTES_PER_DAY;

export function parseDurationToMinutes(raw: string): number | null {
    const trimmed = raw.trim().toLowerCase();

    if (trimmed === '') {
        return null;
    }

    if (/^\d+(?:\.\d+)?$/.test(trimmed)) {
        const numeric = Number(trimmed);

        return Number.isFinite(numeric) ? Math.round(numeric) : null;
    }

    const tokenPattern = /(\d+(?:\.\d+)?)\s*([wdhm])/g;
    let total = 0;
    let matchedLength = 0;
    let match: RegExpExecArray | null = tokenPattern.exec(trimmed);

    while (match !== null) {
        const amount = Number(match[1]);
        const unit = match[2];

        if (!Number.isFinite(amount)) {
            return null;
        }

        const multiplier =
            unit === 'w'
                ? MINUTES_PER_WEEK
                : unit === 'd'
                  ? MINUTES_PER_DAY
                  : unit === 'h'
                    ? MINUTES_PER_HOUR
                    : 1;

        total += amount * multiplier;
        matchedLength += match[0].length;
        match = tokenPattern.exec(trimmed);
    }

    const strippedTokens = trimmed
        .replace(/(\d+(?:\.\d+)?)\s*[wdhm]/g, '')
        .trim();

    if (matchedLength === 0 || strippedTokens !== '' || total < 0) {
        return null;
    }

    return Math.round(total);
}

export function formatDuration(minutes: number | null | undefined): string {
    if (
        minutes === null ||
        minutes === undefined ||
        !Number.isFinite(minutes)
    ) {
        return '';
    }

    const total = Math.max(0, Math.round(minutes));

    if (total === 0) {
        return '0m';
    }

    let remaining = total;
    const weeks = Math.floor(remaining / MINUTES_PER_WEEK);
    remaining %= MINUTES_PER_WEEK;
    const days = Math.floor(remaining / MINUTES_PER_DAY);
    remaining %= MINUTES_PER_DAY;
    const hours = Math.floor(remaining / MINUTES_PER_HOUR);
    remaining %= MINUTES_PER_HOUR;

    const parts: string[] = [];

    if (weeks > 0) parts.push(`${weeks}w`);
    if (days > 0) parts.push(`${days}d`);
    if (hours > 0) parts.push(`${hours}h`);
    if (remaining > 0) parts.push(`${remaining}m`);

    return parts.join(' ');
}

export function categoryLabel(category: StatusCategory): string {
    return {
        todo: 'To do',
        in_progress: 'In progress',
        done: 'Done',
    }[category];
}

export function categoryClass(category: StatusCategory): string {
    return {
        todo: 'border-slate-500/20 bg-slate-500/10 text-slate-600 dark:text-slate-300',
        in_progress:
            'border-sky-500/20 bg-sky-500/10 text-sky-600 dark:text-sky-300',
        done: 'border-emerald-500/20 bg-emerald-500/10 text-emerald-600 dark:text-emerald-300',
    }[category];
}

export function typeLabel(type: IssueType): string {
    return {
        epic: 'Epic',
        story: 'Story',
        task: 'Task',
        bug: 'Bug',
        subtask: 'Subtask',
    }[type];
}

export function typeClass(type: IssueType): string {
    return {
        epic: 'border-violet-500/20 bg-violet-500/10 text-violet-600 dark:text-violet-300',
        story: 'border-emerald-500/20 bg-emerald-500/10 text-emerald-600 dark:text-emerald-300',
        task: 'border-sky-500/20 bg-sky-500/10 text-sky-600 dark:text-sky-300',
        bug: 'border-red-500/20 bg-red-500/10 text-red-600 dark:text-red-300',
        subtask:
            'border-amber-500/20 bg-amber-500/10 text-amber-600 dark:text-amber-300',
    }[type];
}

export function priorityLabel(priority: IssuePriority): string {
    return {
        low: 'Low',
        medium: 'Medium',
        high: 'High',
        urgent: 'Urgent',
    }[priority];
}

export function priorityDotClass(priority: IssuePriority): string {
    return {
        low: 'bg-slate-400',
        medium: 'bg-sky-500',
        high: 'bg-amber-500',
        urgent: 'bg-red-500',
    }[priority];
}

export function sprintStatusLabel(status: SprintStatus): string {
    return {
        planned: 'Planned',
        active: 'Active',
        completed: 'Completed',
    }[status];
}

export function sprintStatusClass(status: SprintStatus): string {
    return {
        planned:
            'border-sky-500/20 bg-sky-500/10 text-sky-600 dark:text-sky-300',
        active: 'border-emerald-500/20 bg-emerald-500/10 text-emerald-600 dark:text-emerald-300',
        completed:
            'border-slate-500/20 bg-slate-500/10 text-slate-600 dark:text-slate-300',
    }[status];
}
