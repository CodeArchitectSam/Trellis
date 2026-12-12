<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
    Activity,
    AlertTriangle,
    BarChart3,
    CheckCircle2,
    Clock,
    Download,
    GitCommitHorizontal,
    Layers,
    RefreshCw,
    TrendingDown,
} from '@lucide/vue';
import IssueDetailDrawer from '@/components/issues/IssueDetailDrawer.vue';
import ProjectNav from '@/components/projects/ProjectNav.vue';
import WorklogReportPanel from '@/components/reports/WorklogReportPanel.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { api, apiErrorMessage } from '@/lib/api';
import {
    ISSUE_PRIORITIES,
    ISSUE_TYPES,
    formatDuration,
    priorityLabel,
    sprintStatusLabel,
    typeLabel,
} from '@/lib/board';
import { exportProjectReportCsv } from '@/lib/reports';
import type { BoardProject, ProjectReportData } from '@/types/board';

const props = withDefaults(
    defineProps<{
        project: BoardProject;
        canManage?: boolean;
    }>(),
    {
        canManage: false,
    },
);

const route = useRoute();
const router = useRouter();

const reportTab = ref<'analytics' | 'worklogs'>(
    route.query.tab === 'worklogs' ? 'worklogs' : 'analytics',
);
const worklogPanelRef = ref<InstanceType<typeof WorklogReportPanel> | null>(
    null,
);
const drawerIssueId = ref<number | null>(null);

function setReportTab(tab: 'analytics' | 'worklogs'): void {
    reportTab.value = tab;
    const nextQuery = { ...route.query };

    if (tab === 'worklogs') {
        nextQuery.tab = 'worklogs';
    } else {
        delete nextQuery.tab;
    }

    void router.replace({ query: nextQuery });
}

function onWorklogDrawerOpen(open: boolean): void {
    if (!open) {
        drawerIssueId.value = null;
        void worklogPanelRef.value?.reload();
    }
}

const report = ref<ProjectReportData | null>(null);
const selectedSprintId = ref<string>('');
const metric = ref<'points' | 'issues'>('points');
const windowDays = ref<number>(30);
const loading = ref(false);
const error = ref<string | null>(null);
const hoveredDayIndex = ref<number | null>(null);
const hoveredCfdIndex = ref<number | null>(null);
const hoveredCvrIndex = ref<number | null>(null);

const CHART_W = 640;
const CHART_H = 220;
const PAD_L = 42;
const PAD_R = 16;
const PAD_T = 16;
const PAD_B = 28;
const PLOT_W = CHART_W - PAD_L - PAD_R;
const PLOT_H = CHART_H - PAD_T - PAD_B;

async function load(sprintId?: string): Promise<void> {
    loading.value = true;
    error.value = null;

    try {
        const query: Record<string, string | number> = {
            days: windowDays.value,
        };

        if (sprintId) {
            query.sprint_id = sprintId;
        }

        const response = await api.get<{ data: ProjectReportData }>(
            `/projects/${props.project.id}/reports`,
            { query },
        );
        report.value = response.data;

        if (response.data.burndown !== null) {
            selectedSprintId.value = String(response.data.burndown.sprint.id);
        }
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}

function setWindowDays(days: number): void {
    if (windowDays.value === days) {
        return;
    }

    windowDays.value = days;
    hoveredCfdIndex.value = null;
    hoveredCvrIndex.value = null;
    void load(selectedSprintId.value || undefined);
}

function downloadCsv(): void {
    if (report.value !== null) {
        exportProjectReportCsv(props.project, report.value);
    }
}

function onSprintChange(event: Event): void {
    const id = (event.target as HTMLSelectElement).value;
    selectedSprintId.value = id;
    hoveredDayIndex.value = null;
    void load(id);
}

const donePercent = computed(() => {
    const summary = report.value?.summary;

    if (!summary || summary.total_issues === 0) {
        return 0;
    }

    return Math.round((summary.by_category.done / summary.total_issues) * 100);
});

const burndownSeries = computed(() => {
    const burndown = report.value?.burndown;

    if (!burndown || burndown.days.length === 0) {
        return null;
    }

    const usePoints = metric.value === 'points';
    const maxRaw = Math.max(
        1,
        ...burndown.days.map((day) =>
            Math.max(
                usePoints ? day.ideal_points : day.ideal_issues,
                usePoints ? (day.actual_points ?? 0) : (day.actual_issues ?? 0),
            ),
        ),
    );
    const maxY = Math.ceil(maxRaw * 1.1);
    const count = burndown.days.length;

    const xAt = (index: number): number =>
        count <= 1
            ? PAD_L + PLOT_W / 2
            : PAD_L + (index / (count - 1)) * PLOT_W;

    const yAt = (value: number): number =>
        PAD_T + PLOT_H - (value / maxY) * PLOT_H;

    const idealPoints = burndown.days
        .map((day, index) => {
            const val = usePoints ? day.ideal_points : day.ideal_issues;

            return `${xAt(index).toFixed(1)},${yAt(val).toFixed(1)}`;
        })
        .join(' ');

    const actualCoords = burndown.days
        .map((day, index) => {
            const val = usePoints ? day.actual_points : day.actual_issues;

            if (val === null) {
                return null;
            }

            return {
                index,
                date: day.date,
                value: val,
                ideal: usePoints ? day.ideal_points : day.ideal_issues,
                x: xAt(index),
                y: yAt(val),
            };
        })
        .filter((item): item is NonNullable<typeof item> => item !== null);

    const actualPoints = actualCoords
        .map((pt) => `${pt.x.toFixed(1)},${pt.y.toFixed(1)}`)
        .join(' ');

    const yTicks = [0, 0.25, 0.5, 0.75, 1].map((fraction) => ({
        value: Math.round(maxY * fraction),
        y: yAt(maxY * fraction),
    }));

    return {
        maxY,
        idealPoints,
        actualPoints,
        actualCoords,
        yTicks,
        firstDate: burndown.days[0]?.date ?? '',
        midDate: burndown.days[Math.floor((count - 1) / 2)]?.date ?? '',
        lastDate: burndown.days[count - 1]?.date ?? '',
    };
});

const hoveredPoint = computed(() => {
    if (hoveredDayIndex.value === null || burndownSeries.value === null) {
        return null;
    }

    return (
        burndownSeries.value.actualCoords.find(
            (pt) => pt.index === hoveredDayIndex.value,
        ) ?? null
    );
});

const velocityChart = computed(() => {
    const sprints = report.value?.velocity.sprints ?? [];

    if (sprints.length === 0) {
        return null;
    }

    const usePoints = metric.value === 'points';
    const avg = usePoints
        ? (report.value?.velocity.average_points ?? 0)
        : (report.value?.velocity.average_issues ?? 0);

    const maxRaw = Math.max(
        1,
        avg,
        ...sprints.map((s) => (usePoints ? s.total_points : s.total_issues)),
    );
    const maxY = Math.ceil(maxRaw * 1.15);
    const groupW = PLOT_W / sprints.length;
    const barW = Math.min(26, Math.max(10, groupW * 0.28));

    const yAt = (value: number): number =>
        PAD_T + PLOT_H - (value / maxY) * PLOT_H;

    const bars = sprints.map((sprint, index) => {
        const committed = usePoints ? sprint.total_points : sprint.total_issues;
        const completed = usePoints
            ? sprint.completed_points
            : sprint.completed_issues;
        const centerX = PAD_L + groupW * index + groupW / 2;

        return {
            id: sprint.id,
            name: sprint.name,
            status: sprint.status,
            committed,
            completed,
            committedX: centerX - barW - 2,
            completedX: centerX + 2,
            barW,
            committedY: yAt(committed),
            committedH: PAD_T + PLOT_H - yAt(committed),
            completedY: yAt(completed),
            completedH: PAD_T + PLOT_H - yAt(completed),
            labelX: centerX,
        };
    });

    const yTicks = [0, 0.5, 1].map((fraction) => ({
        value: Math.round(maxY * fraction),
        y: yAt(maxY * fraction),
    }));

    return {
        bars,
        yTicks,
        avg,
        avgY: yAt(avg),
    };
});

const cfdChart = computed(() => {
    const days = report.value?.cumulative_flow ?? [];

    if (days.length === 0) {
        return null;
    }

    const maxTotal = Math.max(1, ...days.map((d) => d.total));
    const maxY = Math.ceil(maxTotal * 1.1);
    const count = days.length;
    const baseY = PAD_T + PLOT_H;

    const xAt = (index: number): number =>
        count <= 1
            ? PAD_L + PLOT_W / 2
            : PAD_L + (index / (count - 1)) * PLOT_W;

    const yAt = (value: number): number =>
        PAD_T + PLOT_H - (value / maxY) * PLOT_H;

    const points = days.map((day, index) => {
        const doneTop = day.done;
        const inProgressTop = day.done + day.in_progress;
        const todoTop = day.total;

        return {
            index,
            ...day,
            x: xAt(index),
            yDone: yAt(doneTop),
            yInProgress: yAt(inProgressTop),
            yTodo: yAt(todoTop),
        };
    });

    const polygonFor = (
        upper: { x: number; y: number }[],
        lower: { x: number; y: number }[],
    ): string =>
        [
            ...upper.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`),
            ...[...lower]
                .reverse()
                .map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`),
        ].join(' ');

    const baseline = points.map((p) => ({ x: p.x, y: baseY }));
    const doneTops = points.map((p) => ({ x: p.x, y: p.yDone }));
    const inProgressTops = points.map((p) => ({ x: p.x, y: p.yInProgress }));
    const todoTops = points.map((p) => ({ x: p.x, y: p.yTodo }));

    const yTicks = [0, 0.5, 1].map((fraction) => ({
        value: Math.round(maxY * fraction),
        y: yAt(maxY * fraction),
    }));

    return {
        points,
        doneArea: polygonFor(doneTops, baseline),
        inProgressArea: polygonFor(inProgressTops, doneTops),
        todoArea: polygonFor(todoTops, inProgressTops),
        yTicks,
        firstDate: days[0]?.date ?? '',
        midDate: days[Math.floor((count - 1) / 2)]?.date ?? '',
        lastDate: days[count - 1]?.date ?? '',
    };
});

const hoveredCfd = computed(() => {
    if (hoveredCfdIndex.value === null || cfdChart.value === null) {
        return null;
    }

    return cfdChart.value.points[hoveredCfdIndex.value] ?? null;
});

const cvrChart = computed(() => {
    const days = report.value?.created_vs_resolved?.days ?? [];

    if (days.length === 0) {
        return null;
    }

    const maxRaw = Math.max(
        1,
        ...days.map((d) =>
            Math.max(d.cumulative_created, d.cumulative_resolved),
        ),
    );
    const maxY = Math.ceil(maxRaw * 1.1);
    const count = days.length;

    const xAt = (index: number): number =>
        count <= 1
            ? PAD_L + PLOT_W / 2
            : PAD_L + (index / (count - 1)) * PLOT_W;

    const yAt = (value: number): number =>
        PAD_T + PLOT_H - (value / maxY) * PLOT_H;

    const points = days.map((day, index) => ({
        index,
        ...day,
        x: xAt(index),
        yCreated: yAt(day.cumulative_created),
        yResolved: yAt(day.cumulative_resolved),
    }));

    const createdLine = points
        .map((p) => `${p.x.toFixed(1)},${p.yCreated.toFixed(1)}`)
        .join(' ');
    const resolvedLine = points
        .map((p) => `${p.x.toFixed(1)},${p.yResolved.toFixed(1)}`)
        .join(' ');

    const yTicks = [0, 0.5, 1].map((fraction) => ({
        value: Math.round(maxY * fraction),
        y: yAt(maxY * fraction),
    }));

    return {
        points,
        createdLine,
        resolvedLine,
        yTicks,
        firstDate: days[0]?.date ?? '',
        midDate: days[Math.floor((count - 1) / 2)]?.date ?? '',
        lastDate: days[count - 1]?.date ?? '',
    };
});

const hoveredCvr = computed(() => {
    if (hoveredCvrIndex.value === null || cvrChart.value === null) {
        return null;
    }

    return cvrChart.value.points[hoveredCvrIndex.value] ?? null;
});

const maxCycleBucketCount = computed<number>(() =>
    Math.max(
        1,
        ...(report.value?.flow_metrics?.cycle_time_distribution ?? []).map(
            (b) => b.count,
        ),
    ),
);

const maxAgingDays = computed<number>(() =>
    Math.max(
        1,
        ...(report.value?.flow_metrics?.status_aging ?? []).map(
            (s) => s.avg_days,
        ),
    ),
);

onMounted(() => {
    void load();
});
</script>

<template>
    <div class="flex flex-1 flex-col gap-5 p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h1 class="truncate text-xl font-semibold">
                        {{ project.name }}
                    </h1>
                    <Badge variant="secondary">{{ project.key }}</Badge>
                </div>
                <p class="mt-1 text-sm text-muted-foreground">
                    Sprint burndown, delivery velocity, and team workload
                    insights.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <ProjectNav
                    :project-id="project.id"
                    active="reports"
                    :can-manage="canManage"
                />

                <div
                    class="inline-flex rounded-xl border border-border bg-card/60 p-1 text-xs"
                    aria-label="Report sections"
                >
                    <button
                        type="button"
                        class="rounded-lg px-2.5 py-1 font-medium transition"
                        :class="
                            reportTab === 'analytics'
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="setReportTab('analytics')"
                    >
                        Analytics
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 font-medium transition"
                        :class="
                            reportTab === 'worklogs'
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="setReportTab('worklogs')"
                    >
                        <Clock class="size-3.5" />
                        Worklog Timesheet
                    </button>
                </div>

                <template v-if="reportTab === 'analytics'">
                    <div
                        class="inline-flex rounded-xl border border-border bg-card/60 p-1 text-xs"
                        aria-label="Report time window"
                    >
                        <button
                            v-for="days in [14, 30, 60, 90]"
                            :key="days"
                            type="button"
                            class="rounded-lg px-2 py-1 font-medium transition"
                            :class="
                                windowDays === days
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="setWindowDays(days)"
                        >
                            {{ days }}d
                        </button>
                    </div>

                    <div
                        class="inline-flex rounded-xl border border-border bg-card/60 p-1 text-xs"
                    >
                        <button
                            type="button"
                            class="rounded-lg px-2.5 py-1 font-medium transition"
                            :class="
                                metric === 'points'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="metric = 'points'"
                        >
                            Story points
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-2.5 py-1 font-medium transition"
                            :class="
                                metric === 'issues'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="metric = 'issues'"
                        >
                            Issue count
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
                        @click="load(selectedSprintId || undefined)"
                    >
                        <RefreshCw
                            class="size-4"
                            :class="{ 'animate-spin': loading }"
                        />
                        Refresh
                    </Button>
                </template>
            </div>
        </div>

        <WorklogReportPanel
            v-if="reportTab === 'worklogs'"
            ref="worklogPanelRef"
            mode="project"
            :project-id="project.id"
            :scope-slug="project.key.toLowerCase()"
            :scope-title="`${project.key} · ${project.name}`"
            @open-issue="(payload) => (drawerIssueId = payload.issueId)"
        />

        <div v-else-if="loading && report === null" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Skeleton v-for="i in 4" :key="i" class="h-24 w-full" />
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
                <Skeleton class="h-72 w-full" />
                <Skeleton class="h-72 w-full" />
            </div>
        </div>

        <div
            v-else-if="error"
            class="flex flex-1 flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border p-8 text-center"
        >
            <p class="text-sm font-medium">Unable to load reports</p>
            <p class="max-w-md text-sm text-muted-foreground">{{ error }}</p>
            <Button size="sm" variant="outline" @click="load()">
                <RefreshCw class="size-4" />
                Try again
            </Button>
        </div>

        <template v-else-if="reportTab === 'analytics' && report !== null">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl border border-border bg-card p-4">
                    <p class="text-xs font-medium text-muted-foreground">
                        Total issues
                    </p>
                    <p class="mt-2 text-2xl font-semibold">
                        {{ report.summary.total_issues }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ report.summary.by_category.in_progress }} in progress
                    </p>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4">
                    <p class="text-xs font-medium text-muted-foreground">
                        Completion rate
                    </p>
                    <p
                        class="mt-2 flex items-center gap-2 text-2xl font-semibold"
                    >
                        {{ donePercent }}%
                        <CheckCircle2 class="size-5 text-emerald-500" />
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ report.summary.by_category.done }} issues in Done
                    </p>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4">
                    <p class="text-xs font-medium text-muted-foreground">
                        Overdue issues
                    </p>
                    <p
                        class="mt-2 flex items-center gap-2 text-2xl font-semibold"
                    >
                        {{ report.summary.overdue_count }}
                        <AlertTriangle
                            v-if="report.summary.overdue_count > 0"
                            class="size-5 text-red-500"
                        />
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Past due date &amp; not done
                    </p>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4">
                    <p class="text-xs font-medium text-muted-foreground">
                        Average velocity
                    </p>
                    <p class="mt-2 text-2xl font-semibold">
                        {{
                            metric === 'points'
                                ? `${report.velocity.average_points} pts`
                                : `${report.velocity.average_issues} issues`
                        }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Per completed sprint
                    </p>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <section class="rounded-2xl border border-border bg-card p-4">
                    <div
                        class="mb-3 flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex items-center gap-2">
                            <TrendingDown class="size-4 text-[#5B4699]" />
                            <h2 class="text-sm font-semibold">
                                Sprint burndown
                            </h2>
                        </div>

                        <select
                            v-if="report.sprints.length > 0"
                            :value="selectedSprintId"
                            class="h-8 rounded-md border border-input bg-background px-2 text-xs"
                            aria-label="Select sprint for burndown"
                            @change="onSprintChange"
                        >
                            <option
                                v-for="sprint in report.sprints"
                                :key="sprint.id"
                                :value="String(sprint.id)"
                            >
                                {{ sprint.name }} ({{
                                    sprintStatusLabel(sprint.status)
                                }})
                            </option>
                        </select>
                    </div>

                    <div
                        v-if="burndownSeries === null"
                        class="flex h-52 items-center justify-center rounded-xl border border-dashed border-border text-xs text-muted-foreground"
                    >
                        Create a sprint and assign issues to view burndown.
                    </div>

                    <div v-else class="space-y-2">
                        <svg
                            :viewBox="`0 0 ${CHART_W} ${CHART_H}`"
                            class="h-56 w-full overflow-visible"
                            role="img"
                            aria-label="Sprint burndown chart"
                        >
                            <g
                                v-for="tick in burndownSeries.yTicks"
                                :key="tick.value"
                            >
                                <line
                                    :x1="PAD_L"
                                    :x2="CHART_W - PAD_R"
                                    :y1="tick.y"
                                    :y2="tick.y"
                                    stroke="currentColor"
                                    stroke-opacity="0.1"
                                />
                                <text
                                    :x="PAD_L - 8"
                                    :y="tick.y + 3"
                                    text-anchor="end"
                                    class="fill-muted-foreground text-[10px]"
                                >
                                    {{ tick.value }}
                                </text>
                            </g>

                            <polyline
                                fill="none"
                                stroke="#A8A29E"
                                stroke-width="2"
                                stroke-dasharray="5 5"
                                :points="burndownSeries.idealPoints"
                            />

                            <polyline
                                v-if="burndownSeries.actualPoints !== ''"
                                fill="none"
                                stroke="#5B4699"
                                stroke-width="2.5"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                :points="burndownSeries.actualPoints"
                            />

                            <circle
                                v-for="pt in burndownSeries.actualCoords"
                                :key="pt.date"
                                :cx="pt.x"
                                :cy="pt.y"
                                :r="hoveredDayIndex === pt.index ? 5 : 3"
                                fill="#5B4699"
                                class="cursor-pointer transition-all"
                                @mouseenter="hoveredDayIndex = pt.index"
                                @mouseleave="hoveredDayIndex = null"
                            >
                                <title>
                                    {{ pt.date }}: {{ pt.value }} remaining
                                    (ideal {{ pt.ideal }})
                                </title>
                            </circle>

                            <text
                                :x="PAD_L"
                                :y="CHART_H - 6"
                                class="fill-muted-foreground text-[10px]"
                            >
                                {{ burndownSeries.firstDate }}
                            </text>
                            <text
                                :x="PAD_L + PLOT_W / 2"
                                :y="CHART_H - 6"
                                text-anchor="middle"
                                class="fill-muted-foreground text-[10px]"
                            >
                                {{ burndownSeries.midDate }}
                            </text>
                            <text
                                :x="CHART_W - PAD_R"
                                :y="CHART_H - 6"
                                text-anchor="end"
                                class="fill-muted-foreground text-[10px]"
                            >
                                {{ burndownSeries.lastDate }}
                            </text>
                        </svg>

                        <div
                            class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                        >
                            <div class="flex items-center gap-4">
                                <span class="flex items-center gap-1.5">
                                    <span
                                        class="inline-block h-0.5 w-4 border-t-2 border-dashed border-[#A8A29E]"
                                    />
                                    Ideal
                                </span>
                                <span class="flex items-center gap-1.5">
                                    <span
                                        class="inline-block h-0.5 w-4 bg-[#5B4699]"
                                    />
                                    Actual remaining
                                </span>
                            </div>
                            <span v-if="hoveredPoint !== null">
                                {{ hoveredPoint.date }}:
                                <strong class="text-foreground">{{
                                    hoveredPoint.value
                                }}</strong>
                                remaining
                            </span>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-border bg-card p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <BarChart3 class="size-4 text-[#5B4699]" />
                            <h2 class="text-sm font-semibold">
                                Sprint velocity
                            </h2>
                        </div>
                        <span class="text-xs text-muted-foreground">
                            Avg:
                            {{
                                metric === 'points'
                                    ? `${report.velocity.average_points} pts`
                                    : `${report.velocity.average_issues} issues`
                            }}
                        </span>
                    </div>

                    <div
                        v-if="velocityChart === null"
                        class="flex h-52 items-center justify-center rounded-xl border border-dashed border-border text-xs text-muted-foreground"
                    >
                        Start or complete sprints to track velocity over time.
                    </div>

                    <div v-else class="space-y-2">
                        <svg
                            :viewBox="`0 0 ${CHART_W} ${CHART_H}`"
                            class="h-56 w-full overflow-visible"
                            role="img"
                            aria-label="Sprint velocity chart"
                        >
                            <g
                                v-for="tick in velocityChart.yTicks"
                                :key="tick.value"
                            >
                                <line
                                    :x1="PAD_L"
                                    :x2="CHART_W - PAD_R"
                                    :y1="tick.y"
                                    :y2="tick.y"
                                    stroke="currentColor"
                                    stroke-opacity="0.1"
                                />
                                <text
                                    :x="PAD_L - 8"
                                    :y="tick.y + 3"
                                    text-anchor="end"
                                    class="fill-muted-foreground text-[10px]"
                                >
                                    {{ tick.value }}
                                </text>
                            </g>

                            <line
                                v-if="velocityChart.avg > 0"
                                :x1="PAD_L"
                                :x2="CHART_W - PAD_R"
                                :y1="velocityChart.avgY"
                                :y2="velocityChart.avgY"
                                stroke="#22c55e"
                                stroke-width="1.5"
                                stroke-dasharray="4 4"
                            />

                            <g v-for="bar in velocityChart.bars" :key="bar.id">
                                <rect
                                    :x="bar.committedX"
                                    :y="bar.committedY"
                                    :width="bar.barW"
                                    :height="Math.max(2, bar.committedH)"
                                    rx="3"
                                    fill="#D8CCF8"
                                >
                                    <title>
                                        {{ bar.name }} committed:
                                        {{ bar.committed }}
                                    </title>
                                </rect>
                                <rect
                                    :x="bar.completedX"
                                    :y="bar.completedY"
                                    :width="bar.barW"
                                    :height="Math.max(2, bar.completedH)"
                                    rx="3"
                                    fill="#5B4699"
                                >
                                    <title>
                                        {{ bar.name }} completed:
                                        {{ bar.completed }}
                                    </title>
                                </rect>
                                <text
                                    :x="bar.labelX"
                                    :y="CHART_H - 6"
                                    text-anchor="middle"
                                    class="fill-muted-foreground text-[10px]"
                                >
                                    {{
                                        bar.name.length > 14
                                            ? `${bar.name.slice(0, 12)}…`
                                            : bar.name
                                    }}
                                </text>
                            </g>
                        </svg>

                        <div
                            class="flex flex-wrap items-center gap-4 text-xs text-muted-foreground"
                        >
                            <span class="flex items-center gap-1.5">
                                <span
                                    class="inline-block size-2.5 rounded-xs bg-[#D8CCF8]"
                                />
                                Committed
                            </span>
                            <span class="flex items-center gap-1.5">
                                <span
                                    class="inline-block size-2.5 rounded-xs bg-[#5B4699]"
                                />
                                Completed
                            </span>
                            <span class="flex items-center gap-1.5">
                                <span
                                    class="inline-block h-0.5 w-4 border-t-2 border-dashed border-emerald-500"
                                />
                                Completed average
                            </span>
                        </div>
                    </div>
                </section>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <section class="rounded-2xl border border-border bg-card p-4">
                    <div
                        class="mb-3 flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex items-center gap-2">
                            <Layers class="size-4 text-[#5B4699]" />
                            <h2 class="text-sm font-semibold">
                                Cumulative flow ({{ windowDays }}d)
                            </h2>
                        </div>
                        <span class="text-xs text-muted-foreground">
                            WIP &amp; completion trend
                        </span>
                    </div>

                    <div
                        v-if="cfdChart === null"
                        class="flex h-52 items-center justify-center rounded-xl border border-dashed border-border text-xs text-muted-foreground"
                    >
                        No flow history available yet.
                    </div>

                    <div v-else class="space-y-2">
                        <svg
                            :viewBox="`0 0 ${CHART_W} ${CHART_H}`"
                            class="h-56 w-full overflow-visible"
                            role="img"
                            aria-label="Cumulative flow diagram"
                        >
                            <g
                                v-for="tick in cfdChart.yTicks"
                                :key="tick.value"
                            >
                                <line
                                    :x1="PAD_L"
                                    :x2="CHART_W - PAD_R"
                                    :y1="tick.y"
                                    :y2="tick.y"
                                    stroke="currentColor"
                                    stroke-opacity="0.1"
                                />
                                <text
                                    :x="PAD_L - 8"
                                    :y="tick.y + 3"
                                    text-anchor="end"
                                    class="fill-muted-foreground text-[10px]"
                                >
                                    {{ tick.value }}
                                </text>
                            </g>

                            <polygon
                                :points="cfdChart.todoArea"
                                fill="#94a3b8"
                                fill-opacity="0.35"
                            />
                            <polygon
                                :points="cfdChart.inProgressArea"
                                fill="#0ea5e9"
                                fill-opacity="0.45"
                            />
                            <polygon
                                :points="cfdChart.doneArea"
                                fill="#10b981"
                                fill-opacity="0.55"
                            />

                            <line
                                v-if="hoveredCfd !== null"
                                :x1="hoveredCfd.x"
                                :x2="hoveredCfd.x"
                                :y1="PAD_T"
                                :y2="PAD_T + PLOT_H"
                                stroke="#5B4699"
                                stroke-dasharray="3 3"
                                stroke-width="1.5"
                            />

                            <rect
                                v-for="pt in cfdChart.points"
                                :key="pt.date"
                                :x="
                                    pt.x -
                                    PLOT_W /
                                        Math.max(1, cfdChart.points.length * 2)
                                "
                                :y="PAD_T"
                                :width="
                                    PLOT_W / Math.max(1, cfdChart.points.length)
                                "
                                :height="PLOT_H"
                                fill="transparent"
                                @mouseenter="hoveredCfdIndex = pt.index"
                                @mouseleave="hoveredCfdIndex = null"
                            />

                            <text
                                :x="PAD_L"
                                :y="CHART_H - 6"
                                class="fill-muted-foreground text-[10px]"
                            >
                                {{ cfdChart.firstDate }}
                            </text>
                            <text
                                :x="PAD_L + PLOT_W / 2"
                                :y="CHART_H - 6"
                                text-anchor="middle"
                                class="fill-muted-foreground text-[10px]"
                            >
                                {{ cfdChart.midDate }}
                            </text>
                            <text
                                :x="CHART_W - PAD_R"
                                :y="CHART_H - 6"
                                text-anchor="end"
                                class="fill-muted-foreground text-[10px]"
                            >
                                {{ cfdChart.lastDate }}
                            </text>
                        </svg>

                        <div
                            class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                        >
                            <div class="flex items-center gap-4">
                                <span class="flex items-center gap-1.5">
                                    <span
                                        class="inline-block size-2.5 rounded-xs bg-emerald-500/70"
                                    />
                                    Done
                                </span>
                                <span class="flex items-center gap-1.5">
                                    <span
                                        class="inline-block size-2.5 rounded-xs bg-sky-500/60"
                                    />
                                    In progress
                                </span>
                                <span class="flex items-center gap-1.5">
                                    <span
                                        class="inline-block size-2.5 rounded-xs bg-slate-400/60"
                                    />
                                    To do
                                </span>
                            </div>
                            <span
                                v-if="hoveredCfd !== null"
                                class="font-medium text-foreground"
                            >
                                {{ hoveredCfd.date }} · Done
                                {{ hoveredCfd.done }}, In progress
                                {{ hoveredCfd.in_progress }}, To do
                                {{ hoveredCfd.todo }}
                            </span>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-border bg-card p-4">
                    <div
                        class="mb-3 flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex items-center gap-2">
                            <GitCommitHorizontal
                                class="size-4 text-[#5B4699]"
                            />
                            <h2 class="text-sm font-semibold">
                                Created vs resolved ({{ windowDays }}d)
                            </h2>
                        </div>
                        <span
                            v-if="report.created_vs_resolved"
                            class="text-xs text-muted-foreground"
                        >
                            +{{ report.created_vs_resolved.total_created }}
                            created ·
                            {{ report.created_vs_resolved.total_resolved }}
                            resolved
                        </span>
                    </div>

                    <div
                        v-if="cvrChart === null"
                        class="flex h-52 items-center justify-center rounded-xl border border-dashed border-border text-xs text-muted-foreground"
                    >
                        No issue creation history available yet.
                    </div>

                    <div v-else class="space-y-2">
                        <svg
                            :viewBox="`0 0 ${CHART_W} ${CHART_H}`"
                            class="h-56 w-full overflow-visible"
                            role="img"
                            aria-label="Created vs resolved issues chart"
                        >
                            <g
                                v-for="tick in cvrChart.yTicks"
                                :key="tick.value"
                            >
                                <line
                                    :x1="PAD_L"
                                    :x2="CHART_W - PAD_R"
                                    :y1="tick.y"
                                    :y2="tick.y"
                                    stroke="currentColor"
                                    stroke-opacity="0.1"
                                />
                                <text
                                    :x="PAD_L - 8"
                                    :y="tick.y + 3"
                                    text-anchor="end"
                                    class="fill-muted-foreground text-[10px]"
                                >
                                    {{ tick.value }}
                                </text>
                            </g>

                            <polyline
                                fill="none"
                                stroke="#f43f5e"
                                stroke-width="2.2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                :points="cvrChart.createdLine"
                            />
                            <polyline
                                fill="none"
                                stroke="#10b981"
                                stroke-width="2.2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                :points="cvrChart.resolvedLine"
                            />

                            <template v-if="hoveredCvr !== null">
                                <line
                                    :x1="hoveredCvr.x"
                                    :x2="hoveredCvr.x"
                                    :y1="PAD_T"
                                    :y2="PAD_T + PLOT_H"
                                    stroke="#5B4699"
                                    stroke-dasharray="3 3"
                                    stroke-width="1.5"
                                />
                                <circle
                                    :cx="hoveredCvr.x"
                                    :cy="hoveredCvr.yCreated"
                                    r="4"
                                    fill="#f43f5e"
                                />
                                <circle
                                    :cx="hoveredCvr.x"
                                    :cy="hoveredCvr.yResolved"
                                    r="4"
                                    fill="#10b981"
                                />
                            </template>

                            <rect
                                v-for="pt in cvrChart.points"
                                :key="pt.date"
                                :x="
                                    pt.x -
                                    PLOT_W /
                                        Math.max(1, cvrChart.points.length * 2)
                                "
                                :y="PAD_T"
                                :width="
                                    PLOT_W / Math.max(1, cvrChart.points.length)
                                "
                                :height="PLOT_H"
                                fill="transparent"
                                @mouseenter="hoveredCvrIndex = pt.index"
                                @mouseleave="hoveredCvrIndex = null"
                            />

                            <text
                                :x="PAD_L"
                                :y="CHART_H - 6"
                                class="fill-muted-foreground text-[10px]"
                            >
                                {{ cvrChart.firstDate }}
                            </text>
                            <text
                                :x="PAD_L + PLOT_W / 2"
                                :y="CHART_H - 6"
                                text-anchor="middle"
                                class="fill-muted-foreground text-[10px]"
                            >
                                {{ cvrChart.midDate }}
                            </text>
                            <text
                                :x="CHART_W - PAD_R"
                                :y="CHART_H - 6"
                                text-anchor="end"
                                class="fill-muted-foreground text-[10px]"
                            >
                                {{ cvrChart.lastDate }}
                            </text>
                        </svg>

                        <div
                            class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                        >
                            <div class="flex items-center gap-4">
                                <span class="flex items-center gap-1.5">
                                    <span
                                        class="inline-block h-0.5 w-4 bg-rose-500"
                                    />
                                    Created
                                </span>
                                <span class="flex items-center gap-1.5">
                                    <span
                                        class="inline-block h-0.5 w-4 bg-emerald-500"
                                    />
                                    Resolved
                                </span>
                            </div>
                            <span
                                v-if="hoveredCvr !== null"
                                class="font-medium text-foreground"
                            >
                                {{ hoveredCvr.date }} · Created
                                {{ hoveredCvr.cumulative_created }} (+{{
                                    hoveredCvr.created
                                }}), Resolved
                                {{ hoveredCvr.cumulative_resolved }} (+{{
                                    hoveredCvr.resolved
                                }})
                            </span>
                        </div>
                    </div>
                </section>
            </div>

            <div v-if="report.flow_metrics" class="grid gap-4 lg:grid-cols-2">
                <section class="rounded-2xl border border-border bg-card p-4">
                    <div
                        class="mb-3 flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex items-center gap-2">
                            <Activity class="size-4 text-[#5B4699]" />
                            <h2 class="text-sm font-semibold">
                                Cycle &amp; lead time
                            </h2>
                        </div>
                        <span class="text-xs text-muted-foreground">
                            {{ report.flow_metrics.completed_sample_count }}
                            completed issues
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                        <div class="rounded-xl bg-muted/40 p-2.5">
                            <p class="text-[11px] text-muted-foreground">
                                Avg cycle
                            </p>
                            <p class="mt-0.5 text-lg font-semibold">
                                {{ report.flow_metrics.avg_cycle_time_days }}d
                            </p>
                        </div>
                        <div class="rounded-xl bg-muted/40 p-2.5">
                            <p class="text-[11px] text-muted-foreground">
                                Median cycle
                            </p>
                            <p class="mt-0.5 text-lg font-semibold">
                                {{
                                    report.flow_metrics.median_cycle_time_days
                                }}d
                            </p>
                        </div>
                        <div class="rounded-xl bg-muted/40 p-2.5">
                            <p class="text-[11px] text-muted-foreground">
                                Avg lead
                            </p>
                            <p class="mt-0.5 text-lg font-semibold">
                                {{ report.flow_metrics.avg_lead_time_days }}d
                            </p>
                        </div>
                        <div class="rounded-xl bg-muted/40 p-2.5">
                            <p class="text-[11px] text-muted-foreground">
                                Median lead
                            </p>
                            <p class="mt-0.5 text-lg font-semibold">
                                {{ report.flow_metrics.median_lead_time_days }}d
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 space-y-2">
                        <p class="text-xs font-medium text-muted-foreground">
                            Cycle time distribution
                        </p>
                        <div
                            v-for="bucket in report.flow_metrics
                                .cycle_time_distribution"
                            :key="bucket.label"
                            class="flex items-center gap-2 text-xs"
                        >
                            <span class="w-12 text-muted-foreground">
                                {{ bucket.label }}
                            </span>
                            <div
                                class="h-2 flex-1 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-[#5B4699]"
                                    :style="{
                                        width: `${
                                            bucket.count > 0
                                                ? (bucket.count /
                                                      maxCycleBucketCount) *
                                                  100
                                                : 0
                                        }%`,
                                    }"
                                />
                            </div>
                            <span class="w-8 text-right font-medium">
                                {{ bucket.count }}
                            </span>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-border bg-card p-4">
                    <div
                        class="mb-3 flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2 class="text-sm font-semibold">
                            WIP &amp; status aging
                        </h2>
                        <span class="text-xs text-muted-foreground">
                            Average days open per stage
                        </span>
                    </div>

                    <div
                        v-if="report.flow_metrics.status_aging.length === 0"
                        class="py-8 text-center text-xs text-muted-foreground"
                    >
                        No active non-done workflow statuses configured.
                    </div>

                    <div v-else class="space-y-2.5">
                        <div
                            v-for="stage in report.flow_metrics.status_aging"
                            :key="stage.status_id"
                            class="space-y-1"
                        >
                            <div
                                class="flex items-center justify-between text-xs"
                            >
                                <span
                                    class="flex items-center gap-1.5 font-medium"
                                >
                                    <span
                                        class="size-2 rounded-full"
                                        :style="{
                                            backgroundColor: stage.color,
                                        }"
                                    />
                                    {{ stage.name }}
                                    <span class="text-muted-foreground">
                                        ({{ stage.issue_count }})
                                    </span>
                                </span>
                                <span class="text-muted-foreground">
                                    avg {{ stage.avg_days }}d · max
                                    {{ stage.max_days }}d
                                </span>
                            </div>
                            <div
                                class="h-1.5 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full transition-all"
                                    :style="{
                                        width: `${
                                            stage.avg_days > 0
                                                ? (stage.avg_days /
                                                      maxAgingDays) *
                                                  100
                                                : 0
                                        }%`,
                                        backgroundColor: stage.color,
                                    }"
                                />
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <section class="rounded-2xl border border-border bg-card p-4">
                    <h2 class="text-sm font-semibold">Issue breakdown</h2>

                    <div class="mt-3 space-y-4">
                        <div>
                            <div
                                class="mb-1.5 flex justify-between text-xs text-muted-foreground"
                            >
                                <span
                                    >To do:
                                    {{ report.summary.by_category.todo }}</span
                                >
                                <span
                                    >In progress:
                                    {{
                                        report.summary.by_category.in_progress
                                    }}</span
                                >
                                <span
                                    >Done:
                                    {{ report.summary.by_category.done }}</span
                                >
                            </div>
                            <div
                                class="flex h-2.5 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="bg-slate-400"
                                    :style="{
                                        width: `${
                                            report.summary.total_issues
                                                ? (report.summary.by_category
                                                      .todo /
                                                      report.summary
                                                          .total_issues) *
                                                  100
                                                : 0
                                        }%`,
                                    }"
                                />
                                <div
                                    class="bg-sky-500"
                                    :style="{
                                        width: `${
                                            report.summary.total_issues
                                                ? (report.summary.by_category
                                                      .in_progress /
                                                      report.summary
                                                          .total_issues) *
                                                  100
                                                : 0
                                        }%`,
                                    }"
                                />
                                <div
                                    class="bg-emerald-500"
                                    :style="{
                                        width: `${
                                            report.summary.total_issues
                                                ? (report.summary.by_category
                                                      .done /
                                                      report.summary
                                                          .total_issues) *
                                                  100
                                                : 0
                                        }%`,
                                    }"
                                />
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <p
                                    class="text-xs font-medium text-muted-foreground"
                                >
                                    By type
                                </p>
                                <div
                                    v-for="type in ISSUE_TYPES"
                                    :key="type"
                                    class="flex items-center justify-between text-xs"
                                >
                                    <span>{{ typeLabel(type) }}</span>
                                    <span class="font-medium">{{
                                        report.summary.by_type[type] ?? 0
                                    }}</span>
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <p
                                    class="text-xs font-medium text-muted-foreground"
                                >
                                    By priority
                                </p>
                                <div
                                    v-for="priority in ISSUE_PRIORITIES"
                                    :key="priority"
                                    class="flex items-center justify-between text-xs"
                                >
                                    <span>{{ priorityLabel(priority) }}</span>
                                    <span class="font-medium">{{
                                        report.summary.by_priority[priority] ??
                                        0
                                    }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-border bg-card p-4">
                    <h2 class="text-sm font-semibold">Team workload</h2>
                    <div
                        v-if="report.summary.workload.length === 0"
                        class="py-8 text-center text-xs text-muted-foreground"
                    >
                        No issues in this project yet.
                    </div>
                    <div v-else class="mt-3 space-y-2.5">
                        <div
                            v-for="row in report.summary.workload"
                            :key="row.assignee_id ?? 'unassigned'"
                            class="space-y-1"
                        >
                            <div
                                class="flex items-center justify-between text-xs"
                            >
                                <span class="font-medium">{{ row.name }}</span>
                                <span class="text-muted-foreground">
                                    {{ row.done_issues }}/{{ row.total_issues }}
                                    done
                                    <template v-if="row.story_points > 0">
                                        · {{ row.story_points }} pts
                                    </template>
                                    <template
                                        v-if="
                                            (row.logged_minutes ?? 0) > 0 ||
                                            (row.remaining_minutes ?? 0) > 0
                                        "
                                    >
                                        ·
                                        {{
                                            formatDuration(
                                                row.logged_minutes ?? 0,
                                            ) || '0m'
                                        }}
                                        logged /
                                        {{
                                            formatDuration(
                                                row.remaining_minutes ?? 0,
                                            ) || '0m'
                                        }}
                                        rem
                                    </template>
                                </span>
                            </div>
                            <div
                                class="h-1.5 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-[#5B4699]"
                                    :style="{
                                        width: `${
                                            row.total_issues > 0
                                                ? (row.done_issues /
                                                      row.total_issues) *
                                                  100
                                                : 0
                                        }%`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="
                            report.summary.time_tracking &&
                            (report.summary.time_tracking.estimated_minutes >
                                0 ||
                                report.summary.time_tracking.logged_minutes >
                                    0 ||
                                report.summary.time_tracking.remaining_minutes >
                                    0)
                        "
                        class="mt-4 border-t border-border pt-3"
                    >
                        <p
                            class="mb-2 flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                        >
                            <Clock class="size-3.5" />
                            Project time tracking
                        </p>
                        <div class="grid grid-cols-3 gap-2 text-center text-xs">
                            <div class="rounded-lg bg-muted/40 px-2 py-1.5">
                                <p class="text-[10px] text-muted-foreground">
                                    Estimated
                                </p>
                                <p class="font-semibold">
                                    {{
                                        formatDuration(
                                            report.summary.time_tracking
                                                .estimated_minutes,
                                        ) || '0m'
                                    }}
                                </p>
                            </div>
                            <div
                                class="rounded-lg bg-emerald-500/10 px-2 py-1.5"
                            >
                                <p class="text-[10px] text-muted-foreground">
                                    Logged
                                </p>
                                <p
                                    class="font-semibold text-emerald-700 dark:text-emerald-300"
                                >
                                    {{
                                        formatDuration(
                                            report.summary.time_tracking
                                                .logged_minutes,
                                        ) || '0m'
                                    }}
                                </p>
                            </div>
                            <div class="rounded-lg bg-sky-500/10 px-2 py-1.5">
                                <p class="text-[10px] text-muted-foreground">
                                    Remaining
                                </p>
                                <p
                                    class="font-semibold text-sky-700 dark:text-sky-300"
                                >
                                    {{
                                        formatDuration(
                                            report.summary.time_tracking
                                                .remaining_minutes,
                                        ) || '0m'
                                    }}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </template>
    </div>

    <IssueDetailDrawer
        :open="drawerIssueId !== null"
        :issue-id="drawerIssueId"
        :project-id="project.id"
        :workspace-id="project.workspace_id"
        @update:open="onWorklogDrawerOpen"
        @select-issue="(id) => (drawerIssueId = id)"
    />
</template>
