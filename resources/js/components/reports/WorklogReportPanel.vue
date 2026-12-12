<script setup lang="ts">
import {
    Calendar,
    ChevronDown,
    ChevronRight,
    Clock,
    Download,
    RefreshCw,
    Search,
    Users,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { getInitials } from '@/composables/useInitials';
import { api, apiErrorMessage } from '@/lib/api';
import { typeClass, typeLabel } from '@/lib/board';
import { exportWorklogReportCsv, formatWorklogMinutes } from '@/lib/reports';
import type {
    WorklogDisplayFormat,
    WorklogGranularity,
    WorklogReportData,
    WorklogWeekStart,
} from '@/types/board';

const props = withDefaults(
    defineProps<{
        mode: 'project' | 'workspace';
        projectId?: number;
        workspaceId?: number;
        canFilterMembers?: boolean;
        scopeSlug: string;
        scopeTitle: string;
    }>(),
    {
        canFilterMembers: true,
    },
);

const emit = defineEmits<{
    'open-issue': [payload: { projectId: number; issueId: number }];
}>();

const granularity = ref<WorklogGranularity>('daily');
const weekStart = ref<WorklogWeekStart>('mon');
const displayFormat = ref<WorklogDisplayFormat>('duration');
const fromDate = ref('');
const toDate = ref('');
const selectedUserId = ref<string>('all');
const selectedProjectId = ref<string>('all');
const selectedEpicId = ref<string>('all');
const entrySearch = ref('');

const report = ref<WorklogReportData | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const expandedMemberIds = ref<number[]>([]);

const endpoint = computed<string>(() => {
    if (props.mode === 'project' && props.projectId) {
        return `/projects/${props.projectId}/reports/worklogs`;
    }

    return `/workspaces/${props.workspaceId}/reports/worklogs`;
});

const minutesPerWorkday = computed(
    () => report.value?.range.minutes_per_workday ?? 480,
);

const filteredEntries = computed(() => {
    const list = report.value?.entries ?? [];
    const term = entrySearch.value.trim().toLowerCase();

    if (term === '') {
        return list;
    }

    return list.filter((entry) => {
        return (
            entry.user.name.toLowerCase().includes(term) ||
            entry.issue.key.toLowerCase().includes(term) ||
            entry.issue.title.toLowerCase().includes(term) ||
            entry.issue.project_key.toLowerCase().includes(term) ||
            (entry.description ?? '').toLowerCase().includes(term)
        );
    });
});

function toIsoDate(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function defaultRangeFor(
    mode: WorklogGranularity,
    weekMode: WorklogWeekStart,
): { from: string; to: string } {
    const today = new Date();
    const to = toIsoDate(today);

    if (mode === 'daily') {
        const start = new Date(today);
        start.setDate(start.getDate() - 13);

        return { from: toIsoDate(start), to };
    }

    if (mode === 'weekly') {
        const start = new Date(today);
        const dow = start.getDay(); // 0=Sun..6=Sat
        const offset = weekMode === 'sun' ? dow : dow === 0 ? 6 : dow - 1;
        start.setDate(start.getDate() - offset - 7 * 7);

        return { from: toIsoDate(start), to };
    }

    if (mode === 'monthly') {
        const start = new Date(today.getFullYear(), today.getMonth() - 5, 1);

        return { from: toIsoDate(start), to };
    }

    const start = new Date(today);
    start.setDate(start.getDate() - 29);

    return { from: toIsoDate(start), to };
}

function applyPreset(
    preset: 'this_week' | 'last_14' | 'this_month' | 'last_30' | 'last_3m',
): void {
    const today = new Date();
    const to = toIsoDate(today);

    if (preset === 'this_week') {
        const start = new Date(today);
        const dow = start.getDay();
        const offset =
            weekStart.value === 'sun' ? dow : dow === 0 ? 6 : dow - 1;
        start.setDate(start.getDate() - offset);
        fromDate.value = toIsoDate(start);
        toDate.value = to;
        if (granularity.value === 'monthly') {
            granularity.value = 'daily';
        }
    } else if (preset === 'last_14') {
        const start = new Date(today);
        start.setDate(start.getDate() - 13);
        fromDate.value = toIsoDate(start);
        toDate.value = to;
    } else if (preset === 'this_month') {
        const start = new Date(today.getFullYear(), today.getMonth(), 1);
        fromDate.value = toIsoDate(start);
        toDate.value = to;
    } else if (preset === 'last_30') {
        const start = new Date(today);
        start.setDate(start.getDate() - 29);
        fromDate.value = toIsoDate(start);
        toDate.value = to;
    } else {
        const start = new Date(today);
        start.setMonth(start.getMonth() - 3);
        fromDate.value = toIsoDate(start);
        toDate.value = to;
        if (granularity.value === 'daily') {
            granularity.value = 'weekly';
        }
    }

    void load();
}

function setGranularity(next: WorklogGranularity): void {
    if (granularity.value === next) {
        return;
    }

    granularity.value = next;
    const defaults = defaultRangeFor(next, weekStart.value);
    fromDate.value = defaults.from;
    toDate.value = defaults.to;
    void load();
}

function setWeekStart(next: WorklogWeekStart): void {
    if (weekStart.value === next) {
        return;
    }

    weekStart.value = next;
    if (granularity.value === 'weekly') {
        const defaults = defaultRangeFor('weekly', next);
        fromDate.value = defaults.from;
        toDate.value = defaults.to;
    }
    void load();
}

function isExpanded(userId: number): boolean {
    return expandedMemberIds.value.includes(userId);
}

function toggleMember(userId: number): void {
    expandedMemberIds.value = isExpanded(userId)
        ? expandedMemberIds.value.filter((id) => id !== userId)
        : [...expandedMemberIds.value, userId];
}

function fmt(minutes: number): string {
    return formatWorklogMinutes(
        minutes,
        displayFormat.value,
        minutesPerWorkday.value,
    );
}

function cellBgClass(minutes: number): string {
    if (minutes <= 0) {
        return 'text-muted-foreground/45';
    }

    const dailyThreshold = minutesPerWorkday.value;
    const ratio =
        granularity.value === 'daily'
            ? minutes / dailyThreshold
            : granularity.value === 'weekly'
              ? minutes / (dailyThreshold * 5)
              : minutes / (dailyThreshold * 20);

    if (ratio >= 1) {
        return 'bg-[#5B4699]/20 font-semibold text-[#3B2874]';
    }
    if (ratio >= 0.5) {
        return 'bg-[#EDE8FC] font-medium text-[#3B2874]';
    }

    return 'bg-[#EDE8FC]/45 font-medium text-[#5B4699]';
}

function utilizationBadgeClass(percent: number): string {
    if (percent > 105) {
        return 'border-amber-300 bg-amber-50 text-amber-800';
    }
    if (percent >= 70) {
        return 'border-emerald-300 bg-emerald-50 text-emerald-800';
    }

    return 'border-border bg-muted/50 text-muted-foreground';
}

function downloadCsv(): void {
    if (report.value === null) {
        return;
    }

    exportWorklogReportCsv(props.scopeSlug, props.scopeTitle, report.value);
}

async function load(): Promise<void> {
    if (
        (props.mode === 'project' && !props.projectId) ||
        (props.mode === 'workspace' && !props.workspaceId)
    ) {
        return;
    }

    loading.value = true;
    error.value = null;

    try {
        const query: Record<string, string | number> = {
            granularity: granularity.value,
            week_start: weekStart.value,
        };

        if (fromDate.value !== '') {
            query.from = fromDate.value;
        }
        if (toDate.value !== '') {
            query.to = toDate.value;
        }
        if (selectedUserId.value !== 'all') {
            query.user_id = Number(selectedUserId.value);
        }
        if (props.mode === 'workspace' && selectedProjectId.value !== 'all') {
            query.project_id = Number(selectedProjectId.value);
        }
        if (props.mode === 'project' && selectedEpicId.value !== 'all') {
            query.epic_id = Number(selectedEpicId.value);
        }

        const response = await api.get<{ data: WorklogReportData }>(
            endpoint.value,
            { query },
        );
        report.value = response.data;
        fromDate.value = response.data.range.from;
        toDate.value = response.data.range.to;
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}

watch(
    () => [props.mode, props.projectId, props.workspaceId],
    () => {
        selectedUserId.value = 'all';
        selectedProjectId.value = 'all';
        selectedEpicId.value = 'all';
        expandedMemberIds.value = [];
        const defaults = defaultRangeFor(granularity.value, weekStart.value);
        fromDate.value = defaults.from;
        toDate.value = defaults.to;
        void load();
    },
);

onMounted(() => {
    const defaults = defaultRangeFor(granularity.value, weekStart.value);
    fromDate.value = defaults.from;
    toDate.value = defaults.to;
    void load();
});

defineExpose({ reload: load });
</script>

<template>
    <div class="space-y-4">
        <div
            class="flex flex-col gap-3 rounded-2xl border border-border bg-card p-4"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <div
                        class="inline-flex rounded-xl border border-border bg-muted/40 p-1 text-xs"
                        aria-label="Time grouping"
                    >
                        <button
                            v-for="tab in [
                                { value: 'daily', label: 'Daily' },
                                { value: 'weekly', label: 'Weekly' },
                                { value: 'monthly', label: 'Monthly' },
                                { value: 'summary', label: 'Period Total' },
                            ] as const"
                            :key="tab.value"
                            type="button"
                            class="rounded-lg px-2.5 py-1 font-medium transition"
                            :class="
                                granularity === tab.value
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="setGranularity(tab.value)"
                        >
                            {{ tab.label }}
                        </button>
                    </div>

                    <div
                        class="inline-flex rounded-xl border border-border bg-muted/40 p-1 text-xs"
                        aria-label="Workweek definition"
                    >
                        <button
                            type="button"
                            class="rounded-lg px-2.5 py-1 font-medium transition"
                            :class="
                                weekStart === 'mon'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            title="ISO workweek (Mon–Sun, working days Mon–Fri)"
                            @click="setWeekStart('mon')"
                        >
                            Mon–Sun (ISO)
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-2.5 py-1 font-medium transition"
                            :class="
                                weekStart === 'sun'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            title="Saudi/GCC workweek (Sun–Sat, working days Sun–Thu)"
                            @click="setWeekStart('sun')"
                        >
                            Sun–Sat (GCC)
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div
                        class="inline-flex rounded-xl border border-border bg-muted/40 p-1 text-xs"
                        aria-label="Display format"
                    >
                        <button
                            type="button"
                            class="rounded-lg px-2 py-1 font-medium transition"
                            :class="
                                displayFormat === 'duration'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="displayFormat = 'duration'"
                        >
                            1h 30m
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-2 py-1 font-medium transition"
                            :class="
                                displayFormat === 'decimal'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="displayFormat = 'decimal'"
                        >
                            Decimal (h)
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-2 py-1 font-medium transition"
                            :class="
                                displayFormat === 'days'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            title="Converts hours into 8h workdays"
                            @click="displayFormat = 'days'"
                        >
                            Days (8h)
                        </button>
                    </div>

                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="report === null"
                        @click="downloadCsv"
                    >
                        <Download class="size-4" />
                        Export CSV
                    </Button>

                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="loading"
                        @click="load()"
                    >
                        <RefreshCw
                            class="size-4"
                            :class="{ 'animate-spin': loading }"
                        />
                        Refresh
                    </Button>
                </div>
            </div>

            <div
                class="flex flex-wrap items-center gap-2 border-t border-border pt-3"
            >
                <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    <span class="font-medium text-muted-foreground"
                        >Quick range:</span
                    >
                    <button
                        type="button"
                        class="rounded-lg border border-border px-2 py-1 hover:bg-muted"
                        @click="applyPreset('this_week')"
                    >
                        This week
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-border px-2 py-1 hover:bg-muted"
                        @click="applyPreset('last_14')"
                    >
                        Last 14d
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-border px-2 py-1 hover:bg-muted"
                        @click="applyPreset('this_month')"
                    >
                        This month
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-border px-2 py-1 hover:bg-muted"
                        @click="applyPreset('last_30')"
                    >
                        Last 30d
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-border px-2 py-1 hover:bg-muted"
                        @click="applyPreset('last_3m')"
                    >
                        Last 3 months
                    </button>
                </div>

                <div class="ml-auto flex flex-wrap items-center gap-2 text-xs">
                    <label class="flex items-center gap-1.5">
                        <span class="text-muted-foreground">From</span>
                        <Input
                            v-model="fromDate"
                            type="date"
                            class="h-8 w-36 text-xs"
                            @change="load()"
                        />
                    </label>
                    <label class="flex items-center gap-1.5">
                        <span class="text-muted-foreground">To</span>
                        <Input
                            v-model="toDate"
                            type="date"
                            class="h-8 w-36 text-xs"
                            @change="load()"
                        />
                    </label>

                    <select
                        v-if="mode === 'project' || canFilterMembers"
                        v-model="selectedUserId"
                        class="h-8 rounded-md border border-input bg-background px-2 text-xs"
                        aria-label="Filter by member"
                        @change="load()"
                    >
                        <option value="all">All members</option>
                        <option
                            v-for="member in report?.filters.members ?? []"
                            :key="member.id"
                            :value="String(member.id)"
                        >
                            {{ member.name }}
                        </option>
                    </select>

                    <select
                        v-if="mode === 'workspace'"
                        v-model="selectedProjectId"
                        class="h-8 rounded-md border border-input bg-background px-2 text-xs"
                        aria-label="Filter by project"
                        @change="load()"
                    >
                        <option value="all">All projects</option>
                        <option
                            v-for="proj in report?.filters.projects ?? []"
                            :key="proj.id"
                            :value="String(proj.id)"
                        >
                            {{ proj.key }} · {{ proj.name }}
                        </option>
                    </select>

                    <select
                        v-if="
                            mode === 'project' &&
                            (report?.filters.epics.length ?? 0) > 0
                        "
                        v-model="selectedEpicId"
                        class="h-8 rounded-md border border-input bg-background px-2 text-xs"
                        aria-label="Filter by epic"
                        @change="load()"
                    >
                        <option value="all">All phases / epics</option>
                        <option
                            v-for="epic in report?.filters.epics ?? []"
                            :key="epic.id"
                            :value="String(epic.id)"
                        >
                            {{ epic.key }} · {{ epic.title }}
                        </option>
                    </select>
                </div>
            </div>
        </div>

        <div v-if="loading && report === null" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Skeleton v-for="i in 4" :key="i" class="h-24 w-full" />
            </div>
            <Skeleton class="h-72 w-full" />
        </div>

        <div
            v-else-if="error"
            class="flex flex-col items-center justify-center gap-3 rounded-2xl border border-dashed border-border p-8 text-center"
        >
            <p class="text-sm font-medium">Unable to load worklog report</p>
            <p class="max-w-md text-sm text-muted-foreground">{{ error }}</p>
            <Button size="sm" variant="outline" @click="load()">
                <RefreshCw class="size-4" />
                Try again
            </Button>
        </div>

        <template v-else-if="report !== null">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl border border-border bg-card p-4">
                    <p class="text-xs font-medium text-muted-foreground">
                        Total logged
                    </p>
                    <p
                        class="mt-2 flex items-center gap-2 text-2xl font-semibold"
                    >
                        {{ fmt(report.summary.total_minutes) }}
                        <Clock class="size-4 text-[#5B4699]" />
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{
                            formatWorklogMinutes(
                                report.summary.total_minutes,
                                'decimal',
                                minutesPerWorkday,
                            )
                        }}
                        ·
                        {{
                            formatWorklogMinutes(
                                report.summary.total_minutes,
                                'days',
                                minutesPerWorkday,
                            )
                        }}
                    </p>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4">
                    <p class="text-xs font-medium text-muted-foreground">
                        Active contributors
                    </p>
                    <p
                        class="mt-2 flex items-center gap-2 text-2xl font-semibold"
                    >
                        {{ report.summary.active_members }}
                        <Users class="size-4 text-[#5B4699]" />
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ report.summary.entries_count }} worklog entries
                    </p>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4">
                    <p class="text-xs font-medium text-muted-foreground">
                        Avg / working day
                    </p>
                    <p class="mt-2 text-2xl font-semibold">
                        {{
                            fmt(report.summary.average_minutes_per_working_day)
                        }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Across {{ report.range.working_days }} working days
                    </p>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4">
                    <p class="text-xs font-medium text-muted-foreground">
                        Capacity basis (8h/day)
                    </p>
                    <p
                        class="mt-2 flex items-center gap-2 text-2xl font-semibold"
                    >
                        {{
                            formatWorklogMinutes(
                                report.range.capacity_minutes_per_member,
                                'decimal',
                                minutesPerWorkday,
                            )
                        }}
                        <Calendar class="size-4 text-[#5B4699]" />
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{
                            report.range.week_start === 'sun'
                                ? 'Sun–Thu workweek'
                                : 'Mon–Fri workweek'
                        }}
                        ({{ report.range.from }} → {{ report.range.to }})
                    </p>
                </div>
            </div>

            <section
                class="overflow-hidden rounded-2xl border border-border bg-card"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-3"
                >
                    <div>
                        <h2 class="text-sm font-semibold">
                            Member timesheet matrix
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Click any member row to inspect logged projects and
                            issues.
                        </p>
                    </div>
                    <Badge variant="secondary" class="text-[11px]">
                        {{ report.buckets.length }}
                        {{ report.buckets.length === 1 ? 'column' : 'columns' }}
                    </Badge>
                </div>

                <div
                    v-if="report.members.length === 0"
                    class="px-4 py-12 text-center text-sm text-muted-foreground"
                >
                    No worklog entries found for the selected period and
                    filters.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full border-collapse text-xs">
                        <thead>
                            <tr
                                class="border-b border-border bg-muted/40 text-left text-[11px] font-medium text-muted-foreground"
                            >
                                <th
                                    class="sticky left-0 z-10 min-w-[210px] border-r border-border bg-muted/95 px-3 py-2.5 backdrop-blur"
                                >
                                    Member
                                </th>
                                <th
                                    class="px-3 py-2.5 text-right whitespace-nowrap"
                                >
                                    Util %
                                </th>
                                <th
                                    v-for="bucket in report.buckets"
                                    :key="bucket.key"
                                    class="min-w-[82px] px-2.5 py-2 text-right whitespace-nowrap"
                                    :title="`${bucket.starts_at} → ${bucket.ends_at}`"
                                >
                                    <div>{{ bucket.label }}</div>
                                    <div
                                        v-if="bucket.sublabel"
                                        class="text-[10px] font-normal text-muted-foreground/80"
                                    >
                                        {{ bucket.sublabel }}
                                    </div>
                                </th>
                                <th
                                    class="sticky right-0 z-10 min-w-[92px] border-l border-border bg-muted/95 px-3 py-2.5 text-right font-semibold text-foreground backdrop-blur"
                                >
                                    Total
                                </th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-border">
                            <template
                                v-for="row in report.members"
                                :key="row.user.id"
                            >
                                <tr
                                    class="cursor-pointer transition hover:bg-muted/30"
                                    @click="toggleMember(row.user.id)"
                                >
                                    <td
                                        class="sticky left-0 z-10 border-r border-border bg-card px-3 py-2.5"
                                    >
                                        <div class="flex items-center gap-2">
                                            <ChevronDown
                                                v-if="isExpanded(row.user.id)"
                                                class="size-3.5 shrink-0 text-muted-foreground"
                                            />
                                            <ChevronRight
                                                v-else
                                                class="size-3.5 shrink-0 text-muted-foreground"
                                            />
                                            <span
                                                class="flex size-6 shrink-0 items-center justify-center rounded-full bg-[#EDE8FC] text-[10px] font-semibold text-[#5B4699]"
                                            >
                                                {{ getInitials(row.user.name) }}
                                            </span>
                                            <div class="min-w-0">
                                                <p
                                                    class="truncate font-medium text-foreground"
                                                >
                                                    {{ row.user.name }}
                                                </p>
                                                <p
                                                    class="truncate text-[10px] text-muted-foreground"
                                                >
                                                    {{ row.entries_count }}
                                                    {{
                                                        row.entries_count === 1
                                                            ? 'log'
                                                            : 'logs'
                                                    }}
                                                </p>
                                            </div>
                                        </div>
                                    </td>

                                    <td
                                        class="px-3 py-2.5 text-right whitespace-nowrap"
                                    >
                                        <span
                                            class="inline-flex rounded-full border px-1.5 py-0.5 text-[10px] font-medium"
                                            :class="
                                                utilizationBadgeClass(
                                                    row.utilization_percent,
                                                )
                                            "
                                        >
                                            {{ row.utilization_percent }}%
                                        </span>
                                    </td>

                                    <td
                                        v-for="bucket in report.buckets"
                                        :key="`${row.user.id}-${bucket.key}`"
                                        class="px-2.5 py-2.5 text-right whitespace-nowrap tabular-nums"
                                        :class="
                                            cellBgClass(
                                                row.buckets[bucket.key] ?? 0,
                                            )
                                        "
                                    >
                                        {{
                                            (row.buckets[bucket.key] ?? 0) > 0
                                                ? fmt(
                                                      row.buckets[bucket.key] ??
                                                          0,
                                                  )
                                                : '—'
                                        }}
                                    </td>

                                    <td
                                        class="sticky right-0 z-10 border-l border-border bg-card px-3 py-2.5 text-right font-semibold whitespace-nowrap text-foreground tabular-nums"
                                    >
                                        {{ fmt(row.total_minutes) }}
                                    </td>
                                </tr>

                                <tr
                                    v-if="isExpanded(row.user.id)"
                                    class="bg-muted/20"
                                >
                                    <td
                                        :colspan="report.buckets.length + 3"
                                        class="px-4 py-3"
                                    >
                                        <div class="space-y-3">
                                            <div
                                                v-if="
                                                    mode === 'workspace' &&
                                                    row.projects.length > 0
                                                "
                                                class="flex flex-wrap items-center gap-1.5"
                                            >
                                                <span
                                                    class="text-[11px] font-medium text-muted-foreground"
                                                    >By project:</span
                                                >
                                                <Badge
                                                    v-for="proj in row.projects"
                                                    :key="proj.project_id"
                                                    variant="outline"
                                                    class="gap-1 bg-background text-[11px]"
                                                >
                                                    <span
                                                        class="font-semibold"
                                                        >{{
                                                            proj.project_key
                                                        }}</span
                                                    >
                                                    <span
                                                        class="text-muted-foreground"
                                                        >{{
                                                            fmt(proj.minutes)
                                                        }}</span
                                                    >
                                                </Badge>
                                            </div>

                                            <div class="space-y-1">
                                                <p
                                                    class="text-[11px] font-medium text-muted-foreground"
                                                >
                                                    Issues worked ({{
                                                        row.issues.length
                                                    }})
                                                </p>
                                                <div
                                                    class="grid gap-1.5 sm:grid-cols-2 lg:grid-cols-3"
                                                >
                                                    <button
                                                        v-for="issueItem in row.issues"
                                                        :key="
                                                            issueItem.issue_id
                                                        "
                                                        type="button"
                                                        class="flex items-center justify-between gap-2 rounded-lg border border-border bg-background px-2.5 py-1.5 text-left text-xs transition hover:border-[#B8A6EA] hover:bg-[#EDE8FC]/30"
                                                        @click.stop="
                                                            emit('open-issue', {
                                                                projectId:
                                                                    issueItem.project_id,
                                                                issueId:
                                                                    issueItem.issue_id,
                                                            })
                                                        "
                                                    >
                                                        <span
                                                            class="min-w-0 truncate"
                                                        >
                                                            <span
                                                                class="mr-1.5 font-mono font-semibold text-[#5B4699]"
                                                                >{{
                                                                    issueItem.key
                                                                }}</span
                                                            >
                                                            {{
                                                                issueItem.title
                                                            }}
                                                        </span>
                                                        <span
                                                            class="shrink-0 font-semibold text-foreground tabular-nums"
                                                        >
                                                            {{
                                                                fmt(
                                                                    issueItem.minutes,
                                                                )
                                                            }}
                                                        </span>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>

                        <tfoot>
                            <tr
                                class="border-t-2 border-border bg-muted/50 font-semibold"
                            >
                                <td
                                    class="sticky left-0 z-10 border-r border-border bg-muted/95 px-3 py-2.5"
                                >
                                    Team Total
                                </td>
                                <td class="px-3 py-2.5 text-right">—</td>
                                <td
                                    v-for="bucket in report.buckets"
                                    :key="`tot-${bucket.key}`"
                                    class="px-2.5 py-2.5 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        (report.totals_by_bucket[bucket.key] ??
                                            0) > 0
                                            ? fmt(
                                                  report.totals_by_bucket[
                                                      bucket.key
                                                  ] ?? 0,
                                              )
                                            : '—'
                                    }}
                                </td>
                                <td
                                    class="sticky right-0 z-10 border-l border-border bg-muted/95 px-3 py-2.5 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ fmt(report.summary.total_minutes) }}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <section
                class="overflow-hidden rounded-2xl border border-border bg-card"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-3"
                >
                    <div>
                        <h2 class="text-sm font-semibold">
                            Worklog entries ({{ filteredEntries.length }})
                        </h2>
                        <p
                            v-if="report.entries_truncated"
                            class="text-xs text-amber-700"
                        >
                            Showing latest 500 entries. Export CSV or narrow
                            your date range to inspect older rows.
                        </p>
                    </div>
                    <div class="relative w-full sm:w-64">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="entrySearch"
                            placeholder="Filter by key, member, note…"
                            class="h-8 pl-8 text-xs"
                        />
                    </div>
                </div>

                <div
                    v-if="filteredEntries.length === 0"
                    class="px-4 py-8 text-center text-xs text-muted-foreground"
                >
                    No matching worklog entries.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full border-collapse text-xs">
                        <thead>
                            <tr
                                class="border-b border-border bg-muted/30 text-left text-[11px] font-medium text-muted-foreground"
                            >
                                <th class="px-3 py-2">Date</th>
                                <th class="px-3 py-2">Member</th>
                                <th
                                    v-if="mode === 'workspace'"
                                    class="px-3 py-2"
                                >
                                    Project
                                </th>
                                <th class="px-3 py-2">Issue</th>
                                <th class="px-3 py-2">Phase / Epic</th>
                                <th class="px-3 py-2 text-right">Logged</th>
                                <th class="px-3 py-2">Note</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="entry in filteredEntries"
                                :key="entry.id"
                                class="hover:bg-muted/20"
                            >
                                <td
                                    class="px-3 py-2 font-mono text-[11px] whitespace-nowrap text-muted-foreground"
                                >
                                    {{ entry.logged_at }}
                                </td>
                                <td
                                    class="px-3 py-2 font-medium whitespace-nowrap"
                                >
                                    {{ entry.user.name }}
                                </td>
                                <td
                                    v-if="mode === 'workspace'"
                                    class="px-3 py-2 whitespace-nowrap"
                                >
                                    <Badge
                                        variant="outline"
                                        class="text-[10px]"
                                    >
                                        {{ entry.issue.project_key }}
                                    </Badge>
                                </td>
                                <td class="max-w-xs px-3 py-2">
                                    <button
                                        type="button"
                                        class="flex items-center gap-1.5 text-left hover:underline"
                                        @click="
                                            emit('open-issue', {
                                                projectId:
                                                    entry.issue.project_id,
                                                issueId: entry.issue.id,
                                            })
                                        "
                                    >
                                        <span
                                            class="shrink-0 font-mono font-semibold text-[#5B4699]"
                                        >
                                            {{ entry.issue.key }}
                                        </span>
                                        <Badge
                                            variant="outline"
                                            class="shrink-0 px-1 py-0 text-[9px]"
                                            :class="typeClass(entry.issue.type)"
                                        >
                                            {{ typeLabel(entry.issue.type) }}
                                        </Badge>
                                        <span class="truncate">{{
                                            entry.issue.title
                                        }}</span>
                                    </button>
                                </td>
                                <td
                                    class="px-3 py-2 whitespace-nowrap text-muted-foreground"
                                >
                                    {{ entry.issue.epic?.title ?? '—' }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right font-semibold whitespace-nowrap tabular-nums"
                                >
                                    {{ fmt(entry.minutes) }}
                                </td>
                                <td
                                    class="max-w-sm truncate px-3 py-2 text-muted-foreground"
                                    :title="entry.description ?? ''"
                                >
                                    {{ entry.description || '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>
    </div>
</template>
