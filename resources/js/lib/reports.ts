import { formatDuration } from '@/lib/board';
import type {
    BoardProject,
    ProjectReportData,
    WorklogDisplayFormat,
    WorklogReportData,
} from '@/types/board';

function csvCell(value: string | number | null | undefined): string {
    const raw = value === null || value === undefined ? '' : String(value);
    const escaped = raw.replace(/"/g, '""');

    return /[",\n\r]/.test(escaped) ? `"${escaped}"` : escaped;
}

function csvRow(cells: (string | number | null | undefined)[]): string {
    return cells.map(csvCell).join(',');
}

export function exportProjectReportCsv(
    project: BoardProject,
    report: ProjectReportData,
): void {
    const lines: string[] = [
        csvRow([`Trellis Report — ${project.key} (${project.name})`]),
        csvRow([`Window (days)`, report.window_days ?? 30]),
        '',
        csvRow(['PROJECT SUMMARY']),
        csvRow(['Metric', 'Value']),
        csvRow(['Total issues', report.summary.total_issues]),
        csvRow(['To do', report.summary.by_category.todo]),
        csvRow(['In progress', report.summary.by_category.in_progress]),
        csvRow(['Done', report.summary.by_category.done]),
        csvRow(['Overdue issues', report.summary.overdue_count]),
        csvRow([
            'Time estimated',
            formatDuration(report.summary.time_tracking?.estimated_minutes) ||
                '0m',
        ]),
        csvRow([
            'Time logged',
            formatDuration(report.summary.time_tracking?.logged_minutes) ||
                '0m',
        ]),
        csvRow([
            'Time remaining',
            formatDuration(report.summary.time_tracking?.remaining_minutes) ||
                '0m',
        ]),
    ];

    if (report.flow_metrics) {
        lines.push(
            csvRow([
                'Average cycle time (days)',
                report.flow_metrics.avg_cycle_time_days,
            ]),
            csvRow([
                'Median cycle time (days)',
                report.flow_metrics.median_cycle_time_days,
            ]),
            csvRow([
                'Average lead time (days)',
                report.flow_metrics.avg_lead_time_days,
            ]),
            csvRow([
                'Median lead time (days)',
                report.flow_metrics.median_lead_time_days,
            ]),
        );
    }

    if (report.velocity.sprints.length > 0) {
        lines.push(
            '',
            csvRow(['SPRINT VELOCITY']),
            csvRow([
                'Sprint',
                'Status',
                'Committed issues',
                'Completed issues',
                'Committed points',
                'Completed points',
            ]),
        );

        for (const sprint of report.velocity.sprints) {
            lines.push(
                csvRow([
                    sprint.name,
                    sprint.status,
                    sprint.total_issues,
                    sprint.completed_issues,
                    sprint.total_points,
                    sprint.completed_points,
                ]),
            );
        }
    }

    if (report.summary.workload.length > 0) {
        lines.push(
            '',
            csvRow(['TEAM WORKLOAD']),
            csvRow([
                'Assignee',
                'Total issues',
                'Done issues',
                'Story points',
                'Logged time',
                'Remaining time',
            ]),
        );

        for (const row of report.summary.workload) {
            lines.push(
                csvRow([
                    row.name,
                    row.total_issues,
                    row.done_issues,
                    row.story_points,
                    formatDuration(row.logged_minutes ?? 0) || '0m',
                    formatDuration(row.remaining_minutes ?? 0) || '0m',
                ]),
            );
        }
    }

    if ((report.created_vs_resolved?.days ?? []).length > 0) {
        lines.push(
            '',
            csvRow(['CREATED VS RESOLVED']),
            csvRow([
                'Date',
                'Created',
                'Resolved',
                'Cumulative created',
                'Cumulative resolved',
            ]),
        );

        for (const day of report.created_vs_resolved?.days ?? []) {
            lines.push(
                csvRow([
                    day.date,
                    day.created,
                    day.resolved,
                    day.cumulative_created,
                    day.cumulative_resolved,
                ]),
            );
        }
    }

    const blob = new Blob([lines.join('\r\n')], {
        type: 'text/csv;charset=utf-8;',
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `${project.key.toLowerCase()}-report.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}

export function formatWorklogMinutes(
    minutes: number,
    display: WorklogDisplayFormat = 'duration',
    minutesPerWorkday = 480,
): string {
    if (minutes <= 0) {
        return display === 'duration'
            ? '0m'
            : display === 'decimal'
              ? '0h'
              : '0d';
    }

    if (display === 'decimal') {
        const hours = Math.round((minutes / 60) * 100) / 100;

        return `${hours}h`;
    }

    if (display === 'days') {
        const days = Math.round((minutes / minutesPerWorkday) * 100) / 100;

        return `${days}d`;
    }

    return formatDuration(minutes) || '0m';
}

export function exportWorklogReportCsv(
    scopeSlug: string,
    scopeTitle: string,
    report: WorklogReportData,
): void {
    const minutesPerDay = report.range.minutes_per_workday || 480;
    const weekMode =
        report.range.week_start === 'sun'
            ? 'Sun-Sat (Saudi/GCC)'
            : 'Mon-Sun (ISO)';

    const lines: string[] = [
        csvRow([`Trellis Worklog Timesheet — ${scopeTitle}`]),
        csvRow(['From', report.range.from, 'To', report.range.to]),
        csvRow([
            'Granularity',
            report.range.granularity,
            'Week start',
            weekMode,
        ]),
        csvRow([
            'Working days',
            report.range.working_days,
            'Hours/day basis',
            minutesPerDay / 60,
        ]),
        '',
        csvRow(['MEMBER TIMESHEET MATRIX']),
        csvRow([
            'Member',
            'Email',
            ...report.buckets.map((bucket) =>
                bucket.sublabel
                    ? `${bucket.label} (${bucket.sublabel})`
                    : bucket.label,
            ),
            'Total (h m)',
            'Total (decimal hours)',
            'Days (8h/day)',
            'Utilization %',
        ]),
    ];

    for (const member of report.members) {
        const decimalHours =
            Math.round((member.total_minutes / 60) * 100) / 100;
        const workdays =
            Math.round((member.total_minutes / minutesPerDay) * 100) / 100;

        lines.push(
            csvRow([
                member.user.name,
                member.user.email,
                ...report.buckets.map((bucket) => {
                    const mins = member.buckets[bucket.key] ?? 0;

                    return mins === 0
                        ? '0'
                        : String(Math.round((mins / 60) * 100) / 100);
                }),
                formatDuration(member.total_minutes) || '0m',
                decimalHours,
                workdays,
                `${member.utilization_percent}%`,
            ]),
        );
    }

    const totalDecimalHours =
        Math.round((report.summary.total_minutes / 60) * 100) / 100;
    const totalDays =
        Math.round((report.summary.total_minutes / minutesPerDay) * 100) / 100;

    lines.push(
        csvRow([
            'Team Total',
            '',
            ...report.buckets.map((bucket) => {
                const mins = report.totals_by_bucket[bucket.key] ?? 0;

                return mins === 0
                    ? '0'
                    : String(Math.round((mins / 60) * 100) / 100);
            }),
            formatDuration(report.summary.total_minutes) || '0m',
            totalDecimalHours,
            totalDays,
            '',
        ]),
    );

    if (report.entries.length > 0) {
        lines.push(
            '',
            csvRow(['WORKLOG ENTRIES']),
            csvRow([
                'Date',
                'Member',
                'Project',
                'Issue Key',
                'Issue Title',
                'Epic',
                'Duration',
                'Decimal Hours',
                'Minutes',
                'Note',
            ]),
        );

        for (const entry of report.entries) {
            lines.push(
                csvRow([
                    entry.logged_at,
                    entry.user.name,
                    `${entry.issue.project_key} - ${entry.issue.project_name}`,
                    entry.issue.key,
                    entry.issue.title,
                    entry.issue.epic
                        ? `${entry.issue.epic.key} ${entry.issue.epic.title}`
                        : '',
                    formatDuration(entry.minutes) || '0m',
                    Math.round((entry.minutes / 60) * 100) / 100,
                    entry.minutes,
                    entry.description ?? '',
                ]),
            );
        }
    }

    const blob = new Blob([lines.join('\r\n')], {
        type: 'text/csv;charset=utf-8;',
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `${scopeSlug}-worklogs-${report.range.from}-to-${report.range.to}.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}
