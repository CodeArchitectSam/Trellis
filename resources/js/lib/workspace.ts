import { api } from '@/lib/api';
import type { WorkspaceSummary } from '@/stores/auth';
import type { BoardProject, Paginated } from '@/types/board';

export async function fetchWorkspaceProjects(
    workspaceId: number,
): Promise<BoardProject[]> {
    const projects: BoardProject[] = [];
    let page = 1;

    for (let attempt = 0; attempt < 20; attempt += 1) {
        const response = await api.get<Paginated<BoardProject>>(
            `/workspaces/${workspaceId}/projects`,
            { query: { per_page: 100, page } },
        );

        projects.push(...response.data);

        if (!response.links?.next) {
            break;
        }

        page += 1;
    }

    return projects;
}

export async function findFirstProject(
    workspaces: WorkspaceSummary[],
): Promise<{ workspace: WorkspaceSummary; project: BoardProject } | null> {
    for (const workspace of workspaces) {
        const projects = await fetchWorkspaceProjects(workspace.id);

        if (projects.length > 0) {
            return { workspace, project: projects[0] };
        }
    }

    return null;
}
