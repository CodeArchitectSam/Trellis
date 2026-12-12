<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link2, Plus, Trash2 } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import { ISSUE_LINK_TYPES, categoryClass, linkTypeLabel } from '@/lib/board';
import { useBoardStore } from '@/stores/board';
import type {
    BoardIssue,
    IssueLink,
    IssueLinkType,
    Paginated,
} from '@/types/board';

const props = defineProps<{
    projectId: number;
    issueId: number;
    links: IssueLink[];
}>();

const emit = defineEmits<{
    added: [link: IssueLink];
    removed: [linkId: number];
    'open-issue': [issueId: number];
}>();

const board = useBoardStore();
const fallbackIssues = ref<BoardIssue[]>([]);
const linkType = ref<IssueLinkType>('blocks');
const targetIssueId = ref('');
const adding = ref(false);
const removingIds = ref<number[]>([]);

const candidateIssues = computed<BoardIssue[]>(() => {
    const source =
        board.project?.id === props.projectId && board.issues.length > 0
            ? board.issues
            : fallbackIssues.value;

    return source
        .filter((issue) => issue.id !== props.issueId)
        .sort((left, right) => left.issue_number - right.issue_number);
});

async function ensureCandidateIssues(): Promise<void> {
    if (board.project?.id === props.projectId && board.issues.length > 0) {
        return;
    }

    try {
        const response = await api.get<Paginated<BoardIssue>>(
            `/projects/${props.projectId}/issues`,
            { query: { per_page: 100, page: 1 } },
        );
        fallbackIssues.value = response.data;
    } catch {
        // Ignore; dropdown will stay empty until board loads.
    }
}

watch(
    () => [props.projectId, props.issueId],
    () => {
        targetIssueId.value = '';
        void ensureCandidateIssues();
    },
    { immediate: true },
);

async function createLink(): Promise<void> {
    if (targetIssueId.value === '' || adding.value) {
        return;
    }

    adding.value = true;

    try {
        const response = await api.post<{ data: IssueLink }>(
            `/projects/${props.projectId}/issues/${props.issueId}/links`,
            {
                type: linkType.value,
                target_issue_id: Number(targetIssueId.value),
            },
        );

        targetIssueId.value = '';
        emit('added', response.data);
        toast.success('Issue linked');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        adding.value = false;
    }
}

async function removeLink(linkId: number): Promise<void> {
    if (removingIds.value.includes(linkId)) {
        return;
    }

    removingIds.value = [...removingIds.value, linkId];

    try {
        await api.delete(
            `/projects/${props.projectId}/issues/${props.issueId}/links/${linkId}`,
        );
        emit('removed', linkId);
        toast.success('Link removed');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        removingIds.value = removingIds.value.filter((id) => id !== linkId);
    }
}
</script>

<template>
    <section class="space-y-2.5">
        <h3 class="flex items-center gap-1.5 text-sm font-semibold">
            <Link2 class="size-4 text-muted-foreground" />
            Linked issues
            <span class="text-xs font-normal text-muted-foreground">
                {{ links.length }}
            </span>
        </h3>

        <ul
            v-if="links.length > 0"
            class="divide-y divide-border rounded-lg border border-border"
        >
            <li
                v-for="link in links"
                :key="link.id"
                class="flex items-center gap-2 px-3 py-2"
            >
                <Badge
                    variant="outline"
                    class="shrink-0 px-1.5 py-0 text-[10px]"
                >
                    {{ linkTypeLabel(link.type) }}
                </Badge>

                <button
                    type="button"
                    class="flex min-w-0 flex-1 items-center gap-2 text-left hover:underline"
                    @click="emit('open-issue', link.issue.id)"
                >
                    <span
                        class="shrink-0 font-mono text-[11px] text-muted-foreground"
                    >
                        {{ link.issue.key }}
                    </span>
                    <span class="min-w-0 flex-1 truncate text-xs font-medium">
                        {{ link.issue.title }}
                    </span>
                </button>

                <Badge
                    v-if="link.issue.status"
                    variant="outline"
                    class="shrink-0 px-1.5 py-0 text-[10px]"
                    :class="categoryClass(link.issue.status.category)"
                >
                    {{ link.issue.status.name }}
                </Badge>

                <Button
                    type="button"
                    size="icon-sm"
                    variant="ghost"
                    class="text-muted-foreground hover:text-destructive"
                    :disabled="removingIds.includes(link.id)"
                    aria-label="Remove link"
                    @click="removeLink(link.id)"
                >
                    <Spinner
                        v-if="removingIds.includes(link.id)"
                        class="size-3.5"
                    />
                    <Trash2 v-else class="size-3.5" />
                </Button>
            </li>
        </ul>

        <p v-else class="text-xs text-muted-foreground">
            No linked issues yet. Track blockers, duplicates, or related work.
        </p>

        <form
            class="grid min-w-0 gap-2 sm:grid-cols-[140px_minmax(0,1fr)_auto]"
            @submit.prevent="createLink"
        >
            <select
                v-model="linkType"
                class="h-8 w-full min-w-0 rounded-md border border-input bg-background px-2 text-xs"
                aria-label="Link relationship"
            >
                <option
                    v-for="type in ISSUE_LINK_TYPES"
                    :key="type"
                    :value="type"
                >
                    {{ linkTypeLabel(type) }}
                </option>
            </select>

            <select
                v-model="targetIssueId"
                class="h-8 w-full max-w-full min-w-0 truncate rounded-md border border-input bg-background px-2 text-xs"
                aria-label="Target issue"
            >
                <option value="">Select an issue…</option>
                <option
                    v-for="candidate in candidateIssues"
                    :key="candidate.id"
                    :value="String(candidate.id)"
                    :title="`${candidate.key} · ${candidate.title}`"
                >
                    {{
                        `${candidate.key} · ${candidate.title}`.length > 72
                            ? `${candidate.key} · ${candidate.title}`.slice(
                                  0,
                                  69,
                              ) + '...'
                            : `${candidate.key} · ${candidate.title}`
                    }}
                </option>
            </select>

            <Button
                type="submit"
                size="sm"
                variant="outline"
                class="h-8"
                :disabled="targetIssueId === '' || adding"
            >
                <Spinner v-if="adding" class="size-3.5" />
                <Plus v-else class="size-4" />
                Link
            </Button>
        </form>
    </section>
</template>
