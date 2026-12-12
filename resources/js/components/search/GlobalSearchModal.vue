<script setup lang="ts">
import {
    BarChart3,
    Clock,
    FolderKanban,
    LayoutDashboard,
    ListTodo,
    Map,
    Search,
    Settings2,
    Table,
    X,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import { priorityDotClass, typeClass, typeLabel } from '@/lib/board';
import { useAuthStore } from '@/stores/auth';
import type {
    BoardProject,
    GlobalSearchIssue,
    GlobalSearchResponse,
} from '@/types/board';

const props = defineProps<{
    open: boolean;
    workspaceId: number | null;
    workspacesCount: number;
    activeProject: BoardProject | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

type RecentIssueEntry = {
    id: number;
    key: string;
    title: string;
    project_id: number;
    project_key: string;
    type: GlobalSearchIssue['type'];
    status_name: string | null;
    status_color: string | null;
};

type PaletteAction =
    | { kind: 'nav'; key: string; label: string; to: string }
    | { kind: 'project'; key: string; project: BoardProject }
    | { kind: 'issue'; key: string; issue: GlobalSearchIssue }
    | { kind: 'recent'; key: string; entry: RecentIssueEntry };

const RECENT_STORAGE_KEY = 'trellis:recent-issues';
const MAX_RECENT = 6;

const route = useRoute();
const router = useRouter();

const query = ref('');
const currentWorkspaceOnly = ref(false);
const loading = ref(false);
const error = ref<string | null>(null);
const results = ref<GlobalSearchResponse>({ projects: [], issues: [] });
const activeIndex = ref(0);
const recentIssues = ref<RecentIssueEntry[]>([]);
const inputWrapperRef = ref<HTMLElement | null>(null);

let debounceTimer: ReturnType<typeof setTimeout> | null = null;
let searchSequence = 0;

function loadRecent(): RecentIssueEntry[] {
    try {
        const raw = localStorage.getItem(RECENT_STORAGE_KEY);

        if (!raw) {
            return [];
        }

        const parsed = JSON.parse(raw);

        return Array.isArray(parsed) ? parsed.slice(0, MAX_RECENT) : [];
    } catch {
        return [];
    }
}

function recordRecent(issue: GlobalSearchIssue): void {
    const entry: RecentIssueEntry = {
        id: issue.id,
        key: issue.key,
        title: issue.title,
        project_id: issue.project_id,
        project_key: issue.project.key,
        type: issue.type,
        status_name: issue.status?.name ?? null,
        status_color: issue.status?.color ?? null,
    };

    const next = [
        entry,
        ...recentIssues.value.filter((item) => item.id !== issue.id),
    ].slice(0, MAX_RECENT);

    recentIssues.value = next;

    try {
        localStorage.setItem(RECENT_STORAGE_KEY, JSON.stringify(next));
    } catch {
        // Ignore storage quota errors in private mode.
    }
}

const auth = useAuthStore();

const quickLinks = computed(() => {
    const project = props.activeProject;

    if (project === null) {
        return [];
    }

    const canManageProject =
        project.can_manage === true ||
        auth.workspaces.some(
            (workspace) =>
                workspace.id === props.workspaceId &&
                workspace.current_user_role === 'admin',
        );

    const links = [
        {
            key: 'board',
            label: `${project.key} · Board`,
            icon: LayoutDashboard,
            to: `/projects/${project.id}/board`,
        },
        {
            key: 'list',
            label: `${project.key} · List`,
            icon: Table,
            to: `/projects/${project.id}/list`,
        },
        {
            key: 'backlog',
            label: `${project.key} · Backlog & Sprints`,
            icon: ListTodo,
            to: `/projects/${project.id}/backlog`,
        },
        {
            key: 'epics',
            label: `${project.key} · Epics Roadmap`,
            icon: Map,
            to: `/projects/${project.id}/epics`,
        },
    ];

    if (canManageProject) {
        links.push(
            {
                key: 'reports',
                label: `${project.key} · Reports`,
                icon: BarChart3,
                to: `/projects/${project.id}/reports`,
            },
            {
                key: 'settings',
                label: `${project.key} · Workflow & Fields`,
                icon: Settings2,
                to: `/projects/${project.id}/settings`,
            },
        );
    }

    return links;
});

const trimmedQuery = computed(() => query.value.trim());

const flatActions = computed<PaletteAction[]>(() => {
    if (trimmedQuery.value === '') {
        const recent: PaletteAction[] = recentIssues.value.map((entry) => ({
            kind: 'recent',
            key: `recent-${entry.id}`,
            entry,
        }));
        const nav: PaletteAction[] = quickLinks.value.map((link) => ({
            kind: 'nav',
            key: `nav-${link.key}`,
            label: link.label,
            to: link.to,
        }));

        return [...recent, ...nav];
    }

    const projectActions: PaletteAction[] = results.value.projects.map(
        (project) => ({
            kind: 'project',
            key: `project-${project.id}`,
            project,
        }),
    );

    const issueActions: PaletteAction[] = results.value.issues.map((issue) => ({
        kind: 'issue',
        key: `issue-${issue.id}`,
        issue,
    }));

    return [...projectActions, ...issueActions];
});

function actionIndexOf(key: string): number {
    return flatActions.value.findIndex((item) => item.key === key);
}

async function runSearch(term: string): Promise<void> {
    const seq = ++searchSequence;

    if (term === '') {
        results.value = { projects: [], issues: [] };
        loading.value = false;
        error.value = null;

        return;
    }

    loading.value = true;
    error.value = null;

    try {
        const response = await api.get<{ data: GlobalSearchResponse }>(
            '/search',
            {
                query: {
                    q: term,
                    workspace_id:
                        currentWorkspaceOnly.value && props.workspaceId !== null
                            ? props.workspaceId
                            : undefined,
                    limit: 12,
                },
            },
        );

        if (seq !== searchSequence) {
            return;
        }

        results.value = response.data;
        activeIndex.value = 0;
    } catch (caught) {
        if (seq !== searchSequence) {
            return;
        }

        error.value = apiErrorMessage(caught);
    } finally {
        if (seq === searchSequence) {
            loading.value = false;
        }
    }
}

function scheduleSearch(): void {
    if (debounceTimer !== null) {
        clearTimeout(debounceTimer);
    }

    const term = trimmedQuery.value;

    if (term === '') {
        results.value = { projects: [], issues: [] };
        loading.value = false;
        error.value = null;
        activeIndex.value = 0;

        return;
    }

    loading.value = true;
    debounceTimer = setTimeout(() => {
        void runSearch(term);
    }, 180);
}

function close(): void {
    emit('update:open', false);
}

function issueDestinationSection(): 'list' | 'board' {
    return route.meta.section === 'list' ? 'list' : 'board';
}

function openIssue(issue: GlobalSearchIssue): void {
    recordRecent(issue);
    close();
    void router.push({
        path: `/projects/${issue.project_id}/${issueDestinationSection()}`,
        query: { issue: String(issue.id) },
    });
}

function openRecent(entry: RecentIssueEntry): void {
    close();
    void router.push({
        path: `/projects/${entry.project_id}/${issueDestinationSection()}`,
        query: { issue: String(entry.id) },
    });
}

function openProject(project: BoardProject): void {
    close();
    void router.push(`/projects/${project.id}/board`);
}

function openNav(to: string): void {
    close();
    void router.push(to);
}

function activateAction(action: PaletteAction | undefined): void {
    if (action === undefined) {
        return;
    }

    if (action.kind === 'project') {
        openProject(action.project);
    } else if (action.kind === 'issue') {
        openIssue(action.issue);
    } else if (action.kind === 'recent') {
        openRecent(action.entry);
    } else {
        openNav(action.to);
    }
}

function onInputKeydown(event: KeyboardEvent): void {
    const count = flatActions.value.length;

    if (count === 0) {
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        activeIndex.value = (activeIndex.value + 1) % count;
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        activeIndex.value = (activeIndex.value - 1 + count) % count;
    } else if (event.key === 'Enter') {
        event.preventDefault();
        activateAction(flatActions.value[activeIndex.value]);
    }
}

watch([query, currentWorkspaceOnly], () => {
    if (!props.open) {
        return;
    }

    scheduleSearch();
});

watch(
    () => props.open,
    async (isOpen) => {
        if (isOpen) {
            recentIssues.value = loadRecent();
            activeIndex.value = 0;
            error.value = null;

            if (trimmedQuery.value !== '') {
                void runSearch(trimmedQuery.value);
            }

            await nextTick();
            inputWrapperRef.value?.querySelector('input')?.focus();
        }
    },
);

onBeforeUnmount(() => {
    if (debounceTimer !== null) {
        clearTimeout(debounceTimer);
    }
});
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="gap-0 overflow-hidden p-0 sm:max-w-2xl">
            <DialogHeader class="sr-only">
                <DialogTitle>Global Search</DialogTitle>
                <DialogDescription>
                    Search issues and projects across your workspaces.
                </DialogDescription>
            </DialogHeader>

            <div
                ref="inputWrapperRef"
                class="flex items-center gap-2 border-b border-border px-3.5 py-2.5"
            >
                <Search class="size-4 shrink-0 text-muted-foreground" />
                <Input
                    v-model="query"
                    type="text"
                    placeholder="Search by key (e.g. ECOM-12), title, description, or project…"
                    class="h-8 border-0 bg-transparent px-0 text-sm shadow-none focus-visible:ring-0"
                    aria-label="Global search"
                    @keydown="onInputKeydown"
                />
                <Spinner v-if="loading" class="size-4 shrink-0" />
                <button
                    v-else-if="query !== ''"
                    type="button"
                    aria-label="Clear search"
                    class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                    @click="query = ''"
                >
                    <X class="size-3.5" />
                </button>
            </div>

            <div
                v-if="workspacesCount > 1 && workspaceId !== null"
                class="flex items-center justify-between border-b border-border bg-muted/30 px-3.5 py-1.5 text-xs text-muted-foreground"
            >
                <span>Search scope</span>
                <div class="flex items-center gap-1">
                    <button
                        type="button"
                        class="rounded-md px-2 py-0.5 font-medium transition"
                        :class="
                            !currentWorkspaceOnly
                                ? 'bg-primary text-primary-foreground'
                                : 'hover:bg-muted hover:text-foreground'
                        "
                        @click="currentWorkspaceOnly = false"
                    >
                        All workspaces
                    </button>
                    <button
                        type="button"
                        class="rounded-md px-2 py-0.5 font-medium transition"
                        :class="
                            currentWorkspaceOnly
                                ? 'bg-primary text-primary-foreground'
                                : 'hover:bg-muted hover:text-foreground'
                        "
                        @click="currentWorkspaceOnly = true"
                    >
                        Current workspace
                    </button>
                </div>
            </div>

            <div class="max-h-[420px] overflow-y-auto p-2">
                <div
                    v-if="error"
                    class="rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-center text-xs text-destructive"
                >
                    {{ error }}
                </div>

                <template v-else-if="trimmedQuery === ''">
                    <div v-if="recentIssues.length > 0" class="mb-3">
                        <p
                            class="px-2 py-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Recent issues
                        </p>
                        <button
                            v-for="entry in recentIssues"
                            :key="entry.id"
                            type="button"
                            class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-sm transition"
                            :class="
                                actionIndexOf(`recent-${entry.id}`) ===
                                activeIndex
                                    ? 'bg-primary/10 text-foreground'
                                    : 'hover:bg-muted/60'
                            "
                            @mouseenter="
                                activeIndex = actionIndexOf(
                                    `recent-${entry.id}`,
                                )
                            "
                            @click="openRecent(entry)"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <Clock
                                    class="size-3.5 shrink-0 text-muted-foreground"
                                />
                                <Badge
                                    variant="outline"
                                    class="px-1.5 py-0 text-[10px]"
                                    :class="typeClass(entry.type)"
                                >
                                    {{ typeLabel(entry.type) }}
                                </Badge>
                                <span
                                    class="shrink-0 font-mono text-xs font-semibold text-muted-foreground"
                                >
                                    {{ entry.key }}
                                </span>
                                <span class="truncate font-medium">
                                    {{ entry.title }}
                                </span>
                            </div>
                            <span
                                v-if="entry.status_name"
                                class="flex shrink-0 items-center gap-1 text-xs text-muted-foreground"
                            >
                                <span
                                    class="size-2 rounded-full"
                                    :style="{
                                        backgroundColor:
                                            entry.status_color ?? '#94a3b8',
                                    }"
                                />
                                {{ entry.status_name }}
                            </span>
                        </button>
                    </div>

                    <div v-if="quickLinks.length > 0">
                        <p
                            class="px-2 py-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Jump to project view
                        </p>
                        <button
                            v-for="link in quickLinks"
                            :key="link.key"
                            type="button"
                            class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left text-sm transition"
                            :class="
                                actionIndexOf(`nav-${link.key}`) === activeIndex
                                    ? 'bg-primary/10 text-foreground'
                                    : 'hover:bg-muted/60'
                            "
                            @mouseenter="
                                activeIndex = actionIndexOf(`nav-${link.key}`)
                            "
                            @click="openNav(link.to)"
                        >
                            <component
                                :is="link.icon"
                                class="size-4 text-muted-foreground"
                            />
                            <span class="font-medium">{{ link.label }}</span>
                        </button>
                    </div>

                    <p
                        v-if="
                            recentIssues.length === 0 && quickLinks.length === 0
                        "
                        class="py-8 text-center text-xs text-muted-foreground"
                    >
                        Start typing to search issues or projects…
                    </p>
                </template>

                <template v-else>
                    <div
                        v-if="
                            !loading &&
                            results.projects.length === 0 &&
                            results.issues.length === 0
                        "
                        class="py-10 text-center text-sm text-muted-foreground"
                    >
                        No projects or issues matched “{{ trimmedQuery }}”.
                    </div>

                    <div v-if="results.projects.length > 0" class="mb-3">
                        <p
                            class="px-2 py-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Projects ({{ results.projects.length }})
                        </p>
                        <button
                            v-for="project in results.projects"
                            :key="project.id"
                            type="button"
                            class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-sm transition"
                            :class="
                                actionIndexOf(`project-${project.id}`) ===
                                activeIndex
                                    ? 'bg-primary/10 text-foreground'
                                    : 'hover:bg-muted/60'
                            "
                            @mouseenter="
                                activeIndex = actionIndexOf(
                                    `project-${project.id}`,
                                )
                            "
                            @click="openProject(project)"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <FolderKanban
                                    class="size-4 shrink-0 text-primary"
                                />
                                <Badge
                                    variant="outline"
                                    class="shrink-0 font-mono text-[10px]"
                                >
                                    {{ project.key }}
                                </Badge>
                                <span class="truncate font-medium">
                                    {{ project.name }}
                                </span>
                            </div>
                            <span
                                v-if="project.description"
                                class="max-w-52 truncate text-xs text-muted-foreground"
                            >
                                {{ project.description }}
                            </span>
                        </button>
                    </div>

                    <div v-if="results.issues.length > 0">
                        <p
                            class="px-2 py-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Issues ({{ results.issues.length }})
                        </p>
                        <button
                            v-for="issue in results.issues"
                            :key="issue.id"
                            type="button"
                            class="flex w-full items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-left text-sm transition"
                            :class="
                                actionIndexOf(`issue-${issue.id}`) ===
                                activeIndex
                                    ? 'bg-primary/10 text-foreground'
                                    : 'hover:bg-muted/60'
                            "
                            @mouseenter="
                                activeIndex = actionIndexOf(`issue-${issue.id}`)
                            "
                            @click="openIssue(issue)"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <span
                                    class="size-2 shrink-0 rounded-full"
                                    :class="priorityDotClass(issue.priority)"
                                />
                                <Badge
                                    variant="outline"
                                    class="shrink-0 px-1.5 py-0 text-[10px]"
                                    :class="typeClass(issue.type)"
                                >
                                    {{ typeLabel(issue.type) }}
                                </Badge>
                                <span
                                    class="shrink-0 font-mono text-xs font-semibold text-muted-foreground"
                                >
                                    {{ issue.key }}
                                </span>
                                <span class="truncate font-medium">
                                    {{ issue.title }}
                                </span>
                            </div>

                            <div
                                class="flex shrink-0 items-center gap-2 text-xs text-muted-foreground"
                            >
                                <span class="hidden sm:inline">
                                    {{ issue.project.name }}
                                </span>
                                <span
                                    v-if="issue.status"
                                    class="inline-flex items-center gap-1 rounded-full border border-border px-2 py-0.5 text-[11px]"
                                >
                                    <span
                                        class="size-1.5 rounded-full"
                                        :style="{
                                            backgroundColor: issue.status.color,
                                        }"
                                    />
                                    {{ issue.status.name }}
                                </span>
                            </div>
                        </button>
                    </div>
                </template>
            </div>

            <div
                class="flex items-center justify-between border-t border-border bg-muted/30 px-3.5 py-2 text-[11px] text-muted-foreground"
            >
                <div class="flex items-center gap-3">
                    <span><kbd class="font-mono">↑↓</kbd> Navigate</span>
                    <span><kbd class="font-mono">↵</kbd> Open</span>
                    <span><kbd class="font-mono">Esc</kbd> Close</span>
                </div>
                <span>Search keys, titles, descriptions &amp; projects</span>
            </div>
        </DialogContent>
    </Dialog>
</template>
