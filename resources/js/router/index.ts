import {
    createRouter,
    createWebHistory,
    type RouteLocationNormalized,
} from 'vue-router';
import { useAuthStore } from '@/stores/auth';

const router = createRouter({
    history: createWebHistory(),
    routes: [
        {
            path: '/login',
            name: 'login',
            component: () => import('@/pages/spa/LoginView.vue'),
            meta: { guest: true, title: 'Log in' },
        },
        {
            path: '/register',
            name: 'register',
            component: () => import('@/pages/spa/RegisterView.vue'),
            meta: { guest: true, title: 'Create account' },
        },
        {
            path: '/auth/forgot-password',
            name: 'forgot-password',
            component: () => import('@/pages/spa/ForgotPasswordView.vue'),
            meta: { guest: true, title: 'Forgot password' },
        },
        {
            path: '/auth/reset-password',
            name: 'reset-password',
            component: () => import('@/pages/spa/ResetPasswordView.vue'),
            meta: { guest: true, title: 'Reset password' },
        },
        {
            path: '/',
            name: 'home',
            component: () => import('@/pages/spa/RootRedirect.vue'),
            meta: { requiresAuth: true, title: 'Trellis' },
        },
        {
            path: '/setup',
            name: 'setup',
            component: () => import('@/pages/spa/SetupView.vue'),
            meta: { requiresAuth: true, title: 'Set up your workspace' },
        },
        {
            path: '/',
            component: () => import('@/layouts/SpaAppLayout.vue'),
            meta: { requiresAuth: true },
            children: [
                {
                    path: 'account',
                    name: 'account-settings',
                    component: () =>
                        import('@/pages/spa/AccountSettingsView.vue'),
                    meta: { section: 'account', title: 'Account settings' },
                },
                {
                    path: 'workspaces/:workspaceId/settings',
                    name: 'workspace-settings',
                    component: () =>
                        import('@/pages/spa/WorkspaceSettingsView.vue'),
                    meta: {
                        section: 'workspace',
                        title: 'Workspace & Team',
                    },
                },
                {
                    path: 'workspaces/:workspaceId/worklogs',
                    name: 'workspace-worklogs',
                    component: () =>
                        import('@/pages/spa/WorkspaceWorklogsView.vue'),
                    meta: {
                        section: 'workspace-worklogs',
                        title: 'Workspace Worklogs',
                    },
                },
                {
                    path: 'projects/:id',
                    children: [
                        {
                            path: '',
                            redirect: (to) =>
                                `/projects/${String(to.params.id)}/board`,
                        },
                        {
                            path: 'board',
                            name: 'project-board',
                            component: () =>
                                import('@/pages/spa/ProjectSection.vue'),
                            meta: { section: 'board', title: 'Board' },
                        },
                        {
                            path: 'backlog',
                            name: 'project-backlog',
                            component: () =>
                                import('@/pages/spa/ProjectSection.vue'),
                            meta: {
                                section: 'backlog',
                                title: 'Backlog & Sprints',
                            },
                        },
                        {
                            path: 'list',
                            name: 'project-list',
                            component: () =>
                                import('@/pages/spa/ProjectSection.vue'),
                            meta: {
                                section: 'list',
                                title: 'List',
                            },
                        },
                        {
                            path: 'epics',
                            name: 'project-epics',
                            component: () =>
                                import('@/pages/spa/ProjectSection.vue'),
                            meta: { section: 'epics', title: 'Epics Roadmap' },
                        },
                        {
                            path: 'reports',
                            name: 'project-reports',
                            component: () =>
                                import('@/pages/spa/ProjectSection.vue'),
                            meta: {
                                section: 'reports',
                                title: 'Reports & Insights',
                            },
                        },
                        {
                            path: 'issues/:issueId',
                            name: 'project-issue-detail',
                            component: () =>
                                import('@/pages/spa/ProjectSection.vue'),
                            meta: {
                                section: 'issue',
                                title: 'Issue Details',
                            },
                        },
                        {
                            path: 'settings',
                            name: 'project-settings',
                            component: () =>
                                import('@/pages/spa/ProjectSection.vue'),
                            meta: {
                                section: 'settings',
                                title: 'Workflow & Fields',
                            },
                        },
                    ],
                },
            ],
        },
        {
            path: '/:pathMatch(.*)*',
            redirect: '/',
        },
    ],
    scrollBehavior: () => ({ top: 0 }),
});

router.beforeEach(async (to: RouteLocationNormalized) => {
    const auth = useAuthStore();
    await auth.bootstrap();

    if (to.meta.requiresAuth === true && !auth.isAuthenticated) {
        return {
            path: '/login',
            query: { redirect: to.fullPath },
        };
    }

    if (to.meta.guest === true && auth.isAuthenticated) {
        return '/';
    }

    if (to.name === 'workspace-settings' && auth.isAuthenticated) {
        const targetWorkspaceId = Number(to.params.workspaceId);
        const targetWorkspace = auth.workspaces.find(
            (workspace) => workspace.id === targetWorkspaceId,
        );

        if (
            targetWorkspace !== undefined &&
            targetWorkspace.current_user_role !== 'admin'
        ) {
            return '/';
        }
    }

    return true;
});

router.afterEach((to) => {
    const title = typeof to.meta.title === 'string' ? to.meta.title : null;
    document.title = title === null ? 'Trellis' : `${title} · Trellis`;
});

export default router;
