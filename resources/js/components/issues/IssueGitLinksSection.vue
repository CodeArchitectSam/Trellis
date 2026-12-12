<script setup lang="ts">
import {
    ExternalLink,
    GitBranch,
    GitCommitHorizontal,
    GitPullRequest,
    Plus,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import type {
    GitLinkKind,
    GitLinkStatus,
    GitProvider,
    IssueExternalLink,
} from '@/types/board';

const props = withDefaults(
    defineProps<{
        projectId: number;
        issueId: number;
        links: IssueExternalLink[];
        canEdit?: boolean;
    }>(),
    {
        canEdit: true,
    },
);

const emit = defineEmits<{
    added: [link: IssueExternalLink];
    updated: [link: IssueExternalLink];
    removed: [linkId: number];
}>();

const adding = ref(false);
const saving = ref(false);
const deletingId = ref<number | null>(null);
const updatingId = ref<number | null>(null);

const form = ref<{
    provider: GitProvider;
    kind: GitLinkKind;
    url: string;
    title: string;
    status: GitLinkStatus;
    branch_name: string;
}>({
    provider: 'github',
    kind: 'pull_request',
    url: '',
    title: '',
    status: 'open',
    branch_name: '',
});

function statusClass(status: GitLinkStatus | null): string {
    switch (status) {
        case 'merged':
            return 'border-violet-500/30 bg-violet-500/10 text-violet-700 dark:text-violet-300';
        case 'closed':
            return 'border-slate-500/30 bg-slate-500/10 text-slate-600 dark:text-slate-300';
        default:
            return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
    }
}

async function addLink(): Promise<void> {
    if (!props.canEdit || saving.value || form.value.url.trim() === '') {
        return;
    }

    saving.value = true;

    try {
        const response = await api.post<{ data: IssueExternalLink }>(
            `/projects/${props.projectId}/issues/${props.issueId}/git-links`,
            {
                provider: form.value.provider,
                kind: form.value.kind,
                url: form.value.url.trim(),
                title: form.value.title.trim() || null,
                status: form.value.kind === 'commit' ? null : form.value.status,
                branch_name: form.value.branch_name.trim() || null,
            },
        );
        emit('added', response.data);
        form.value.url = '';
        form.value.title = '';
        form.value.branch_name = '';
        adding.value = false;
        toast.success('Git link added');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        saving.value = false;
    }
}

async function changeStatus(
    link: IssueExternalLink,
    event: Event,
): Promise<void> {
    if (!props.canEdit || updatingId.value !== null) {
        return;
    }

    const next = (event.target as HTMLSelectElement).value as GitLinkStatus;
    updatingId.value = link.id;

    try {
        const response = await api.patch<{ data: IssueExternalLink }>(
            `/projects/${props.projectId}/issues/${props.issueId}/git-links/${link.id}`,
            { status: next },
        );
        emit('updated', response.data);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        updatingId.value = null;
    }
}

async function removeLink(linkId: number): Promise<void> {
    if (!props.canEdit || deletingId.value !== null) {
        return;
    }

    deletingId.value = linkId;

    try {
        await api.delete(
            `/projects/${props.projectId}/issues/${props.issueId}/git-links/${linkId}`,
        );
        emit('removed', linkId);
        toast.success('Git link removed');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deletingId.value = null;
    }
}
</script>

<template>
    <div class="space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <h3 class="flex items-center gap-1.5 text-xs font-medium">
                <GitPullRequest class="size-3.5 text-muted-foreground" />
                Development (GitHub / GitLab)
            </h3>
            <button
                v-if="canEdit"
                type="button"
                class="flex items-center gap-1 text-[11px] text-primary hover:underline"
                @click="adding = !adding"
            >
                <Plus class="size-3" />
                Link PR / commit
            </button>
        </div>

        <div v-if="links.length > 0" class="space-y-1.5">
            <div
                v-for="link in links"
                :key="link.id"
                class="flex items-center justify-between gap-2 rounded-lg border border-border/80 bg-muted/20 px-2.5 py-2 text-xs"
            >
                <div class="min-w-0 flex-1 space-y-0.5">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <GitCommitHorizontal
                            v-if="link.kind === 'commit'"
                            class="size-3.5 shrink-0 text-muted-foreground"
                        />
                        <GitBranch
                            v-else-if="link.kind === 'branch'"
                            class="size-3.5 shrink-0 text-muted-foreground"
                        />
                        <GitPullRequest
                            v-else
                            class="size-3.5 shrink-0 text-muted-foreground"
                        />

                        <Badge
                            variant="outline"
                            class="px-1.5 py-0 text-[10px] uppercase"
                        >
                            {{ link.provider }}
                        </Badge>

                        <a
                            :href="link.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-w-0 items-center gap-1 truncate font-medium text-foreground hover:text-primary hover:underline"
                        >
                            <span class="truncate">{{ link.title }}</span>
                            <ExternalLink class="size-3 shrink-0" />
                        </a>
                    </div>

                    <div
                        v-if="link.branch_name || link.author_name"
                        class="flex flex-wrap items-center gap-2 pl-5 text-[11px] text-muted-foreground"
                    >
                        <span v-if="link.branch_name" class="font-mono">
                            {{ link.branch_name }}
                        </span>
                        <span v-if="link.author_name">
                            by {{ link.author_name }}
                        </span>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-1.5">
                    <select
                        v-if="
                            link.kind === 'pull_request' ||
                            link.kind === 'merge_request'
                        "
                        :value="link.status ?? 'open'"
                        :disabled="!canEdit || updatingId === link.id"
                        class="h-6 rounded-full border px-2 text-[10px] font-medium"
                        :class="statusClass(link.status)"
                        aria-label="PR status"
                        @change="changeStatus(link, $event)"
                    >
                        <option value="open">Open</option>
                        <option value="merged">Merged</option>
                        <option value="closed">Closed</option>
                    </select>

                    <button
                        v-if="canEdit"
                        type="button"
                        class="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                        aria-label="Remove git link"
                        :disabled="deletingId === link.id"
                        @click="removeLink(link.id)"
                    >
                        <Trash2 class="size-3" />
                    </button>
                </div>
            </div>
        </div>

        <p v-else class="text-xs text-muted-foreground">
            No pull requests, merge requests, or commits linked yet.
        </p>

        <form
            v-if="adding && canEdit"
            class="space-y-2 rounded-lg border border-border bg-muted/20 p-2.5"
            @submit.prevent="addLink"
        >
            <div class="grid gap-2 sm:grid-cols-3">
                <select
                    v-model="form.provider"
                    aria-label="Git provider"
                    class="h-8 rounded-md border border-input bg-background px-2 text-xs"
                >
                    <option value="github">GitHub</option>
                    <option value="gitlab">GitLab</option>
                </select>
                <select
                    v-model="form.kind"
                    aria-label="Git link type"
                    class="h-8 rounded-md border border-input bg-background px-2 text-xs"
                >
                    <option value="pull_request">Pull Request</option>
                    <option value="merge_request">Merge Request</option>
                    <option value="commit">Commit</option>
                    <option value="branch">Branch</option>
                </select>
                <select
                    v-if="form.kind !== 'commit'"
                    v-model="form.status"
                    aria-label="Git link status"
                    class="h-8 rounded-md border border-input bg-background px-2 text-xs"
                >
                    <option value="open">Open</option>
                    <option value="merged">Merged</option>
                    <option value="closed">Closed</option>
                </select>
            </div>

            <Input
                v-model="form.url"
                type="url"
                placeholder="https://github.com/org/repo/pull/42"
                class="h-8 bg-background text-xs"
                required
            />

            <div class="grid gap-2 sm:grid-cols-2">
                <Input
                    v-model="form.title"
                    placeholder="Title (optional)"
                    maxlength="255"
                    class="h-8 bg-background text-xs"
                />
                <Input
                    v-model="form.branch_name"
                    placeholder="Branch (optional)"
                    maxlength="160"
                    class="h-8 bg-background text-xs"
                />
            </div>

            <div class="flex justify-end gap-1.5">
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    class="h-7 px-2 text-xs"
                    @click="adding = false"
                >
                    Cancel
                </Button>
                <Button
                    type="submit"
                    size="sm"
                    class="h-7 px-2.5 text-xs"
                    :disabled="saving || form.url.trim() === ''"
                >
                    <Spinner v-if="saving" class="size-3" />
                    Save link
                </Button>
            </div>
        </form>
    </div>
</template>
