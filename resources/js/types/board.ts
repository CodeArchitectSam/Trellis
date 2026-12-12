import type { User } from '@/types';

export type StatusCategory = 'todo' | 'in_progress' | 'done';

export type IssueType = 'epic' | 'story' | 'task' | 'bug' | 'subtask';

export type IssuePriority = 'low' | 'medium' | 'high' | 'urgent';

export type IssueLinkType =
    | 'blocks'
    | 'is_blocked_by'
    | 'relates_to'
    | 'duplicates'
    | 'is_duplicated_by';

export type IssueLabel = {
    id: number;
    project_id: number;
    name: string;
    color: string;
};

export type IssueAttachment = {
    id: number;
    issue_id: number;
    comment_id?: number | null;
    worklog_id?: number | null;
    original_name: string;
    mime_type: string | null;
    size_bytes: number;
    uploader?: User | null;
    created_at: string | null;
};

export type LinkedIssueSummary = {
    id: number;
    key: string;
    title: string;
    type: IssueType;
    priority: IssuePriority;
    status_id: number;
    status?: WorkflowStatus | null;
};

export type IssueLink = {
    id: number;
    type: IssueLinkType;
    issue: LinkedIssueSummary;
};

export type WorkflowStatus = {
    id: number;
    project_id: number;
    name: string;
    slug: string;
    category: StatusCategory;
    color: string;
    position: number;
    wip_limit: number | null;
};

export type BoardIssue = {
    id: number;
    key: string;
    project_id: number;
    sprint_id: number | null;
    parent_id: number | null;
    status_id: number;
    issue_number: number;
    title: string;
    description: string | null;
    type: IssueType;
    priority: IssuePriority;
    story_points: number | null;
    start_date: string | null;
    due_date: string | null;
    original_estimate_minutes?: number | null;
    remaining_estimate_minutes?: number | null;
    logged_minutes?: number;
    assignee_id: number | null;
    reporter_id: number | null;
    position: number;
    subtasks_count: number;
    completed_subtasks_count: number;
    external_links_count?: number;
    watchers_count?: number;
    is_watching?: boolean;
    assignee?: User | null;
    status?: WorkflowStatus;
    sprint?: Sprint | null;
    parent?: { id: number; key: string; title: string; type: IssueType } | null;
    labels?: IssueLabel[];
    created_at?: string | null;
    updated_at?: string | null;
};

export type GlobalSearchIssue = BoardIssue & {
    project: {
        id: number;
        workspace_id: number;
        name: string;
        key: string;
    };
};

export type GlobalSearchResponse = {
    projects: BoardProject[];
    issues: GlobalSearchIssue[];
};

export type SprintStatus = 'planned' | 'active' | 'completed';

export type Sprint = {
    id: number;
    project_id: number;
    name: string;
    status: SprintStatus;
    starts_at: string | null;
    ends_at: string | null;
    started_at?: string | null;
    completed_at?: string | null;
    issues_count?: number;
    completed_issues_count?: number;
    created_at?: string | null;
    updated_at?: string | null;
};

export type CustomFieldType = 'text' | 'number' | 'select' | 'date' | 'user';

export type CustomField = {
    id: number;
    project_id: number;
    name: string;
    field_type: CustomFieldType;
    options: string[] | null;
    is_required: boolean;
};

export type IssueCustomFieldValue = {
    id: number;
    issue_id: number;
    custom_field_id: number;
    value: string | number | null;
    custom_field?: CustomField;
};

export type CommentReaction = {
    emoji: string;
    count: number;
    reacted: boolean;
    users: string[];
};

export type IssueComment = {
    id: number;
    issue_id: number;
    parent_id: number | null;
    body: string;
    user?: User | null;
    reactions?: CommentReaction[];
    attachments?: IssueAttachment[];
    created_at: string | null;
    updated_at?: string | null;
};

export type IssueActivityField =
    | 'title'
    | 'description'
    | 'type'
    | 'parent_id'
    | 'status_id'
    | 'assignee_id'
    | 'priority'
    | 'sprint_id'
    | 'story_points'
    | 'start_date'
    | 'due_date'
    | 'original_estimate_minutes'
    | 'remaining_estimate_minutes'
    | 'labels'
    | `cf:${number}`;

export type IssueWorklog = {
    id: number;
    issue_id: number;
    user_id: number;
    minutes: number;
    logged_at: string;
    description: string | null;
    user?: User | null;
    attachments?: IssueAttachment[];
    created_at?: string | null;
    updated_at?: string | null;
};

export type IssueActivity = {
    id: number;
    issue_id: number;
    field: IssueActivityField;
    old_value: string | null;
    new_value: string | null;
    user?: User | null;
    created_at: string | null;
};

export type AutomationTrigger =
    | 'subtask_status_changed'
    | 'issue_status_changed'
    | 'issue_created'
    | 'git_pr_merged';

export type AutomationRule = {
    id: number;
    project_id: number;
    name: string;
    trigger: AutomationTrigger;
    is_active: boolean;
    conditions: Record<string, unknown>;
    actions: Record<string, unknown>;
    executions_count: number;
    last_executed_at: string | null;
    created_at: string | null;
    updated_at: string | null;
};

export type WebhookEvent =
    | 'issue.created'
    | 'issue.updated'
    | 'issue.deleted'
    | 'comment.created'
    | 'git_link.created';

export type ProjectWebhook = {
    id: number;
    project_id: number;
    name: string;
    url: string;
    has_secret: boolean;
    events: WebhookEvent[];
    is_active: boolean;
    last_status_code: number | null;
    last_triggered_at: string | null;
    last_error: string | null;
    created_at: string | null;
    updated_at: string | null;
};

export type GitProvider = 'github' | 'gitlab';
export type GitLinkKind =
    | 'pull_request'
    | 'merge_request'
    | 'commit'
    | 'branch';
export type GitLinkStatus = 'open' | 'merged' | 'closed';

export type IssueExternalLink = {
    id: number;
    issue_id: number;
    provider: GitProvider;
    kind: GitLinkKind;
    external_id: string | null;
    title: string;
    url: string;
    status: GitLinkStatus | null;
    branch_name: string | null;
    author_name: string | null;
    created_at: string | null;
};

export type IssueDetail = BoardIssue & {
    sprint?: Sprint | null;
    parent?: BoardIssue | null;
    reporter?: User | null;
    labels: IssueLabel[];
    project_labels: IssueLabel[];
    attachments: IssueAttachment[];
    links: IssueLink[];
    external_links?: IssueExternalLink[];
    subtasks: BoardIssue[];
    comments: IssueComment[];
    activities: IssueActivity[];
    worklogs: IssueWorklog[];
    watchers: User[];
    custom_field_values: IssueCustomFieldValue[];
    custom_fields: CustomField[];
    sprints: Sprint[];
};

export type BoardMember = {
    id: number;
    workspace_id: number;
    role: 'admin' | 'member';
    user: User;
};

export type ProjectRole = 'admin' | 'member' | 'viewer';

export type ProjectMember = {
    id: number;
    project_id: number;
    user_id: number;
    role: ProjectRole;
    user?: User;
    created_at: string | null;
    updated_at: string | null;
};

export type ProjectPermissions = {
    can_view: boolean;
    can_manage: boolean;
    can_create_issues: boolean;
    can_manage_statuses: boolean;
    can_manage_custom_fields: boolean;
    can_manage_members: boolean;
};

export type BoardProject = {
    id: number;
    workspace_id: number;
    name: string;
    key: string;
    description: string | null;
    is_private?: boolean;
    can_manage?: boolean;
    has_git_webhook_secret?: boolean;
};

export type BoardSwimlaneMode = 'none' | 'assignee' | 'epic' | 'story';

export type BoardFilters = {
    onlyMine: boolean;
    sprintId: number | 'active' | 'all' | 'backlog';
    epicId: number | null;
    labelId: number | null;
    type: IssueType | 'all';
    priority: IssuePriority | 'all';
    assigneeId: number | 'all' | 'unassigned';
    search: string;
    swimlane: BoardSwimlaneMode;
};

export type Paginated<T> = {
    data: T[];
    links?: {
        next: string | null;
        prev: string | null;
    };
    meta?: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};

export type BoardDragChange = {
    added?: {
        element: BoardIssue;
        newIndex: number;
    };
    moved?: {
        element: BoardIssue;
        oldIndex: number;
        newIndex: number;
    };
    removed?: {
        element: BoardIssue;
        oldIndex: number;
    };
};

export type NotificationPayload = {
    kind: 'mention' | 'assigned' | 'comment' | 'updated' | 'deleted';
    source?: 'comment' | 'description';
    project_id: number;
    issue_id: number;
    issue_key: string;
    issue_title: string;
    actor: { id: number; name: string } | null;
    excerpt?: string;
};

export type AppNotification = {
    id: string;
    type: string;
    data: NotificationPayload;
    read_at: string | null;
    created_at: string | null;
};

export type ReportVelocitySprint = {
    id: number;
    name: string;
    status: SprintStatus;
    total_issues: number;
    completed_issues: number;
    total_points: number;
    completed_points: number;
    estimated_minutes?: number;
    logged_minutes?: number;
};

export type ReportBurndownDay = {
    date: string;
    ideal_points: number;
    actual_points: number | null;
    ideal_issues: number;
    actual_issues: number | null;
};

export type ReportCumulativeFlowDay = {
    date: string;
    todo: number;
    in_progress: number;
    done: number;
    total: number;
};

export type ReportCreatedVsResolvedDay = {
    date: string;
    created: number;
    resolved: number;
    cumulative_created: number;
    cumulative_resolved: number;
};

export type ReportFlowMetrics = {
    completed_sample_count: number;
    avg_cycle_time_days: number;
    median_cycle_time_days: number;
    avg_lead_time_days: number;
    median_lead_time_days: number;
    cycle_time_distribution: {
        label: string;
        count: number;
    }[];
    status_aging: {
        status_id: number;
        name: string;
        color: string;
        category: StatusCategory;
        issue_count: number;
        avg_days: number;
        max_days: number;
    }[];
};

export type ProjectReportData = {
    window_days?: number;
    sprints: {
        id: number;
        name: string;
        status: SprintStatus;
        starts_at: string | null;
        ends_at: string | null;
    }[];
    velocity: {
        sprints: ReportVelocitySprint[];
        average_points: number;
        average_issues: number;
    };
    burndown: {
        sprint: {
            id: number;
            name: string;
            status: SprintStatus;
            starts_at: string;
            ends_at: string;
        };
        total_issues: number;
        total_points: number;
        days: ReportBurndownDay[];
    } | null;
    cumulative_flow?: ReportCumulativeFlowDay[];
    created_vs_resolved?: {
        total_created: number;
        total_resolved: number;
        net_change: number;
        days: ReportCreatedVsResolvedDay[];
    };
    flow_metrics?: ReportFlowMetrics;
    summary: {
        total_issues: number;
        overdue_count: number;
        time_tracking?: {
            estimated_minutes: number;
            logged_minutes: number;
            remaining_minutes: number;
        };
        by_category: Record<StatusCategory, number>;
        by_type: Record<IssueType, number>;
        by_priority: Record<IssuePriority, number>;
        workload: {
            assignee_id: number | null;
            name: string;
            total_issues: number;
            done_issues: number;
            story_points: number;
            estimated_minutes?: number;
            logged_minutes?: number;
            remaining_minutes?: number;
        }[];
    };
};

export type WorklogGranularity = 'daily' | 'weekly' | 'monthly' | 'summary';
export type WorklogWeekStart = 'mon' | 'sun';
export type WorklogDisplayFormat = 'duration' | 'decimal' | 'days';

export type WorklogReportBucket = {
    key: string;
    label: string;
    sublabel: string | null;
    starts_at: string;
    ends_at: string;
};

export type WorklogReportMember = {
    user: {
        id: number;
        name: string;
        email: string;
    };
    total_minutes: number;
    entries_count: number;
    utilization_percent: number;
    buckets: Record<string, number>;
    projects: {
        project_id: number;
        project_key: string;
        project_name: string;
        minutes: number;
    }[];
    issues: {
        issue_id: number;
        project_id: number;
        project_key: string;
        key: string;
        title: string;
        type: IssueType;
        minutes: number;
        entries_count: number;
    }[];
};

export type WorklogReportEntry = {
    id: number;
    logged_at: string;
    minutes: number;
    description: string | null;
    user: {
        id: number;
        name: string;
        email: string;
    };
    issue: {
        id: number;
        project_id: number;
        project_key: string;
        project_name: string;
        key: string;
        title: string;
        type: IssueType;
        epic: {
            id: number;
            key: string;
            title: string;
        } | null;
    };
};

export type WorklogReportData = {
    range: {
        from: string;
        to: string;
        granularity: WorklogGranularity;
        week_start: WorklogWeekStart;
        calendar_days: number;
        working_days: number;
        minutes_per_workday: number;
        capacity_minutes_per_member: number;
    };
    summary: {
        total_minutes: number;
        entries_count: number;
        active_members: number;
        average_minutes_per_calendar_day: number;
        average_minutes_per_working_day: number;
    };
    buckets: WorklogReportBucket[];
    totals_by_bucket: Record<string, number>;
    members: WorklogReportMember[];
    entries: WorklogReportEntry[];
    entries_truncated: boolean;
    filters: {
        projects: { id: number; key: string; name: string }[];
        epics: { id: number; key: string; title: string }[];
        members: { id: number; name: string; email: string }[];
    };
};
