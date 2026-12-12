<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
    Clock,
    Mail,
    RefreshCw,
    Save,
    Shield,
    Trash2,
    UserPlus,
    Users,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { getInitials } from '@/composables/useInitials';
import { api, apiErrorMessage } from '@/lib/api';
import { useAuthStore, type WorkspaceSummary } from '@/stores/auth';
import type { BoardMember, Paginated } from '@/types/board';
import type { User } from '@/types';

type WorkspaceInvitation = {
    id: number;
    workspace_id: number;
    email: string;
    role: 'admin' | 'member';
    inviter?: User | null;
    accepted_at: string | null;
    created_at: string | null;
};

type InviteResponse =
    | { kind: 'member'; data: BoardMember }
    | { kind: 'invitation'; data: WorkspaceInvitation };

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

const workspaceId = computed(() => Number(route.params.workspaceId));

const workspace = ref<WorkspaceSummary | null>(null);
const members = ref<BoardMember[]>([]);
const invitations = ref<WorkspaceInvitation[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);

const savingWorkspace = ref(false);
const workspaceForm = ref({
    name: '',
    description: '',
});

const inviteEmail = ref('');
const inviteRole = ref<'member' | 'admin'>('member');
const inviting = ref(false);
const updatingMemberIds = ref<number[]>([]);
const revokingIds = ref<number[]>([]);

const removeTarget = ref<BoardMember | null>(null);
const removingMember = ref(false);

const deleteWorkspaceOpen = ref(false);
const deleteWorkspaceConfirm = ref('');
const deletingWorkspace = ref(false);

const isAdmin = computed(() => workspace.value?.current_user_role === 'admin');

const sortedMembers = computed(() =>
    [...members.value].sort((left, right) => {
        if (left.user.id === workspace.value?.owner_id) return -1;
        if (right.user.id === workspace.value?.owner_id) return 1;
        if (left.role !== right.role) {
            return left.role === 'admin' ? -1 : 1;
        }

        return left.user.name.localeCompare(right.user.name);
    }),
);

async function fetchAllMembers(id: number): Promise<BoardMember[]> {
    const collected: BoardMember[] = [];
    let page = 1;

    for (let attempt = 0; attempt < 20; attempt += 1) {
        const response = await api.get<Paginated<BoardMember>>(
            `/workspaces/${id}/members`,
            { query: { per_page: 100, page } },
        );
        collected.push(...response.data);

        if (!response.links?.next) {
            break;
        }

        page += 1;
    }

    return collected;
}

async function load(): Promise<void> {
    const id = workspaceId.value;

    if (!Number.isInteger(id) || id < 1) {
        return;
    }

    loading.value = true;
    error.value = null;

    try {
        const wsResponse = await api.get<{ data: WorkspaceSummary }>(
            `/workspaces/${id}`,
        );

        workspace.value = wsResponse.data;

        if (wsResponse.data.current_user_role !== 'admin') {
            await router.replace('/');

            return;
        }

        const [loadedMembers, invitesResponse] = await Promise.all([
            fetchAllMembers(id),
            api.get<{ data: WorkspaceInvitation[] }>(
                `/workspaces/${id}/invitations`,
            ),
        ]);

        workspaceForm.value = {
            name: wsResponse.data.name,
            description: wsResponse.data.description ?? '',
        };
        members.value = loadedMembers;
        invitations.value = invitesResponse.data;
    } catch (caught) {
        error.value = apiErrorMessage(caught);
    } finally {
        loading.value = false;
    }
}

async function saveWorkspace(): Promise<void> {
    if (!isAdmin.value || workspace.value === null || savingWorkspace.value) {
        return;
    }

    savingWorkspace.value = true;

    try {
        const response = await api.put<{ data: WorkspaceSummary }>(
            `/workspaces/${workspace.value.id}`,
            {
                name: workspaceForm.value.name.trim(),
                description: workspaceForm.value.description.trim() || null,
            },
        );

        workspace.value = {
            ...workspace.value,
            ...response.data,
        };
        await auth.fetchUser();
        toast.success('Workspace updated');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        savingWorkspace.value = false;
    }
}

async function inviteMember(): Promise<void> {
    const email = inviteEmail.value.trim();

    if (
        !isAdmin.value ||
        workspace.value === null ||
        email === '' ||
        inviting.value
    ) {
        return;
    }

    inviting.value = true;

    try {
        const response = await api.post<InviteResponse>(
            `/workspaces/${workspace.value.id}/invitations`,
            {
                email,
                role: inviteRole.value,
            },
        );

        if (response.kind === 'member') {
            members.value = [...members.value, response.data];
            invitations.value = invitations.value.filter(
                (item) => item.email.toLowerCase() !== email.toLowerCase(),
            );
            toast.success(`${response.data.user.name} added to workspace`);
        } else {
            invitations.value = [response.data, ...invitations.value];
            toast.success(
                `Invitation saved for ${response.data.email}. They will join automatically upon registering.`,
            );
        }

        inviteEmail.value = '';
        inviteRole.value = 'member';
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        inviting.value = false;
    }
}

async function updateRole(member: BoardMember, event: Event): Promise<void> {
    if (!isAdmin.value || workspace.value === null) {
        return;
    }

    const select = event.target as HTMLSelectElement;
    const role = select.value as 'admin' | 'member';

    if (role === member.role || updatingMemberIds.value.includes(member.id)) {
        return;
    }

    updatingMemberIds.value = [...updatingMemberIds.value, member.id];

    try {
        const response = await api.patch<{ data: BoardMember }>(
            `/workspaces/${workspace.value.id}/members/${member.id}`,
            { role },
        );
        members.value = members.value.map((candidate) =>
            candidate.id === member.id ? response.data : candidate,
        );
        toast.success(`Updated role for ${member.user.name}`);
    } catch (caught) {
        select.value = member.role;
        toast.error(apiErrorMessage(caught));
    } finally {
        updatingMemberIds.value = updatingMemberIds.value.filter(
            (id) => id !== member.id,
        );
    }
}

async function confirmRemoveMember(): Promise<void> {
    const member = removeTarget.value;

    if (
        !isAdmin.value ||
        workspace.value === null ||
        member === null ||
        removingMember.value
    ) {
        return;
    }

    removingMember.value = true;

    try {
        await api.delete(
            `/workspaces/${workspace.value.id}/members/${member.id}`,
        );
        members.value = members.value.filter(
            (candidate) => candidate.id !== member.id,
        );
        removeTarget.value = null;
        toast.success(`${member.user.name} removed from workspace`);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        removingMember.value = false;
    }
}

async function revokeInvitation(
    invitation: WorkspaceInvitation,
): Promise<void> {
    if (
        !isAdmin.value ||
        workspace.value === null ||
        revokingIds.value.includes(invitation.id)
    ) {
        return;
    }

    revokingIds.value = [...revokingIds.value, invitation.id];

    try {
        await api.delete(
            `/workspaces/${workspace.value.id}/invitations/${invitation.id}`,
        );
        invitations.value = invitations.value.filter(
            (item) => item.id !== invitation.id,
        );
        toast.success(`Invitation for ${invitation.email} revoked`);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        revokingIds.value = revokingIds.value.filter(
            (id) => id !== invitation.id,
        );
    }
}

async function confirmDeleteWorkspace(): Promise<void> {
    if (
        !isAdmin.value ||
        workspace.value === null ||
        deletingWorkspace.value ||
        deleteWorkspaceConfirm.value.trim() !== workspace.value.name
    ) {
        return;
    }

    deletingWorkspace.value = true;
    const deletedName = workspace.value.name;

    try {
        await api.delete(`/workspaces/${workspace.value.id}`);
        deleteWorkspaceOpen.value = false;
        auth.setActiveWorkspace(null);
        auth.setActiveProject(null);
        await auth.fetchUser();
        toast.success(`Workspace "${deletedName}" deleted`);
        await router.replace('/');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deletingWorkspace.value = false;
    }
}

watch(
    workspaceId,
    () => {
        void load();
    },
    { immediate: true },
);
</script>

<template>
    <div class="flex flex-1 flex-col gap-5 p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-xl font-semibold text-[#3B2874]">
                        {{ workspace?.name ?? 'Workspace & Team' }}
                    </h1>
                    <Badge
                        v-if="workspace?.current_user_role"
                        variant="secondary"
                        class="capitalize"
                    >
                        {{ workspace.current_user_role }}
                    </Badge>
                </div>
                <p class="mt-1 text-sm text-[#78716C]">
                    Manage workspace details, invite teammates, and configure
                    admin permissions.
                </p>
            </div>
            <Button
                size="sm"
                variant="outline"
                :disabled="loading"
                @click="load"
            >
                <RefreshCw
                    class="size-4"
                    :class="{ 'animate-spin': loading }"
                />
                Refresh
            </Button>
        </div>

        <p
            v-if="error"
            class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700"
            role="alert"
        >
            {{ error }}
        </p>

        <div
            v-else-if="workspace !== null && !isAdmin"
            class="rounded-2xl border border-[#E6E2DA] bg-white p-8 text-center"
        >
            <p class="font-medium text-[#3B2874]">Admin access required</p>
            <p class="mt-1 text-sm text-[#78716C]">
                Only workspace admins can access Workspace &amp; Team settings.
            </p>
        </div>

        <template v-else-if="isAdmin">
            <section class="rounded-2xl border border-[#E6E2DA] bg-white">
                <div class="border-b border-[#E6E2DA] px-5 py-4">
                    <h2 class="font-semibold text-[#3B2874]">
                        Workspace details
                    </h2>
                    <p class="mt-1 text-sm text-[#78716C]">
                        {{ workspace?.projects_count ?? 0 }} project{{
                            (workspace?.projects_count ?? 0) === 1 ? '' : 's'
                        }}
                        · {{ members.length }} member{{
                            members.length === 1 ? '' : 's'
                        }}
                    </p>
                </div>

                <form class="space-y-4 p-5" @submit.prevent="saveWorkspace">
                    <div class="space-y-1.5">
                        <label for="ws-name" class="text-xs font-medium">
                            Workspace name
                        </label>
                        <Input
                            id="ws-name"
                            v-model="workspaceForm.name"
                            :disabled="!isAdmin || savingWorkspace"
                            required
                            minlength="2"
                            maxlength="120"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label for="ws-description" class="text-xs font-medium">
                            Description
                        </label>
                        <textarea
                            id="ws-description"
                            v-model="workspaceForm.description"
                            :disabled="!isAdmin || savingWorkspace"
                            rows="3"
                            maxlength="2000"
                            placeholder="Describe what your team works on in this workspace…"
                            class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60"
                        />
                    </div>

                    <div v-if="isAdmin" class="flex justify-end">
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="
                                savingWorkspace ||
                                workspaceForm.name.trim().length < 2
                            "
                        >
                            <Spinner v-if="savingWorkspace" class="size-3.5" />
                            <Save v-else class="size-3.5" />
                            Save workspace
                        </Button>
                    </div>
                </form>
            </section>

            <section class="rounded-2xl border border-[#E6E2DA] bg-white">
                <div class="border-b border-[#E6E2DA] px-5 py-4">
                    <div class="flex items-center gap-2">
                        <Users class="size-4 text-[#5B4699]" />
                        <h2 class="font-semibold text-[#3B2874]">
                            Team members
                        </h2>
                    </div>
                    <p class="mt-1 text-sm text-[#78716C]">
                        Add existing Trellis users immediately or invite
                        teammates by email before they sign up.
                    </p>
                </div>

                <form
                    v-if="isAdmin"
                    class="grid items-end gap-3 border-b border-[#E6E2DA] bg-[#FAF9F6] p-4 sm:grid-cols-[1fr_140px_auto]"
                    @submit.prevent="inviteMember"
                >
                    <div class="space-y-1">
                        <label for="invite-email" class="text-xs font-medium">
                            Teammate email
                        </label>
                        <Input
                            id="invite-email"
                            v-model="inviteEmail"
                            type="email"
                            required
                            placeholder="teammate@company.com"
                            class="h-9 bg-white"
                        />
                    </div>
                    <div class="space-y-1">
                        <label for="invite-role" class="text-xs font-medium">
                            Role
                        </label>
                        <select
                            id="invite-role"
                            v-model="inviteRole"
                            class="h-9 w-full rounded-md border border-input bg-white px-2 text-sm"
                        >
                            <option value="member">Member</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="inviting || inviteEmail.trim() === ''"
                    >
                        <Spinner v-if="inviting" class="size-4" />
                        <UserPlus v-else class="size-4" />
                        Invite member
                    </Button>
                </form>

                <div class="divide-y divide-[#E6E2DA]">
                    <div
                        v-for="member in sortedMembers"
                        :key="member.id"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-3"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-[#EDE8FC] text-xs font-semibold text-[#5B4699]"
                            >
                                {{ getInitials(member.user.name) }}
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="truncate text-sm font-medium">
                                        {{ member.user.name }}
                                    </p>
                                    <Badge
                                        v-if="
                                            member.user.id ===
                                            workspace?.owner_id
                                        "
                                        variant="secondary"
                                        class="gap-1 px-1.5 py-0 text-[10px]"
                                    >
                                        <Shield class="size-3" />
                                        Owner
                                    </Badge>
                                    <Badge
                                        v-if="member.user.id === auth.user?.id"
                                        variant="outline"
                                        class="px-1.5 py-0 text-[10px]"
                                    >
                                        You
                                    </Badge>
                                </div>
                                <p class="truncate text-xs text-[#78716C]">
                                    {{ member.user.email }}
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <select
                                v-if="
                                    isAdmin &&
                                    member.user.id !== workspace?.owner_id
                                "
                                :value="member.role"
                                :disabled="
                                    updatingMemberIds.includes(member.id)
                                "
                                class="h-8 rounded-md border border-input bg-background px-2 text-xs font-medium"
                                :aria-label="`Role for ${member.user.name}`"
                                @change="updateRole(member, $event)"
                            >
                                <option value="member">Member</option>
                                <option value="admin">Admin</option>
                            </select>
                            <Badge v-else variant="outline" class="capitalize">
                                {{ member.role }}
                            </Badge>

                            <Button
                                v-if="
                                    isAdmin &&
                                    member.user.id !== workspace?.owner_id
                                "
                                size="sm"
                                variant="ghost"
                                class="text-red-600"
                                :aria-label="`Remove ${member.user.name}`"
                                @click="removeTarget = member"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </div>
                </div>

                <div
                    v-if="invitations.length > 0"
                    class="border-t border-[#E6E2DA] bg-[#FAF9F6]/60"
                >
                    <div
                        class="flex items-center gap-2 border-b border-[#E6E2DA] px-5 py-2.5 text-xs font-semibold tracking-wide text-[#78716C] uppercase"
                    >
                        <Clock class="size-3.5" />
                        Pending invitations ({{ invitations.length }})
                    </div>
                    <div class="divide-y divide-[#E6E2DA]">
                        <div
                            v-for="invitation in invitations"
                            :key="invitation.id"
                            class="flex flex-wrap items-center justify-between gap-3 px-5 py-3"
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <span
                                    class="flex size-8 shrink-0 items-center justify-center rounded-full border border-dashed border-[#B8A6EA] bg-white text-[#5B4699]"
                                >
                                    <Mail class="size-4" />
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium">
                                        {{ invitation.email }}
                                    </p>
                                    <p class="text-xs text-[#78716C]">
                                        Joins automatically on registration as
                                        <span class="font-medium capitalize">{{
                                            invitation.role
                                        }}</span>
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <Badge variant="outline" class="capitalize">
                                    {{ invitation.role }}
                                </Badge>
                                <Button
                                    v-if="isAdmin"
                                    size="sm"
                                    variant="ghost"
                                    class="text-red-600"
                                    :disabled="
                                        revokingIds.includes(invitation.id)
                                    "
                                    @click="revokeInvitation(invitation)"
                                >
                                    Revoke
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section
                v-if="isAdmin && workspace !== null"
                class="rounded-2xl border border-red-200 bg-white"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-4 px-5 py-4"
                >
                    <div>
                        <h2 class="font-semibold text-red-700">Danger zone</h2>
                        <p class="mt-1 text-sm text-[#78716C]">
                            Deleting this workspace removes all projects,
                            issues, sprints, and member access inside it.
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="destructive"
                        size="sm"
                        @click="
                            deleteWorkspaceConfirm = '';
                            deleteWorkspaceOpen = true;
                        "
                    >
                        <Trash2 class="size-4" />
                        Delete workspace
                    </Button>
                </div>
            </section>
        </template>
    </div>

    <Dialog
        :open="removeTarget !== null"
        @update:open="(open) => !open && (removeTarget = null)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Remove {{ removeTarget?.user.name }}?</DialogTitle>
                <DialogDescription>
                    They will immediately lose access to all projects and issues
                    in {{ workspace?.name }}.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="removingMember"
                    @click="removeTarget = null"
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="removingMember"
                    @click="confirmRemoveMember"
                >
                    <Spinner v-if="removingMember" class="size-4" />
                    Remove member
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="deleteWorkspaceOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Delete {{ workspace?.name }}?</DialogTitle>
                <DialogDescription>
                    Type
                    <strong class="text-foreground">{{
                        workspace?.name
                    }}</strong>
                    to permanently delete this workspace and everything inside
                    it.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-2">
                <label
                    for="delete-workspace-confirm"
                    class="text-xs font-medium"
                >
                    Workspace name
                </label>
                <Input
                    id="delete-workspace-confirm"
                    v-model="deleteWorkspaceConfirm"
                    :placeholder="workspace?.name"
                />
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="deletingWorkspace"
                    @click="deleteWorkspaceOpen = false"
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="
                        deletingWorkspace ||
                        deleteWorkspaceConfirm.trim() !== workspace?.name
                    "
                    @click="confirmDeleteWorkspace"
                >
                    <Spinner v-if="deletingWorkspace" class="size-4" />
                    Delete workspace
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
