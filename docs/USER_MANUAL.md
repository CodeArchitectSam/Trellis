# Trellis User Manual

Welcome to **Trellis**, a Jira-style project management and issue-tracking application built with Laravel and Vue 3. This guide covers every feature in the application—from first-time onboarding and workspace setup to sprint planning, time tracking, reporting, automation rules, and Git integrations.

---

## Table of Contents

1. [Core Concepts](#1-core-concepts)
2. [Getting Started & Account Settings](#2-getting-started--account-settings)
3. [Workspaces & Team Management](#3-workspaces--team-management)
4. [Projects, Privacy & Granular Permissions](#4-projects-privacy--granular-permissions)
5. [Navigation & Global Search](#5-navigation--global-search)
6. [Project Views](#6-project-views)
    - [6.1 Board View (Kanban / Active Sprint)](#61-board-view-kanban--active-sprint)
    - [6.2 Backlog & Sprints View](#62-backlog--sprints-view)
    - [6.3 List / Table View](#63-list--table-view)
    - [6.4 Epics Roadmap View](#64-epics-roadmap-view)
7. [Working with Issues](#7-working-with-issues)
    - [7.1 Creating Issues](#71-creating-issues)
    - [7.2 Issue Detail Drawer](#72-issue-detail-drawer)
    - [7.3 Subtasks, Links, Attachments, Custom Fields & Labels](#73-subtasks-links-attachments-custom-fields--labels)
    - [7.4 Comments, Threaded Replies, @Mentions & Reactions](#74-comments-threaded-replies-mentions--reactions)
    - [7.5 Watchers & Notifications](#75-watchers--notifications)
    - [7.6 Bulk Actions](#76-bulk-actions)
8. [Time Tracking & Planning](#8-time-tracking--planning)
9. [Reports & Analytics](#9-reports--analytics)
10. [Project Configuration](#10-project-configuration)
    - [10.1 Workflow Statuses & WIP Limits](#101-workflow-statuses--wip-limits)
    - [10.2 Custom Fields & Labels](#102-custom-fields--labels)
11. [Automation & Integrations](#11-automation--integrations)
    - [11.1 Workflow Automation Rules](#111-workflow-automation-rules)
    - [11.2 CSV & JSON Import / Export](#112-csv--json-import--export)
    - [11.3 Outbound Webhooks](#113-outbound-webhooks)
    - [11.4 GitHub & GitLab PR / Commit Linking](#114-github--gitlab-pr--commit-linking)
12. [Quick Reference Cheat Sheet](#12-quick-reference-cheat-sheet)

---

## 1. Core Concepts

Trellis organizes work into four layers:

- **Workspaces**: Top-level containers for your organization or team. Users can belong to multiple workspaces and switch between them at any time.
- **Projects**: Live inside a workspace (e.g., `ECOM` for _E-Commerce Platform_). Every issue created inside a project receives a sequential key such as `ECOM-1`, `ECOM-2`, and so on.
- **Issue Hierarchy**: All work items live in a hierarchical structure:
    - **Epic** (`epic`): High-level initiatives with no parent.
    - **Story / Task / Bug** (`story`, `task`, `bug`): Standard work items that optionally belong to a parent **Epic**.
    - **Subtask** (`subtask`): Granular child items that **must** have a parent **Story**, **Task**, or **Bug**.
- **Workflow Status Categories**: Every project defines its own custom workflow statuses (columns), each mapped to one of three fixed categories:
    - `todo` (Not started)
    - `in_progress` (Work underway)
    - `done` (Completed)

    New projects automatically seed **7 default stages**:
    1. `Backlog` (`todo`)
    2. `In Progress` (`in_progress`)
    3. `Code Review` (`in_progress`)
    4. `QA` (`in_progress`)
    5. `UAT` (`in_progress`)
    6. `Production` (`in_progress`)
    7. `Done` (`done`)

---

## 2. Getting Started & Account Settings

### Signing Up & Logging In

- **Register**: Create an account with your name, email, and password. If a Workspace Admin already invited your email address before you signed up, you are automatically added to that workspace with the invited role upon registration.
- **Log In**: Sign in with your email and password.
- **Forgot / Reset Password**: Use `/auth/forgot-password` to request a password reset link, and `/auth/reset-password` to choose a new password.

### First-Time Setup Wizard (`/setup`)

When you sign in without any project yet, Trellis guides you to `/setup`:

1. If you do not belong to a workspace yet, enter a **Workspace name** (defaults to `My workspace`).
2. Enter your first **Project name** and a short uppercase **Project key** (auto-suggested from the project name, up to 6 alphanumeric characters—e.g., `TRELL`), plus an optional description.
3. Submit to land directly on your new project's Board (`/projects/<id>/board`).

### Account Settings (`/account`)

Click your user avatar/menu in the top-right header and choose **Account settings** to manage:

- **Profile**: Update your display **Name** and **Email**.
- **Password**: Change your password by providing your current password and confirming the new one.
- **Danger Zone**: Permanently **Delete account** (requires entering your current password; revokes all active sessions and cannot be undone).

---

## 3. Workspaces & Team Management

### Switching or Creating Workspaces

In the left sidebar:

- Use the **Workspace switcher** dropdown to move between workspaces you belong to.
- Click **+ New** next to the workspace switcher to create an additional workspace.

### Workspace Settings (`/workspaces/<id>/settings`)

Click **Workspace & Team** in the left sidebar to open Workspace Settings.

- **Workspace Roles**:
    - **Admin**: Can edit workspace name/description, invite/remove members, change member roles, delete the workspace, and create/administer projects.
    - **Member**: Can participate in non-private workspace projects (subject to project-level role overrides) and be assigned issues.
- **Team Members & Invitations** (Admins only):
    - Enter a teammate's **Email** and choose **Member** or **Admin**, then click **Invite member**.
    - Existing Trellis users are added immediately.
    - Users without an account appear under **Pending invitations** and automatically join with their assigned role once they register with that email. Admins can revoke pending invitations at any time.
    - Admins can promote/demote any non-owner member or remove them from the workspace.
- **Danger Zone** (Admins only): Delete the workspace after typing the confirmation check.

---

## 4. Projects, Privacy & Granular Permissions

### Creating a Project

Click **+ New Project** in the left sidebar under the active workspace, enter a project **Name**, **Key**, and optional **Description**.

### Project Privacy & Roles

Project Admins and Workspace Admins configure access under **Workflow & Fields** (`/projects/<id>/settings`):

- **Public vs. Private Projects (`Private project` toggle)**:
    - **Public (default)**: Visible to all members of the workspace. Their effective project role defaults to their workspace role (`Admin` for workspace admins, `Member` for workspace members) unless overridden in **Project roles & permissions**.
    - **Private**: Visible **only** to Workspace Admins and users explicitly added to the project's member list. Private project issues are also hidden from uninvited members in Global Search.

- **Project Role Matrix**:

| Capability                                              | Project Admin (`admin`) | Member (`member`) | Viewer (`viewer`) |
| ------------------------------------------------------- | :---------------------: | :---------------: | :---------------: |
| View Board, Backlog, List, Epics                        |           Yes           |        Yes        |        Yes        |
| View Project Reports & Workflow/Project Settings        |           Yes           |        No         |        No         |
| Search project issues (`Ctrl+K` / `/`)                  |           Yes           |        Yes        |        Yes        |
| Watch / Unwatch issues & react with emojis              |           Yes           |        Yes        |        Yes        |
| Create issues & subtasks                                |           Yes           |        Yes        |        No         |
| Edit fields, move cards, reorder backlog                |           Yes           |        Yes        |        No         |
| Bulk edit / move issues                                 |           Yes           |        Yes        |        No         |
| Delete issues (single or bulk)                          |           Yes           |        No         |        No         |
| Comment, upload attachments, log work                   |           Yes           |        Yes        |        No         |
| Manage sprints (create, start, complete)                |           Yes           |        Yes        |        No         |
| Export issues (CSV/JSON)                                |           Yes           |        Yes        |        Yes        |
| Import issues (CSV/JSON)                                |           Yes           |        Yes        |        No         |
| View Workspace Worklogs                                 |           All           |     Own only      |     Own only      |
| Manage Workspace & Team, roles, workflows, automations  |   Yes (WS/Proj Admin)   |        No         |        No         |

> [!NOTE]
> Users with the **Viewer** role see a **Read-only** banner in the Board, Backlog, List, and Issue Detail Drawer; creation, drag-and-drop, and editing controls are disabled automatically.

---

## 5. Navigation & Global Search

### Application Shell

- **Left Sidebar** (collapsible via the top toggle icon):
    - **Workspace & Project switchers** (`+ New` workspace, `+ New Project`).
    - **Project Navigation**: `Board`, `Backlog & Sprints`, `List`, `Epics Roadmap`, plus **Admin-only** `Reports` and `Workflow & Fields`.
    - **Workspace Navigation**: `Worklogs` (all workspace users; members see only their own entries, admins see all members), plus **Workspace-Admin-only** `Workspace & Team`.
- **Top Header**:
    - Active workspace & project breadcrumbs.
    - **Search issues…** trigger (`Ctrl+K` / `Cmd+K`).
    - **+ Create Issue** quick modal button (hidden for read-only Viewers).
    - **Notification Bell** with unread count badge.
    - **User Menu** (`Account settings`, `Log out`).

### Global Search (`Ctrl+K`, `Cmd+K`, or `/`)

Press **`Ctrl+K`** (Windows/Linux), **`Cmd+K`** (macOS), or **`/`** (when not typing in a text input) anywhere in the app—or click **Search issues…** in the top bar—to open the Global Search modal:

- **Empty query**: Displays your recently updated accessible issues across your current workspace.
- **Live query**: Searches by issue **key** (e.g., `ECOM-42`), **title**, or **description** across all accessible projects in the active workspace (or toggle **All workspaces** to search across every workspace you belong to).
- **Quick Filters inside the modal**: Narrow results by **Issue Type** (`Epic`, `Story`, `Task`, `Bug`, `Subtask`) or **Status Category** (`To Do`, `In Progress`, `Done`).
- **Keyboard Navigation**: Use **`↑` / `↓`** to highlight a result, **`Enter`** to jump directly to that project's view with the issue drawer open, and **`Esc`** to close.

---

## 6. Project Views

Switch between views using either the left sidebar or the top Project Navigation tabs (`/projects/<id>/board|backlog|list|epics|reports|settings`).

### 6.1 Board View (Kanban / Active Sprint)

Route: `/projects/<id>/board`

- **Sprint Focus & Columns**: Displays workflow status columns for the active sprint (or all project issues depending on sprint filter).
- **Drag-and-Drop**: Drag issue cards between columns to update status, or reorder cards vertically within a column.
- **WIP Limits**: Columns configured with a Work-In-Progress limit display a count badge (e.g., `4 / 3`). When a column exceeds its limit, the column header highlights as over-limit.
- **Swimlanes**: Group rows horizontally using the **Swimlanes** selector:
    - `None` (flat columns)
    - `Assignee` (one lane per assignee + `Unassigned`)
    - `Epic` (grouped by parent Epic + `No Epic`)
    - `Story` (grouped by parent Story/Task/Bug + `Standalone`)
- **Inline Issue Creation**: Click **`+ Create issue`** inside a column to create a card directly in that workflow status without leaving the board.
- **URL-Synced Filters**: Filter by keyword search, `Assigned to me`, Type, Priority, Assignee, Sprint, or Label. Filter selections are saved in the browser URL query string so you can bookmark or share filtered board views.
- **Multi-Select Bulk Bar**: Check multiple cards to apply batch changes via the floating Bulk Action Bar.

### 6.2 Backlog & Sprints View

Route: `/projects/<id>/backlog`

Plan upcoming work and manage sprint lifecycles:

- **Sprint Sections**: View **Active** sprints, **Planned** sprints, **Completed** sprints (collapsible), and the **Backlog** at the bottom.
- **Sprint Capacity & Time Rollups**: Each sprint header summarizes issue count, story points total, original estimate, logged time, and remaining time.
- **Drag-and-Drop Prioritization**: Reorder issues inside a sprint/backlog or drag issues between the Backlog and Planned/Active sprints.
- **Sprint Lifecycle Controls**:
    - **Create Sprint**: Add a new planned sprint with name, goal, start date, and end date.
    - **Start Sprint**: Activate a planned sprint (with optional date confirmation).
    - **Complete Sprint**: Finish an active sprint. If incomplete issues remain, choose where to move them: **Backlog** or **Next planned sprint**.
- **Inline Create & Bulk Actions**: Use `+ Create issue` inside any sprint or backlog section, or select multiple rows to assign a sprint, assignee, status, or priority in bulk.

### 6.3 List / Table View

Route: `/projects/<id>/list`

A dense, spreadsheet-style workspace for triaging many issues quickly:

- **12 Columns**: Checkbox selector, **Key**, **Summary** (shows parent link + subtask count badges), **Status**, **Priority**, **Assignee**, **Sprint**, **Pts** (Story Points), **Est** (Original Estimate), **Logged** (Total Logged Time), **Due**, and **Updated**.
- **Sortable Headers**: Click column headers (`Key`, `Title`, `Status`, `Priority`, `Pts`, `Est`, `Logged`, `Due`, `Updated`) to toggle ascending/descending sorting.
- **Inline Cell Editing**: Click the dropdown directly inside a row's **Status**, **Priority**, **Assignee**, or **Sprint** cell to update it immediately without opening the drawer (disabled for Viewers).
- **URL-Synced Filters**: Filter by search text, `My issues`, Status, Type, Priority, Sprint, Assignee, or Label.
- **Inline Issue Create & Import/Export**: Create issues inline at the bottom of the list, or click **Import / Export** to launch the CSV/JSON modal.

### 6.4 Epics Roadmap View

Route: `/projects/<id>/epics`

Track high-level deliverables across two modes toggled in the header:

- **List Mode**: Expandable Epic cards showing completion percentage (`done` children / total children), progress bars, and nested lists of child Stories, Tasks, and Bugs (click any item to open its Issue Detail Drawer).
- **Timeline Mode**: Visual Gantt-style timeline plotting:
    - A **Sprints** band at the top using sprint `starts_at` → `ends_at` dates.
    - **Epic bars** across `start_date` → `due_date` with completion-fill shading and a red vertical **Today** marker. Unscheduled epics display `Unscheduled (set dates)` until dates are set.
    - Expandable child bars nested beneath each epic.

---

## 7. Working with Issues

### 7.1 Creating Issues

You can create issues from four places:

1. **Top Bar `+ Create Issue` button** (`CreateIssueModal`): Full form supporting Type (`epic`, `story`, `task`, `bug`, `subtask`), Summary, Description, Status, Priority, Parent (required when `subtask`, optional `epic` when `story`/`task`/`bug`), Assignee, Sprint, Story Points, Start Date, Due Date, Labels, and any required/optional Project Custom Fields.
2. **Board column `+ Create issue`**: Creates directly in that status column.
3. **Backlog / Sprint section `+ Create issue`**: Creates directly in that sprint (or backlog).
4. **List View inline row**: Quick-create directly into the table.

### 7.2 Issue Detail Drawer & Full-Page Issue View

Clicking any issue opens the slide-over **Issue Detail Drawer**, or click **Full page** in the drawer header (or visit `/projects/<id>/issues/<issueId>`) to open the dedicated full-page view for any **Epic**, **Story**, **Task**, **Bug**, or **Subtask**:

- **Full-Page Navigation**: Breadcrumbs link directly to the parent Epic/Task, and Epic pages list all child Stories, Tasks, and Bugs with progress bars and inline child creation.
- **Layout Order**: In the Board **Issue Detail Drawer**, **Description** appears right at the top above **Status / Type** and the rest of the metadata grid. In the **Full-Page Issue View**, **Attachments** sit directly below **Description**.
- **Inline Title Edit**: Click the issue title to rename it directly.
- **Core Fields**: Status, Issue Type, Priority (`low`, `medium`, `high`, `urgent`), Assignee, Sprint, Parent Issue, Story Points, Start Date, and Due Date.
- **Markdown Description**: Toggle between **Write** and **Preview** modes. Supports Markdown formatting and **`@mention`** teammate autocomplete.
- **Complete Audit History (`History` tab)**: Every field change (`title`, `description`, `type`, `parent`, `status`, `assignee`, `priority`, `sprint`, `story points`, `start date`, `due date`, `original estimate`, `remaining estimate`, `labels`, and custom fields) records **who** made the change, **what** changed, **old value**, and **new value**.
- **Copy Issue Link / Key & Delete**: Actions to copy direct links or delete the issue (**Admins only**; when an issue is deleted, all watchers receive an email notification).

### 7.3 Subtasks, Links, Attachments, Custom Fields & Labels

Inside the Issue Detail Drawer and Full-Page View:

- **Subtasks** (visible on `story`, `task`, `bug`): Displays completion progress (`X / Y`, percentage bar), inline subtask quick-create, inline status dropdown per subtask, and click-to-open navigation.
- **Issue Links**: Connect issues with typed relationships:
    - `blocks` / `is_blocked_by`
    - `relates_to`
    - `duplicates` / `is_duplicated_by`
- **File Attachments**: Drag-and-drop files or click **Upload** (maximum **10 MB** per file). You can also attach files directly inside any **Comment**, **Reply**, or **Log work** entry—attached files render inline with image thumbnails and also appear in the main Attachments list.
- **Custom Fields**: View and edit project-defined fields (`Text`, `Number`, `Select`, `Date`, `User`).
- **Labels**: Attach or detach color-coded project labels.

### 7.4 Comments, Work Logs, Threaded Replies, @Mentions & Reactions

The **Activity & Work Logs** section places **Comments** and **Work Logs** side-by-side in adjacent tabs (alongside **History** and **All**):

- **Comments**: Discussion messages and threaded single-level replies with **Attach files** support.
- **Work Logs**: Inline **Log work** form (duration, date, note, **Attach files**) and worklog entries with attachment previews and edit/delete actions.
- **History**: Automated audit log entries (`status`, `assignee`, `priority`, `sprint`, etc.) only.
- **All**: Interleaved comments and field-change history in chronological order.

**Collaboration features**:

- **Threaded Replies**: Click **Reply** on any top-level comment to create a single-level nested reply thread.
- **@Mentions**: Type **`@`** in the comment or description box to open the workspace teammate picker; press `Enter` or click a name to insert `@<name>`. Mentioned users receive a notification.
- **Submit Shortcut**: Press **`Ctrl+Enter`** (or **`Cmd+Enter`** on macOS) inside a comment/reply editor to post immediately.
- **Emoji Reactions**: Hover or click the reaction picker on any comment to toggle from 6 built-in reactions: `👍`, `🎉`, `❤️`, `👀`, `🚀`, `😄` (available to all project members including Viewers).
- **Edit & Delete Comments**: Comment authors can edit or delete their own comments.

### 7.5 Watchers & Notifications

- **Watch / Watching Toggle**: Click the **Watch** button in the top bar of the Issue Detail Drawer/View to subscribe or unsubscribe.
- **Auto-Watch**: Reporters and Assignees are automatically added as watchers when issues are created or assigned.
- **Watchers Roster**: View all users currently watching the issue right from the drawer header or right sidebar.
- **In-App & Email Notifications**: Notifications appear in the top-right **Notification Bell** dropdown **and are sent to the user's registered email address** whenever:
    - A task is assigned to the user
    - Any change occurs on a task the user is associated with (assignee, reporter, or watcher)
    - The user is `@mentioned` in a comment (new or edited) or description
    - A watched task is deleted by an admin (notifies all watchers)

### 7.6 Bulk Actions

Select multiple issues using card/row checkboxes on the **Board**, **Backlog**, or **List** views to reveal the **Bulk Action Bar**:

- Move to **Status**
- Assign to **Assignee** (or `Unassigned`)
- Move to **Sprint** (or `Backlog`)
- Set **Priority**
- **Delete** selected issues (respects permission rules)

---

## 8. Time Tracking & Planning

Trellis includes full duration estimation and worklog tracking inside the Issue Detail Drawer (**Time tracking** section), Backlog sprint headers, List View columns, and Reports.

### Duration Syntax

Enter estimates and logged durations in human-readable Jira shorthand or plain minutes:

- `w` = weeks (**1 week = 5 working days**)
- `d` = days (**1 day = 8 working hours**)
- `h` = hours (**1 hour = 60 minutes**)
- `m` = minutes
- Plain integer = minutes (e.g., `90` = `1h 30m`)

Examples: `1w 2d 4h 30m`, `2d`, `1.5h`, `45m`.

### Estimating & Logging Work

1. **Original Estimate & Remaining Estimate**: Enter values in the drawer's Time tracking card. Setting an Original Estimate when Remaining is unset automatically initializes Remaining to match.
2. **Log Work**: Open the **Work Logs** tab (or click **Log work**), pick **Date**, **Start time**, and **End time**—Trellis automatically calculates the hours and minutes—add an optional description and optional **Attach files**, and click **Save log** (Remaining Estimate auto-adjusts downward without dropping below `0m`).
3. **Progress Bar**: Shows logged time vs. remaining time and turns amber/warning if logged time exceeds the original estimate.
4. **Worklog History**: View every worklog entry with author, timestamp, duration, and note, and delete entries if needed (which rolls back or recalculates totals).

---

## 9. Reports & Analytics

Route: `/projects/<id>/reports`

Analyze delivery metrics, bottlenecks, and workload across your project:

- **Date Window Selector**: Switch analytics lookback between **`14d`**, **`30d`**, **`60d`**, and **`90d`** (for flow, throughput, and cycle/lead time charts).
- **Export CSV**: Click **Export CSV** in the header to download the current report metrics (sprint burndown, velocity, cumulative flow, created vs resolved, cycle/lead times, aging, workload, and breakdown) as a spreadsheet-ready `.csv` file.
- **KPI Summary Cards**: Total Issues, Completion Rate, Total Story Points, and Done Story Points.
- **Sprint Burndown**: Select any active or completed sprint to plot Ideal guideline vs. Actual remaining Story Points by day.
- **Sprint Velocity**: Bar chart comparing Committed vs. Completed Story Points across sprints.
- **Cumulative Flow Diagram (CFD)**: Stacked area/band chart tracking how many issues sit in each workflow status over the selected date window—ideal for spotting widening bottlenecks.
- **Created vs. Resolved**: Dual-line chart comparing newly created issues against resolved issues over the selected window.
- **Cycle Time & Lead Time**:
    - **Cycle Time**: Average/median time from first `in_progress` transition to `done`.
    - **Lead Time**: Average/median time from issue creation to `done`.
    - Includes a **Cycle Time Distribution histogram** grouped by duration buckets.
- **WIP & Status Aging**: Highlights how many active issues sit in each non-done status and flags aging items that have lingered longest without moving.
- **Issue Breakdown**: Distribution charts by Status Category, Priority, and Issue Type.
- **Team Workload & Time Tracking**: Per-member breakdown of assigned issues, story points, Original Estimate, Logged Time, and Remaining Time.

### Worklog Timesheet Report (Project & Workspace)

Track actual hours logged by each team member across periods:

- **Per-Project Timesheet**: Open **Reports** (`/projects/<id>/reports`) and switch to the **`Worklog Timesheet`** tab.
- **Workspace-Wide Timesheet**: Click **`Worklogs`** in the left sidebar (`/workspaces/<id>/worklogs`) to combine hours logged across all accessible workspace projects (e.g., `ECOM`, `MOBILE`, `CORE`) in one view. **Workspace Admins** can view and filter all members, while regular **Members** see only their own logged hours.
- **Period Grouping**: Switch between **`Daily`**, **`Weekly`**, **`Monthly`**, or **`Period Total`**, or use quick presets (`This week`, `Last 14d`, `This month`, `Last 30d`, `Last 3 months`) and custom `From` / `To` dates.
- **Workweek Selector**: Toggle between **`Mon–Sun (ISO)`** (working days Mon–Fri) and **`Sun–Sat (GCC)`** (Saudi/GCC working days Sun–Thu).
- **8h/Day Utilization & Display Format**: View totals as **`1h 30m`**, **`Decimal (h)`**, or **`Days (8h)`**, alongside each member’s utilization percentage against working-day capacity (`working days × 8h`).
- **Drill-Down & CSV Export**: Click any member row to inspect their per-project and per-issue hours (or click any issue key to open the drawer), filter the **Worklog entries** log, and export both the timesheet matrix and entry lines via **Export CSV**.

---

## 10. Project Configuration

Route: `/projects/<id>/settings` (requires **Project Admin** or **Workspace Admin**)

### 10.1 Workflow Statuses & WIP Limits

- Add custom workflow statuses mapped to `todo`, `in_progress`, or `done`.
- Choose a display **Color** and optional **WIP Limit** (shown on the Kanban board).
- Reorder columns or rename existing statuses.
- Deleting a status safely requires selecting a target fallback status so existing issues migrate cleanly without data loss.

### 10.2 Custom Fields & Labels

- **Custom Fields**: Create project-specific metadata fields of type:
    - `Text`
    - `Number`
    - `Select` (comma/option list)
    - `Date`
    - `User` (project/workspace member dropdown)
    - Mark any field as **Required** to enforce completion during issue creation.
- **Labels**: Create, recolor, and delete project labels used across Board, List, Filters, and Drawers.

---

## 11. Automation & Integrations

Configure these inside **Workflow & Fields** (`/projects/<id>/settings`), or import/export directly from **List View**.

### 11.1 Workflow Automation Rules

Under **Workflow automation rules** in Project Settings:

- **Quick Presets (One-Click)**:
    1. **`+ Subtasks done → Parent Done`**: Automatically moves a parent issue to a `done` workflow status when all of its subtasks finish (`subtask_status_changed`).
    2. **`+ Subtask started → Parent In Progress`**: Automatically moves a parent issue into progress when a subtask enters progress (`subtask_status_changed`).
    3. **`+ PR merged → Issue Done`**: Automatically moves linked issues to `done` when a connected Pull Request / Merge Request merges (`git_pr_merged`).
- **Custom Rules**:
    - **Triggers**:
        - `subtask_status_changed` (_When a subtask status changes_)
        - `issue_status_changed` (_When an issue status changes_)
        - `issue_created` (_When an issue is created_)
        - `git_pr_merged` (_When a linked PR / MR is merged_)
    - **Actions**:
        - Move parent issue to Done (`parent_done`)
        - Move parent issue to In Progress (`parent_in_progress`)
        - Move triggering issue to a chosen workflow status (`move_to_status`)
        - Assign triggering issue to a selected user (`assign_user`)
    - Toggle individual rules **Active / Paused**, view **Run count** & **Last run** timestamps, or delete rules.

### 11.2 CSV & JSON Import / Export

Open the **Import & Export Issues** modal from the **List View** (`/projects/<id>/list`) header:

- **Export Issues**:
    - Click **CSV** or **JSON** to download `<project-key>-issues.csv` or `<project-key>-issues.json` containing project issues.
    - Exported CSV columns include: `key`, `title`, `description`, `type`, `priority`, `status`, `status_category`, `assignee_email`, `reporter_email`, `sprint`, `parent_key`, `story_points`, `original_estimate`, `remaining_estimate`, `logged_time`, `start_date`, `due_date`, `labels`.
- **Import Issues** (requires Project Admin or Member role):
    - Choose `CSV` or `JSON`, then either upload a `.csv`/`.json` file to populate the payload editor or paste CSV/JSON content directly.
    - Recognized columns: `title` (required), `type` (`epic|story|task|bug|subtask`), `priority` (`low|medium|high|urgent`), `status` (matched by name or slug; defaults to the first workflow status), `description`, `assignee_email` (matched to project/workspace members), `sprint` (matched by sprint name), `parent_key` (e.g., `ECOM-1`), `story_points`, `original_estimate` / `estimate` (supports `w/d/h/m` or integer minutes), `start_date`, `due_date` (`YYYY-MM-DD`), and `labels` (comma-separated).
    - **Hierarchy Ordering Tip**: Put **Epics** before **Stories/Tasks/Bugs**, and parent items before **Subtasks** so `parent_key` references resolve cleanly during import.
    - Any per-row validation or lookup errors are displayed inside the modal alongside the imported issue count.

### 11.3 Outbound Webhooks

Under **Integrations & Webhooks** in Project Settings:

- Register external HTTPS/HTTP endpoints to subscribe to real-time JSON events:
    - `issue.created`
    - `issue.updated`
    - `issue.deleted`
    - `comment.created`
    - `git_link.created`
- Every delivery includes:
    - `X-Trellis-Event`: Event name
    - `X-Trellis-Signature`: HMAC-SHA256 signature (`sha256=<hex>`) computed using your configured webhook secret so receivers can verify authenticity.
- Use the **Test** button on any webhook to send a test ping and inspect HTTP delivery status and response details.

### 11.4 GitHub & GitLab PR / Commit Linking

Connect code changes directly to Trellis issues in two ways:

1. **Manual Linking (Inside Issue Detail Drawer → `Git / PR Links`)**:
    - Select provider (`GitHub` or `GitLab`), link type (`PR / MR` or `Commit`), enter repository, branch, PR/MR number or commit SHA, status (`open`, `merged`, `closed`, `committed`), and URL.
2. **Automatic Webhook Linking (Incoming Git Webhooks)**:
    - Copy your project's unique **Incoming Webhook URL** from **Project Settings → Integrations & Webhooks** (`POST /api/v1/integrations/git/{project}`).
    - Optionally configure a **Webhook Secret** (`X-Hub-Signature-256` for GitHub, `X-Gitlab-Token` for GitLab, or `X-Git-Webhook-Secret`).
    - Mention an issue key anywhere in a Pull Request / Merge Request title, branch name, PR description, or commit message (e.g., `ECOM-42` or `[PROJ-12] Fix cart calculation`).
    - Trellis automatically parses `<PROJECT_KEY>-<NUMBER>` references, attaches/updates the PR/MR or commit card inside the issue drawer, and fires any `git_pr_merged` automation rules when a PR/MR is merged.

---

## 12. Quick Reference Cheat Sheet

### Keyboard Shortcuts

| Shortcut                   | Where                     | Action                             |
| -------------------------- | ------------------------- | ---------------------------------- |
| `Ctrl+K` / `Cmd+K`         | Anywhere                  | Open Global Search modal           |
| `/`                        | Anywhere (outside inputs) | Open Global Search modal           |
| `↑` / `↓`                  | Global Search modal       | Move selection up / down           |
| `Enter`                    | Global Search modal       | Open highlighted issue             |
| `Esc`                      | Global Search / Modals    | Close modal                        |
| `Ctrl+Enter` / `Cmd+Enter` | Comment / Reply box       | Post comment or reply              |
| `@`                        | Description / Comment box | Open teammate mention autocomplete |

### Duration Syntax Reference

| Unit       | Meaning                     | Example       |
| ---------- | --------------------------- | ------------- |
| `w`        | Working week (5 days / 40h) | `1w` = 2400m  |
| `d`        | Working day (8 hours)       | `2d` = 960m   |
| `h`        | Hour (60 minutes)           | `1.5h` = 90m  |
| `m`        | Minute                      | `45m` = 45m   |
| _(number)_ | Plain integer minutes       | `90` = 1h 30m |

### Valid Issue Hierarchy Rules

| Issue Type | Allowed Parent                         | Can Have Children?           |
| ---------- | -------------------------------------- | ---------------------------- |
| `epic`     | None (`null`)                          | Yes (`story`, `task`, `bug`) |
| `story`    | Optional `epic`                        | Yes (`subtask`)              |
| `task`     | Optional `epic`                        | Yes (`subtask`)              |
| `bug`      | Optional `epic`                        | Yes (`subtask`)              |
| `subtask`  | **Required** `story`, `task`, or `bug` | No                           |
