import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { api, getAuthToken, setAuthToken } from '@/lib/api';

export type WorkspaceSummary = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    owner_id: number;
    current_user_role: 'admin' | 'member' | null;
    projects_count?: number;
    members_count?: number;
};

export type AuthUser = {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
    workspaces: WorkspaceSummary[];
};

type AuthResponse = {
    token: string;
    user: AuthUser;
};

const WORKSPACE_KEY = 'trellis_workspace';
const PROJECT_KEY = 'trellis_project';

function storedNumber(key: string): number | null {
    const value = Number(localStorage.getItem(key));

    return Number.isInteger(value) && value > 0 ? value : null;
}

export const useAuthStore = defineStore('auth', () => {
    const token = ref<string | null>(getAuthToken());
    const user = ref<AuthUser | null>(null);
    const ready = ref(false);
    const activeWorkspaceId = ref<number | null>(storedNumber(WORKSPACE_KEY));
    const activeProjectId = ref<number | null>(storedNumber(PROJECT_KEY));

    const isAuthenticated = computed(
        () => token.value !== null && user.value !== null,
    );
    const workspaces = computed<WorkspaceSummary[]>(
        () => user.value?.workspaces ?? [],
    );

    function applyAuth(response: AuthResponse): void {
        setAuthToken(response.token);
        token.value = response.token;
        user.value = response.user;
        ready.value = true;
    }

    function clear(): void {
        setAuthToken(null);
        token.value = null;
        user.value = null;
        ready.value = true;
    }

    async function login(email: string, password: string): Promise<void> {
        const response = await api.post<AuthResponse>('/login', {
            email,
            password,
        });

        applyAuth(response);
    }

    async function register(
        name: string,
        email: string,
        password: string,
        passwordConfirmation: string,
    ): Promise<void> {
        const response = await api.post<AuthResponse>('/register', {
            name,
            email,
            password,
            password_confirmation: passwordConfirmation,
        });

        applyAuth(response);
    }

    async function fetchUser(): Promise<AuthUser | null> {
        if (token.value === null) {
            user.value = null;
            ready.value = true;

            return null;
        }

        try {
            const response = await api.get<{ data: AuthUser }>('/user');
            user.value = response.data;

            return response.data;
        } catch {
            clear();

            return null;
        } finally {
            ready.value = true;
        }
    }

    async function bootstrap(): Promise<AuthUser | null> {
        if (ready.value) {
            return user.value;
        }

        return fetchUser();
    }

    async function logout(): Promise<void> {
        try {
            if (token.value !== null) {
                await api.post('/logout');
            }
        } finally {
            clear();
        }
    }

    function setActiveWorkspace(workspaceId: number | null): void {
        activeWorkspaceId.value = workspaceId;

        if (workspaceId === null) {
            localStorage.removeItem(WORKSPACE_KEY);
        } else {
            localStorage.setItem(WORKSPACE_KEY, String(workspaceId));
        }
    }

    function setActiveProject(projectId: number | null): void {
        activeProjectId.value = projectId;

        if (projectId === null) {
            localStorage.removeItem(PROJECT_KEY);
        } else {
            localStorage.setItem(PROJECT_KEY, String(projectId));
        }
    }

    return {
        token,
        user,
        ready,
        activeWorkspaceId,
        activeProjectId,
        isAuthenticated,
        workspaces,
        login,
        register,
        fetchUser,
        bootstrap,
        logout,
        clear,
        setActiveWorkspace,
        setActiveProject,
    };
});
