<script setup lang="ts">
import {
    BarChart3,
    Building2,
    ChevronDown,
    Clock,
    FolderKanban,
    LayoutDashboard,
    ListTodo,
    LogOut,
    Map,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Plus,
    Search,
    Settings2,
    Table,
    UserCog,
    Users,
    X,
} from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { toast } from 'vue-sonner';
import CreateIssueModal from '@/components/issues/CreateIssueModal.vue';
import NotificationBell from '@/components/notifications/NotificationBell.vue';
import NewProjectModal from '@/components/projects/NewProjectModal.vue';
import GlobalSearchModal from '@/components/search/GlobalSearchModal.vue';
import NewWorkspaceModal from '@/components/workspaces/NewWorkspaceModal.vue';
import { apiErrorMessage } from '@/lib/api';
import { fetchWorkspaceProjects } from '@/lib/workspace';
import { useAuthStore, type WorkspaceSummary } from '@/stores/auth';
import type { BoardIssue, BoardProject } from '@/types/board';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const projects = ref<BoardProject[]>([]);
const loadingProjects = ref(false);
const newWorkspaceOpen = ref(false);
const newProjectOpen = ref(false);
const createIssueOpen = ref(false);
const searchOpen = ref(false);
const mobileMenuOpen = ref(false);

const SIDEBAR_STORAGE_KEY = 'trellis.sidebar.collapsed';
const sidebarCollapsed = ref(
    typeof window !== 'undefined' &&
        window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1',
);

function toggleSidebar(): void {
    sidebarCollapsed.value = !sidebarCollapsed.value;

    if (typeof window !== 'undefined') {
        window.localStorage.setItem(
            SIDEBAR_STORAGE_KEY,
            sidebarCollapsed.value ? '1' : '0',
        );
    }
}

function expandSidebar(): void {
    if (!sidebarCollapsed.value) {
        return;
    }

    sidebarCollapsed.value = false;

    if (typeof window !== 'undefined') {
        window.localStorage.setItem(SIDEBAR_STORAGE_KEY, '0');
    }
}

const section = computed(() => String(route.meta.section ?? 'board'));
const routeProjectId = computed(() => Number(route.params.id));
const routeWorkspaceId = computed(() => Number(route.params.workspaceId));

const activeWorkspace = computed(
    () =>
        auth.workspaces.find(
            (workspace) => workspace.id === auth.activeWorkspaceId,
        ) ??
        auth.workspaces[0] ??
        null,
);

const activeProject = computed<BoardProject | null>(
    () =>
        projects.value.find((project) => project.id === routeProjectId.value) ??
        projects.value.find((project) => project.id === auth.activeProjectId) ??
        null,
);

const sectionLabel = computed(
    () =>
        ({
            board: 'Board',
            backlog: 'Backlog & Sprints',
            list: 'List',
            epics: 'Epics Roadmap',
            reports: 'Reports & Insights',
            issue: 'Issue Details',
            settings: 'Project Settings',
            workspace: 'Workspace & Team',
            'workspace-worklogs': 'Workspace Worklogs',
            account: 'Account Settings',
        })[section.value] ?? 'Project',
);

const isProjectSection = computed(() =>
    [
        'board',
        'backlog',
        'list',
        'epics',
        'reports',
        'issue',
        'settings',
    ].includes(section.value),
);

const isWorkspaceAdmin = computed(
    () => activeWorkspace.value?.current_user_role === 'admin',
);

const canManageActiveProject = computed(
    () => isWorkspaceAdmin.value || activeProject.value?.can_manage === true,
);

const navigation = computed(() => {
    const projectId =
        (Number.isInteger(routeProjectId.value) && routeProjectId.value > 0
            ? routeProjectId.value
            : null) ?? activeProject.value?.id;

    if (!projectId) {
        return [];
    }

    const items = [
        {
            key: 'board',
            label: 'Board',
            icon: LayoutDashboard,
            to: `/projects/${projectId}/board`,
        },
        {
            key: 'backlog',
            label: 'Backlog & Sprints',
            icon: ListTodo,
            to: `/projects/${projectId}/backlog`,
        },
        {
            key: 'list',
            label: 'List',
            icon: Table,
            to: `/projects/${projectId}/list`,
        },
        {
            key: 'epics',
            label: 'Epics Roadmap',
            icon: Map,
            to: `/projects/${projectId}/epics`,
        },
    ];

    if (canManageActiveProject.value) {
        items.push(
            {
                key: 'reports',
                label: 'Reports',
                icon: BarChart3,
                to: `/projects/${projectId}/reports`,
            },
            {
                key: 'settings',
                label: 'Workflow & Fields',
                icon: Settings2,
                to: `/projects/${projectId}/settings`,
            },
        );
    }

    return items;
});

async function syncContext(): Promise<void> {
    if (auth.workspaces.length === 0) {
        await router.replace('/setup');

        return;
    }

    const explicitWorkspaceId =
        Number.isInteger(routeWorkspaceId.value) && routeWorkspaceId.value > 0
            ? routeWorkspaceId.value
            : null;
    const projectId =
        Number.isInteger(routeProjectId.value) && routeProjectId.value > 0
            ? routeProjectId.value
            : null;

    loadingProjects.value = true;

    try {
        if (explicitWorkspaceId !== null) {
            const exists = auth.workspaces.some(
                (workspace) => workspace.id === explicitWorkspaceId,
            );

            if (exists) {
                auth.setActiveWorkspace(explicitWorkspaceId);
                const workspaceProjects =
                    await fetchWorkspaceProjects(explicitWorkspaceId);
                projects.value = workspaceProjects;

                if (
                    auth.activeProjectId === null ||
                    !workspaceProjects.some(
                        (project) => project.id === auth.activeProjectId,
                    )
                ) {
                    auth.setActiveProject(workspaceProjects[0]?.id ?? null);
                }

                return;
            }
        }

        if (projectId === null) {
            const targetWorkspace = activeWorkspace.value;

            if (targetWorkspace === null) {
                projects.value = [];

                return;
            }

            auth.setActiveWorkspace(targetWorkspace.id);
            const workspaceProjects = await fetchWorkspaceProjects(
                targetWorkspace.id,
            );
            projects.value = workspaceProjects;

            if (
                auth.activeProjectId === null ||
                !workspaceProjects.some(
                    (project) => project.id === auth.activeProjectId,
                )
            ) {
                auth.setActiveProject(workspaceProjects[0]?.id ?? null);
            }

            return;
        }

        const preferred = activeWorkspace.value;
        const ordered =
            preferred === null
                ? auth.workspaces
                : [
                      preferred,
                      ...auth.workspaces.filter(
                          (workspace) => workspace.id !== preferred.id,
                      ),
                  ];

        for (const workspace of ordered) {
            const workspaceProjects = await fetchWorkspaceProjects(
                workspace.id,
            );

            if (workspaceProjects.some((project) => project.id === projectId)) {
                auth.setActiveWorkspace(workspace.id);
                auth.setActiveProject(projectId);
                projects.value = workspaceProjects;

                return;
            }
        }

        projects.value = [];
        toast.error('This project is unavailable or you do not have access.');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        loadingProjects.value = false;
    }
}

async function onWorkspaceChange(event: Event): Promise<void> {
    const workspaceId = Number((event.target as HTMLSelectElement).value);
    const workspace = auth.workspaces.find(
        (candidate) => candidate.id === workspaceId,
    );

    if (workspace === undefined) {
        return;
    }

    loadingProjects.value = true;
    auth.setActiveWorkspace(workspace.id);

    try {
        const workspaceProjects = await fetchWorkspaceProjects(workspace.id);
        projects.value = workspaceProjects;
        const first = workspaceProjects[0];

        if (first === undefined) {
            auth.setActiveProject(null);
            await router.push('/setup');

            return;
        }

        auth.setActiveProject(first.id);
        await router.push(`/projects/${first.id}/board`);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        loadingProjects.value = false;
    }
}

async function onProjectChange(event: Event): Promise<void> {
    const projectId = Number((event.target as HTMLSelectElement).value);
    const targetProject = projects.value.find(
        (project) => project.id === projectId,
    );

    if (targetProject === undefined) {
        return;
    }

    auth.setActiveProject(projectId);
    const canManageTarget =
        isWorkspaceAdmin.value || targetProject.can_manage === true;
    const targetSection =
        isProjectSection.value &&
        (canManageTarget ||
            (section.value !== 'reports' && section.value !== 'settings'))
            ? section.value
            : 'board';
    await router.push(`/projects/${projectId}/${targetSection}`);
}

function onWorkspaceCreated(workspace: WorkspaceSummary): void {
    newWorkspaceOpen.value = false;
    auth.setActiveWorkspace(workspace.id);
    auth.setActiveProject(null);
    projects.value = [];
    void router.push(`/workspaces/${workspace.id}/settings`);
}

function onProjectCreated(project: BoardProject): void {
    projects.value = [...projects.value, project].sort((left, right) =>
        left.name.localeCompare(right.name),
    );
    auth.setActiveProject(project.id);
    newProjectOpen.value = false;
    void router.push(`/projects/${project.id}/board`);
}

function onIssueCreated(issue: BoardIssue): void {
    createIssueOpen.value = false;
    window.dispatchEvent(
        new CustomEvent<BoardIssue>('trellis:issue-created', {
            detail: issue,
        }),
    );
}

async function logout(): Promise<void> {
    await auth.logout();
    await router.push('/login');
}

function onProjectUpdated(event: Event): void {
    const updated = (event as CustomEvent<BoardProject>).detail;

    if (updated === undefined) {
        return;
    }

    projects.value = projects.value
        .map((project) => (project.id === updated.id ? updated : project))
        .sort((left, right) => left.name.localeCompare(right.name));
}

function onProjectDeleted(event: Event): void {
    const deletedId = (event as CustomEvent<number>).detail;
    projects.value = projects.value.filter(
        (project) => project.id !== deletedId,
    );

    const next = projects.value[0] ?? null;
    auth.setActiveProject(next?.id ?? null);

    if (next !== null) {
        void router.replace(`/projects/${next.id}/board`);
    } else {
        void router.replace('/setup');
    }
}

watch([routeProjectId, routeWorkspaceId], () => {
    void syncContext();
});

watch(
    () => route.fullPath,
    () => {
        mobileMenuOpen.value = false;
    },
);

function onGlobalKeydown(event: KeyboardEvent): void {
    const key = event.key.toLowerCase();

    if ((event.metaKey || event.ctrlKey) && key === 'k') {
        event.preventDefault();
        searchOpen.value = !searchOpen.value;

        return;
    }

    if (event.key === '/' && !searchOpen.value) {
        const target = event.target as HTMLElement | null;
        const tag = target?.tagName;

        if (
            tag === 'INPUT' ||
            tag === 'TEXTAREA' ||
            tag === 'SELECT' ||
            target?.isContentEditable
        ) {
            return;
        }

        event.preventDefault();
        searchOpen.value = true;
    }
}

onMounted(() => {
    window.addEventListener('trellis:project-updated', onProjectUpdated);
    window.addEventListener('trellis:project-deleted', onProjectDeleted);
    window.addEventListener('keydown', onGlobalKeydown);
    void syncContext();
});

onUnmounted(() => {
    window.removeEventListener('trellis:project-updated', onProjectUpdated);
    window.removeEventListener('trellis:project-deleted', onProjectDeleted);
    window.removeEventListener('keydown', onGlobalKeydown);
});
</script>

<template>
    <div class="flex min-h-screen bg-[#FAF9F6] text-[#292524]">
        <div
            v-if="mobileMenuOpen"
            class="fixed inset-0 z-30 bg-black/30 backdrop-blur-[1px] md:hidden"
            aria-hidden="true"
            @click="mobileMenuOpen = false"
        />

        <aside
            class="fixed inset-y-0 left-0 z-40 flex flex-col border-r border-[#E6E2DA] bg-[#F3F1ED] transition-all duration-200"
            :class="[
                mobileMenuOpen
                    ? 'w-64 translate-x-0'
                    : '-translate-x-full md:translate-x-0',
                sidebarCollapsed ? 'md:w-16' : 'md:w-60',
            ]"
        >
            <div
                class="flex h-16 items-center border-b border-[#E6E2DA]"
                :class="
                    sidebarCollapsed
                        ? 'justify-between px-4 md:justify-center md:px-2'
                        : 'justify-between px-4'
                "
            >
                <div
                    class="flex items-center gap-2.5"
                    :class="sidebarCollapsed ? 'md:hidden' : ''"
                >
                    <span
                        class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-[#D8CCF8] font-semibold text-[#3B2874]"
                    >
                        T
                    </span>
                    <span
                        class="text-lg font-semibold tracking-tight text-[#3B2874]"
                    >
                        Trellis
                    </span>
                </div>

                <button
                    type="button"
                    class="hidden size-8 items-center justify-center rounded-lg text-[#78716C] transition hover:bg-white/70 hover:text-[#3B2874] md:inline-flex"
                    :title="
                        sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'
                    "
                    :aria-label="
                        sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'
                    "
                    :aria-expanded="!sidebarCollapsed"
                    @click="toggleSidebar"
                >
                    <PanelLeftOpen v-if="sidebarCollapsed" class="size-4.5" />
                    <PanelLeftClose v-else class="size-4.5" />
                </button>

                <button
                    type="button"
                    class="inline-flex size-8 items-center justify-center rounded-lg text-[#78716C] hover:bg-white/70 hover:text-[#3B2874] md:hidden"
                    aria-label="Close navigation menu"
                    @click="mobileMenuOpen = false"
                >
                    <X class="size-4.5" />
                </button>
            </div>

            <div
                class="space-y-4 py-4"
                :class="sidebarCollapsed ? 'px-3 md:px-2' : 'px-3'"
            >
                <div :class="sidebarCollapsed ? 'md:hidden' : ''">
                    <div class="mb-1.5 flex items-center justify-between px-2">
                        <label
                            for="workspace-switcher"
                            class="flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-[#78716C] uppercase"
                        >
                            <Building2 class="size-3.5" />
                            Workspace
                        </label>
                        <button
                            type="button"
                            class="text-[11px] font-semibold text-[#5B4699] hover:underline"
                            @click="newWorkspaceOpen = true"
                        >
                            + New
                        </button>
                    </div>
                    <div class="relative">
                        <select
                            id="workspace-switcher"
                            :value="activeWorkspace?.id ?? ''"
                            class="h-10 w-full appearance-none rounded-xl border border-[#E6E2DA] bg-white pr-8 pl-3 text-sm font-medium outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC]"
                            @change="onWorkspaceChange"
                        >
                            <option
                                v-for="workspace in auth.workspaces"
                                :key="workspace.id"
                                :value="workspace.id"
                            >
                                {{ workspace.name }}
                            </option>
                        </select>
                        <ChevronDown
                            class="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-[#78716C]"
                        />
                    </div>
                </div>

                <div :class="sidebarCollapsed ? 'md:hidden' : ''">
                    <div class="mb-1.5 flex items-center justify-between px-2">
                        <label
                            for="project-selector"
                            class="flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-[#78716C] uppercase"
                        >
                            <FolderKanban class="size-3.5" />
                            Project
                        </label>
                        <button
                            type="button"
                            class="text-[11px] font-semibold text-[#5B4699] hover:underline"
                            @click="newProjectOpen = true"
                        >
                            + New Project
                        </button>
                    </div>
                    <div class="relative">
                        <select
                            id="project-selector"
                            :value="activeProject?.id ?? ''"
                            :disabled="loadingProjects || projects.length === 0"
                            class="h-10 w-full appearance-none rounded-xl border border-[#E6E2DA] bg-white pr-8 pl-3 text-sm font-medium outline-none focus:border-[#B8A6EA] focus:ring-4 focus:ring-[#EDE8FC] disabled:opacity-60"
                            @change="onProjectChange"
                        >
                            <option v-if="projects.length === 0" value="">
                                {{
                                    loadingProjects ? 'Loading…' : 'No projects'
                                }}
                            </option>
                            <option
                                v-for="project in projects"
                                :key="project.id"
                                :value="project.id"
                            >
                                {{ project.key }} · {{ project.name }}
                            </option>
                        </select>
                        <ChevronDown
                            class="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-[#78716C]"
                        />
                    </div>
                </div>

                <div
                    v-if="sidebarCollapsed"
                    class="hidden flex-col items-center gap-2 md:flex"
                >
                    <button
                        type="button"
                        class="flex size-10 items-center justify-center rounded-xl border border-[#E6E2DA] bg-white text-[#5B4699] transition hover:border-[#B8A6EA]"
                        :title="`Workspace: ${activeWorkspace?.name ?? 'Select workspace'} (click to expand)`"
                        aria-label="Expand sidebar to switch workspace"
                        @click="expandSidebar"
                    >
                        <Building2 class="size-4.5" />
                    </button>
                    <button
                        type="button"
                        class="flex size-10 items-center justify-center rounded-xl border border-[#E6E2DA] bg-white text-[#5B4699] transition hover:border-[#B8A6EA]"
                        :title="`Project: ${activeProject ? `${activeProject.key} · ${activeProject.name}` : 'Select project'} (click to expand)`"
                        aria-label="Expand sidebar to switch project"
                        @click="expandSidebar"
                    >
                        <FolderKanban class="size-4.5" />
                    </button>
                </div>
            </div>

            <nav
                class="flex-1 space-y-1 overflow-y-auto"
                :class="sidebarCollapsed ? 'px-3 md:px-2' : 'px-3'"
                aria-label="Project navigation"
            >
                <RouterLink
                    v-for="item in navigation"
                    :key="item.key"
                    :to="item.to"
                    :title="sidebarCollapsed ? item.label : undefined"
                    class="flex items-center rounded-xl py-2.5 text-sm font-medium transition"
                    :class="[
                        sidebarCollapsed
                            ? 'gap-2.5 px-3 md:justify-center md:px-0'
                            : 'gap-2.5 px-3',
                        section === item.key
                            ? 'bg-[#EDE8FC] text-[#5B4699]'
                            : 'text-[#57534E] hover:bg-white/70 hover:text-[#3B2874]',
                    ]"
                >
                    <component :is="item.icon" class="size-4.5 shrink-0" />
                    <span :class="sidebarCollapsed ? 'md:hidden' : ''">
                        {{ item.label }}
                    </span>
                </RouterLink>

                <div
                    v-if="activeWorkspace !== null"
                    class="mt-3 space-y-1 border-t border-[#E6E2DA] pt-3"
                >
                    <RouterLink
                        :to="`/workspaces/${activeWorkspace.id}/worklogs`"
                        :title="sidebarCollapsed ? 'Worklogs' : undefined"
                        class="flex items-center rounded-xl py-2.5 text-sm font-medium transition"
                        :class="[
                            sidebarCollapsed
                                ? 'gap-2.5 px-3 md:justify-center md:px-0'
                                : 'gap-2.5 px-3',
                            section === 'workspace-worklogs'
                                ? 'bg-[#EDE8FC] text-[#5B4699]'
                                : 'text-[#57534E] hover:bg-white/70 hover:text-[#3B2874]',
                        ]"
                    >
                        <Clock class="size-4.5 shrink-0" />
                        <span :class="sidebarCollapsed ? 'md:hidden' : ''">
                            Worklogs
                        </span>
                    </RouterLink>
                    <RouterLink
                        v-if="isWorkspaceAdmin"
                        :to="`/workspaces/${activeWorkspace.id}/settings`"
                        :title="
                            sidebarCollapsed ? 'Workspace & Team' : undefined
                        "
                        class="flex items-center rounded-xl py-2.5 text-sm font-medium transition"
                        :class="[
                            sidebarCollapsed
                                ? 'gap-2.5 px-3 md:justify-center md:px-0'
                                : 'gap-2.5 px-3',
                            section === 'workspace'
                                ? 'bg-[#EDE8FC] text-[#5B4699]'
                                : 'text-[#57534E] hover:bg-white/70 hover:text-[#3B2874]',
                        ]"
                    >
                        <Users class="size-4.5 shrink-0" />
                        <span :class="sidebarCollapsed ? 'md:hidden' : ''">
                            Workspace &amp; Team
                        </span>
                    </RouterLink>
                </div>
            </nav>

            <div
                class="mt-auto border-t border-[#E6E2DA] p-4 text-xs leading-5 text-[#78716C]"
                :class="sidebarCollapsed ? 'md:hidden' : ''"
            >
                Plan clearly. Ship calmly.
            </div>
        </aside>

        <div
            class="flex min-w-0 flex-1 flex-col transition-all duration-200"
            :class="sidebarCollapsed ? 'md:ml-16' : 'md:ml-60'"
        >
            <header
                class="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-[#E6E2DA] bg-[#FAF9F6]/95 px-4 backdrop-blur sm:px-6"
            >
                <div class="flex min-w-0 items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl border border-[#E6E2DA] bg-white text-[#57534E] hover:border-[#B8A6EA] hover:text-[#3B2874] md:hidden"
                        aria-label="Open navigation menu"
                        @click="mobileMenuOpen = true"
                    >
                        <Menu class="size-4.5" />
                    </button>

                    <nav
                        class="flex min-w-0 items-center gap-2 text-sm"
                        aria-label="Breadcrumb"
                    >
                        <span class="hidden truncate text-[#78716C] sm:inline">
                            {{ activeWorkspace?.name ?? 'Workspace' }}
                        </span>
                        <template v-if="isProjectSection">
                            <span class="hidden text-[#D6D3D1] sm:inline"
                                >/</span
                            >
                            <span class="truncate font-medium text-[#3B2874]">
                                {{ activeProject?.name ?? 'Project' }}
                            </span>
                        </template>
                        <span class="text-[#D6D3D1]">/</span>
                        <span class="truncate text-[#78716C]">{{
                            sectionLabel
                        }}</span>
                    </nav>
                </div>

                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    <button
                        type="button"
                        class="flex h-9 items-center gap-2 rounded-xl border border-[#E6E2DA] bg-white px-3 text-sm text-[#78716C] transition hover:border-[#B8A6EA] hover:text-[#3B2874]"
                        aria-label="Open global search"
                        @click="searchOpen = true"
                    >
                        <Search class="size-4" />
                        <span class="hidden md:inline">Search issues…</span>
                        <kbd
                            class="hidden rounded border border-[#E6E2DA] bg-[#FAF9F6] px-1.5 py-0.5 font-mono text-[10px] text-[#78716C] lg:inline"
                        >
                            Ctrl K
                        </kbd>
                    </button>

                    <button
                        type="button"
                        :disabled="activeProject === null"
                        class="flex h-9 items-center gap-1.5 rounded-xl bg-[#D8CCF8] px-3 text-sm font-semibold text-[#3B2874] transition hover:bg-[#CBBBF3] disabled:cursor-not-allowed disabled:opacity-50 sm:px-4"
                        @click="createIssueOpen = true"
                    >
                        <Plus class="size-4" />
                        <span class="hidden sm:inline">Create Issue</span>
                        <span class="sm:hidden">Issue</span>
                    </button>

                    <NotificationBell />

                    <details class="relative">
                        <summary
                            class="flex cursor-pointer list-none items-center gap-2 rounded-xl px-2 py-1.5 hover:bg-[#F3F1ED]"
                        >
                            <span
                                class="flex size-8 items-center justify-center rounded-full bg-[#EDE8FC] text-xs font-semibold text-[#5B4699]"
                            >
                                {{ auth.user?.name?.slice(0, 1).toUpperCase() }}
                            </span>
                            <span
                                class="hidden max-w-28 truncate text-sm font-medium lg:inline"
                            >
                                {{ auth.user?.name }}
                            </span>
                            <ChevronDown class="size-3.5 text-[#78716C]" />
                        </summary>
                        <div
                            class="absolute right-0 mt-2 w-56 rounded-xl border border-[#E6E2DA] bg-white p-2 shadow-lg"
                        >
                            <div class="border-b border-[#F3F1ED] px-2 py-2">
                                <p class="truncate text-sm font-medium">
                                    {{ auth.user?.name }}
                                </p>
                                <p class="truncate text-xs text-[#78716C]">
                                    {{ auth.user?.email }}
                                </p>
                            </div>
                            <RouterLink
                                to="/account"
                                class="mt-1 flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left text-sm text-[#292524] hover:bg-[#F3F1ED]"
                                @click="
                                    ($event.currentTarget as HTMLElement)
                                        .closest('details')
                                        ?.removeAttribute('open')
                                "
                            >
                                <UserCog class="size-4 text-[#5B4699]" />
                                Account settings
                            </RouterLink>
                            <button
                                type="button"
                                class="mt-0.5 flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left text-sm text-red-700 hover:bg-red-50"
                                @click="logout"
                            >
                                <LogOut class="size-4" />
                                Log out
                            </button>
                        </div>
                    </details>
                </div>
            </header>

            <main class="flex min-w-0 flex-1 flex-col">
                <RouterView />
            </main>
        </div>

        <NewWorkspaceModal
            v-model:open="newWorkspaceOpen"
            @created="onWorkspaceCreated"
        />

        <NewProjectModal
            v-if="activeWorkspace !== null"
            v-model:open="newProjectOpen"
            :workspace-id="activeWorkspace.id"
            @created="onProjectCreated"
        />

        <CreateIssueModal
            v-if="activeProject !== null"
            v-model:open="createIssueOpen"
            :project="activeProject"
            @created="onIssueCreated"
        />

        <GlobalSearchModal
            v-model:open="searchOpen"
            :workspace-id="activeWorkspace?.id ?? null"
            :workspaces-count="auth.workspaces.length"
            :active-project="activeProject"
        />
    </div>
</template>
