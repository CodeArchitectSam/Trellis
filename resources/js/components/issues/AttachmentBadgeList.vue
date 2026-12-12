<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { Download, FileText, Image as ImageIcon, Trash2 } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import { formatAttachmentSize } from '@/lib/attachments';
import type { IssueAttachment } from '@/types/board';

const props = withDefaults(
    defineProps<{
        projectId: number;
        issueId: number;
        attachments: IssueAttachment[];
        canDelete?: boolean;
    }>(),
    {
        canDelete: false,
    },
);

const emit = defineEmits<{
    deleted: [attachmentId: number];
}>();

const previews = ref<Record<number, string>>({});
const downloadingIds = ref<number[]>([]);
const deletingIds = ref<number[]>([]);

function isImage(attachment: IssueAttachment): boolean {
    return (attachment.mime_type ?? '').startsWith('image/');
}

function revokeAll(): void {
    for (const url of Object.values(previews.value)) {
        URL.revokeObjectURL(url);
    }
    previews.value = {};
}

async function loadPreviews(list: IssueAttachment[]): Promise<void> {
    for (const attachment of list) {
        if (!isImage(attachment) || previews.value[attachment.id]) {
            continue;
        }

        try {
            const blob = await api.fetchBlob(
                `/projects/${props.projectId}/issues/${props.issueId}/attachments/${attachment.id}/download`,
                { inline: 1 },
            );
            previews.value = {
                ...previews.value,
                [attachment.id]: URL.createObjectURL(blob),
            };
        } catch {
            // Fall back to icon.
        }
    }
}

watch(
    () => [props.issueId, props.attachments] as const,
    ([, list], prev) => {
        if (prev !== undefined && prev[0] !== props.issueId) {
            revokeAll();
        }
        void loadPreviews(list);
    },
    { immediate: true, deep: true },
);

onBeforeUnmount(() => {
    revokeAll();
});

async function downloadAttachment(attachment: IssueAttachment): Promise<void> {
    if (downloadingIds.value.includes(attachment.id)) {
        return;
    }

    downloadingIds.value = [...downloadingIds.value, attachment.id];

    try {
        const blob = await api.fetchBlob(
            `/projects/${props.projectId}/issues/${props.issueId}/attachments/${attachment.id}/download`,
        );
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = attachment.original_name;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        downloadingIds.value = downloadingIds.value.filter(
            (id) => id !== attachment.id,
        );
    }
}

async function deleteAttachment(attachment: IssueAttachment): Promise<void> {
    if (deletingIds.value.includes(attachment.id)) {
        return;
    }

    deletingIds.value = [...deletingIds.value, attachment.id];

    try {
        await api.delete(
            `/projects/${props.projectId}/issues/${props.issueId}/attachments/${attachment.id}`,
        );
        if (previews.value[attachment.id]) {
            URL.revokeObjectURL(previews.value[attachment.id]);
            const rest = { ...previews.value };
            delete rest[attachment.id];
            previews.value = rest;
        }
        emit('deleted', attachment.id);
        toast.success('Attachment removed');
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        deletingIds.value = deletingIds.value.filter(
            (id) => id !== attachment.id,
        );
    }
}
</script>

<template>
    <div v-if="attachments.length > 0" class="mt-2 flex flex-wrap gap-2">
        <div
            v-for="attachment in attachments"
            :key="attachment.id"
            class="flex max-w-xs items-center gap-2 rounded-lg border border-border bg-muted/25 px-2 py-1.5 text-xs"
        >
            <div
                class="flex size-7 shrink-0 items-center justify-center overflow-hidden rounded bg-muted"
            >
                <img
                    v-if="previews[attachment.id]"
                    :src="previews[attachment.id]"
                    :alt="attachment.original_name"
                    class="size-full object-cover"
                />
                <ImageIcon
                    v-else-if="isImage(attachment)"
                    class="size-3.5 text-muted-foreground"
                />
                <FileText v-else class="size-3.5 text-muted-foreground" />
            </div>

            <div class="min-w-0 flex-1">
                <p class="truncate text-[11px] font-medium text-foreground">
                    {{ attachment.original_name }}
                </p>
                <p class="text-[10px] text-muted-foreground">
                    {{ formatAttachmentSize(attachment.size_bytes) }}
                </p>
            </div>

            <div class="flex shrink-0 items-center gap-0.5">
                <button
                    type="button"
                    class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                    :disabled="downloadingIds.includes(attachment.id)"
                    aria-label="Download attachment"
                    @click.stop="downloadAttachment(attachment)"
                >
                    <Spinner
                        v-if="downloadingIds.includes(attachment.id)"
                        class="size-3"
                    />
                    <Download v-else class="size-3" />
                </button>
                <button
                    v-if="canDelete"
                    type="button"
                    class="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                    :disabled="deletingIds.includes(attachment.id)"
                    aria-label="Delete attachment"
                    @click.stop="deleteAttachment(attachment)"
                >
                    <Spinner
                        v-if="deletingIds.includes(attachment.id)"
                        class="size-3"
                    />
                    <Trash2 v-else class="size-3" />
                </button>
            </div>
        </div>
    </div>
</template>
