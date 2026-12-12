<script setup lang="ts">
import { GitPullRequest, Plus, Send, Trash2, Webhook } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import type { BoardProject, ProjectWebhook, WebhookEvent } from '@/types/board';

const props = defineProps<{
    project: BoardProject;
    canManage: boolean;
}>();

const ALL_EVENTS: { value: WebhookEvent; label: string }[] = [
    { value: 'issue.created', label: 'Issue created' },
    { value: 'issue.updated', label: 'Issue updated' },
    { value: 'issue.deleted', label: 'Issue deleted' },
    { value: 'comment.created', label: 'Comment posted' },
    { value: 'git_link.created', label: 'Git link added' },
];

const webhooks = ref<ProjectWebhook[]>([]);
const loading = ref(false);
const creating = ref(false);
const testingId = ref<number | null>(null);
const deletingId = ref<number | null>(null);

const gitSecretDraft = ref('');
const savingGitSecret = ref(false);
const hasGitSecret = ref(Boolean(props.project.has_git_webhook_secret));

const form = ref<{
    name: string;
    url: string;
    secret: string;
    events: WebhookEvent[];
}>({
    name: '',
    url: '',
    secret: '',
    events: ['issue.created', 'issue.updated'],
});

const gitWebhookEndpoint = computed<string>(() => {
    const origin = typeof window !== 'undefined' ? window.location.origin : '';

    return `${origin}/api/v1/integrations/git/${props.project.id}`;
});

async function load(): Promise<void> {
    if (!props.canManage) {
        return;
    }

    loading.value = true;

    try {
        const response = await api.get<{ data: ProjectWebhook[] }>(
            `/projects/${props.project.id}/webhooks`,
        );
        webhooks.value = response.data;
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        loading.value = false;
    }
}

function toggleEvent(eventName: WebhookEvent): void {
    if (form.value.events.includes(eventName)) {
        form.value.events = form.value.events.filter((e) => e !== eventName);
    } else {
        form.value.events = [...form.value.events, eventName];
    }
}

async function createWebhook(): Promise<void> {
    if (
        !props.canManage ||
        creating.value ||
        form.value.name.trim().length < 2 ||
        form.value.url.trim() === '' ||
        form.value.events.length === 0
    ) {
        return;
    }

    creating.value = true;

    try {
        const response = await api.post<{ data: ProjectWebhook }>(
            `/projects/${props.project.id}/webhooks`,
            {
                name: form.value.name.trim(),
                url: form.value.url.trim(),
                secret: form.value.secret.trim() || null,
                events: form.value.events,
            },
        );
        webhooks.value = [...webhooks.value, response.data];
        form.value.name = '';
        form.value.url = '';
        form.value.secret = '';
        toast.success('Webhook subscription created');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        creating.value = false;
    }
}

async function testWebhook(webhook: ProjectWebhook): Promise<void> {
    if (!props.canManage || testingId.value !== null) {
        return;
    }

    testingId.value = webhook.id;

    try {
        const response = await api.post<{
            data: ProjectWebhook;
            meta: { status: number | null; error: string | null };
        }>(`/projects/${props.project.id}/webhooks/${webhook.id}/test`);

        webhooks.value = webhooks.value.map((candidate) =>
            candidate.id === webhook.id ? response.data : candidate,
        );

        if (response.meta.error) {
            toast.error(`Ping failed: ${response.meta.error}`);
        } else {
            toast.success(
                `Ping succeeded (HTTP ${response.meta.status ?? 200})`,
            );
        }
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        testingId.value = null;
    }
}

async function deleteWebhook(webhook: ProjectWebhook): Promise<void> {
    if (!props.canManage || deletingId.value !== null) {
        return;
    }

    deletingId.value = webhook.id;

    try {
        await api.delete(
            `/projects/${props.project.id}/webhooks/${webhook.id}`,
        );
        webhooks.value = webhooks.value.filter(
            (candidate) => candidate.id !== webhook.id,
        );
        toast.success('Webhook deleted');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deletingId.value = null;
    }
}

async function saveGitSecret(): Promise<void> {
    const trimmed = gitSecretDraft.value.trim();

    if (!props.canManage || savingGitSecret.value || trimmed.length < 8) {
        return;
    }

    savingGitSecret.value = true;

    try {
        const response = await api.put<{ data: BoardProject }>(
            `/workspaces/${props.project.workspace_id}/projects/${props.project.id}`,
            { git_webhook_secret: trimmed },
        );
        hasGitSecret.value = Boolean(response.data.has_git_webhook_secret);
        gitSecretDraft.value = '';
        toast.success('GitHub / GitLab webhook secret updated');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        savingGitSecret.value = false;
    }
}

onMounted(() => {
    void load();
});
</script>

<template>
    <div v-if="canManage" class="space-y-6">
        <section class="rounded-2xl border border-[#E6E2DA] bg-white">
            <div class="border-b border-[#E6E2DA] px-5 py-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <GitPullRequest class="size-4 text-[#5B4699]" />
                        <h2 class="font-semibold text-[#3B2874]">
                            GitHub &amp; GitLab integration
                        </h2>
                    </div>
                    <Badge
                        :variant="hasGitSecret ? 'secondary' : 'outline'"
                        class="text-[11px]"
                    >
                        {{ hasGitSecret ? 'Secret configured' : 'Inactive' }}
                    </Badge>
                </div>
                <p class="mt-1 text-sm text-[#78716C]">
                    Point a GitHub or GitLab webhook at this URL to auto-link
                    pull requests, merge requests, and commits mentioning
                    <strong class="font-mono"
                        >{{ project.key }}-&lt;number&gt;</strong
                    >.
                </p>
            </div>

            <div class="space-y-3 p-5">
                <div class="space-y-1">
                    <span class="text-xs font-medium text-[#78716C]">
                        Webhook receiver URL
                    </span>
                    <Input
                        :model-value="gitWebhookEndpoint"
                        readonly
                        class="bg-[#FAF9F6] font-mono text-xs"
                        aria-label="Git webhook receiver URL"
                    />
                </div>

                <form
                    class="flex flex-wrap items-center gap-2"
                    @submit.prevent="saveGitSecret"
                >
                    <Input
                        v-model="gitSecretDraft"
                        type="password"
                        minlength="8"
                        maxlength="120"
                        :placeholder="
                            hasGitSecret
                                ? 'Enter new secret to rotate (min 8 chars)…'
                                : 'Set webhook secret (min 8 chars)…'
                        "
                        class="h-9 min-w-56 flex-1 text-xs"
                    />
                    <Button
                        type="submit"
                        size="sm"
                        class="h-9"
                        :disabled="
                            savingGitSecret || gitSecretDraft.trim().length < 8
                        "
                    >
                        <Spinner v-if="savingGitSecret" class="size-3.5" />
                        Save secret
                    </Button>
                </form>
            </div>
        </section>

        <section class="rounded-2xl border border-[#E6E2DA] bg-white">
            <div class="border-b border-[#E6E2DA] px-5 py-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <Webhook class="size-4 text-[#5B4699]" />
                        <h2 class="font-semibold text-[#3B2874]">
                            Outbound webhooks
                        </h2>
                    </div>
                    <span class="text-xs text-[#78716C]">
                        {{ webhooks.length }} endpoints
                    </span>
                </div>
                <p class="mt-1 text-sm text-[#78716C]">
                    Notify external services via HMAC-SHA256 signed HTTP POST
                    webhooks when issues or comments change.
                </p>
            </div>

            <div class="space-y-4 p-5">
                <div
                    v-if="loading"
                    class="py-4 text-center text-xs text-[#78716C]"
                >
                    Loading webhooks…
                </div>

                <div
                    v-else-if="webhooks.length === 0"
                    class="rounded-xl border border-dashed border-[#E6E2DA] p-4 text-center text-xs text-[#78716C]"
                >
                    No outbound webhooks configured yet.
                </div>

                <div v-else class="space-y-2">
                    <div
                        v-for="webhook in webhooks"
                        :key="webhook.id"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#E6E2DA] px-3.5 py-2.5"
                    >
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-medium">{{
                                    webhook.name
                                }}</span>
                                <Badge
                                    v-if="webhook.last_status_code !== null"
                                    variant="outline"
                                    class="font-mono text-[10px]"
                                >
                                    HTTP {{ webhook.last_status_code }}
                                </Badge>
                                <span
                                    v-if="webhook.last_error"
                                    class="text-[11px] text-red-600"
                                >
                                    {{ webhook.last_error }}
                                </span>
                            </div>
                            <p
                                class="truncate font-mono text-xs text-[#78716C]"
                            >
                                {{ webhook.url }}
                            </p>
                            <div class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="ev in webhook.events"
                                    :key="ev"
                                    variant="secondary"
                                    class="px-1.5 py-0 text-[10px]"
                                >
                                    {{ ev }}
                                </Badge>
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-7 gap-1 px-2 text-xs"
                                :disabled="testingId === webhook.id"
                                @click="testWebhook(webhook)"
                            >
                                <Spinner
                                    v-if="testingId === webhook.id"
                                    class="size-3"
                                />
                                <Send v-else class="size-3" />
                                Test ping
                            </Button>
                            <Button
                                type="button"
                                size="icon-sm"
                                variant="ghost"
                                class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                :disabled="deletingId === webhook.id"
                                aria-label="Delete webhook"
                                @click="deleteWebhook(webhook)"
                            >
                                <Trash2 class="size-3.5" />
                            </Button>
                        </div>
                    </div>
                </div>

                <form
                    class="space-y-3 rounded-xl border border-[#E6E2DA] bg-[#FAF9F6] p-3"
                    @submit.prevent="createWebhook"
                >
                    <div class="grid gap-2 sm:grid-cols-3">
                        <Input
                            v-model="form.name"
                            placeholder="Endpoint name (e.g. Slack bot)"
                            minlength="2"
                            maxlength="120"
                            class="h-9 bg-white text-xs"
                        />
                        <Input
                            v-model="form.url"
                            type="url"
                            placeholder="https://example.com/webhooks/trellis"
                            maxlength="500"
                            class="h-9 bg-white text-xs"
                        />
                        <Input
                            v-model="form.secret"
                            type="password"
                            placeholder="Optional signing secret"
                            maxlength="120"
                            class="h-9 bg-white text-xs"
                        />
                    </div>

                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex flex-wrap items-center gap-3 text-xs">
                            <label
                                v-for="ev in ALL_EVENTS"
                                :key="ev.value"
                                class="flex cursor-pointer items-center gap-1.5"
                            >
                                <input
                                    type="checkbox"
                                    :checked="form.events.includes(ev.value)"
                                    class="size-3.5 accent-[#5B4699]"
                                    @change="toggleEvent(ev.value)"
                                />
                                <span>{{ ev.label }}</span>
                            </label>
                        </div>

                        <Button
                            type="submit"
                            size="sm"
                            class="h-8"
                            :disabled="
                                creating ||
                                form.name.trim().length < 2 ||
                                form.url.trim() === '' ||
                                form.events.length === 0
                            "
                        >
                            <Spinner v-if="creating" class="size-3.5" />
                            <Plus v-else class="size-3.5" />
                            Add webhook
                        </Button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</template>
