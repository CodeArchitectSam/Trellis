<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import {
    Download,
    FileText,
    Image as ImageIcon,
    Paperclip,
    Trash2,
    Upload,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage } from '@/lib/api';
import type { IssueAttachment } from '@/types/board';

const props = defineProps<{
    projectId: number;
    issueId: number;
    attachments: IssueAttachment[];
}>();

const emit = defineEmits<{
    uploaded: [attachment: IssueAttachment];
    deleted: [attachmentId: number];
}>();

const fileInput = ref<HTMLInputElement | null>(null);
const uploading = ref(false);
const deletingIds = ref<number[]>([]);
const downloadingIds = ref<number[]>([]);
const dragging = ref(false);
const previews = ref<Record<number, string>>({});

function isImage(attachment: IssueAttachment): boolean {
    return (attachment.mime_type ?? '').startsWith('image/');
}

function formatSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function revokeAllPreviews(): void {
    for (const url of Object.values(previews.value)) {
        URL.revokeObjectURL(url);
    }

    previews.value = {};
}

async function loadImagePreviews(list: IssueAttachment[]): Promise<void> {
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
            // Fall back to generic file icon when preview cannot be fetched.
        }
    }
}

watch(
    () => [props.issueId, props.attachments] as const,
    ([, list], oldValue) => {
        if (oldValue !== undefined && oldValue[0] !== props.issueId) {
            revokeAllPreviews();
        }

        void loadImagePreviews(list);
    },
    { immediate: true, deep: true },
);

onBeforeUnmount(() => {
    revokeAllPreviews();
});

async function uploadFiles(fileList: FileList | null): Promise<void> {
    if (fileList === null || fileList.length === 0 || uploading.value) {
        return;
    }

    uploading.value = true;

    try {
        for (const file of Array.from(fileList)) {
            const formData = new FormData();
            formData.append('file', file);

            const response = await api.upload<{ data: IssueAttachment }>(
                `/projects/${props.projectId}/issues/${props.issueId}/attachments`,
                formData,
            );
            emit('uploaded', response.data);
        }

        toast.success(
            fileList.length === 1
                ? 'Attachment uploaded'
                : `${fileList.length} attachments uploaded`,
        );
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        uploading.value = false;

        if (fileInput.value !== null) {
            fileInput.value.value = '';
        }
    }
}

function onFileChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    void uploadFiles(target.files);
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    void uploadFiles(event.dataTransfer?.files ?? null);
}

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

        const preview = previews.value[attachment.id];
        if (preview) {
            URL.revokeObjectURL(preview);
            const next = { ...previews.value };
            delete next[attachment.id];
            previews.value = next;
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
    <section class="space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <h3 class="flex items-center gap-1.5 text-sm font-semibold">
                <Paperclip class="size-4 text-muted-foreground" />
                Attachments
                <span class="text-xs font-normal text-muted-foreground">
                    {{ attachments.length }}
                </span>
            </h3>

            <input
                ref="fileInput"
                type="file"
                multiple
                class="hidden"
                @change="onFileChange"
            />
            <Button
                type="button"
                size="sm"
                variant="outline"
                class="h-7 gap-1 px-2 text-xs"
                :disabled="uploading"
                @click="fileInput?.click()"
            >
                <Spinner v-if="uploading" class="size-3.5" />
                <Upload v-else class="size-3.5" />
                Upload
            </Button>
        </div>

        <div
            class="rounded-lg border border-dashed p-3 text-center text-xs transition"
            :class="
                dragging
                    ? 'border-primary bg-primary/5 text-foreground'
                    : 'border-border text-muted-foreground'
            "
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            Drop files here or click Upload (max 10 MB per file).
        </div>

        <ul v-if="attachments.length > 0" class="space-y-2">
            <li
                v-for="attachment in attachments"
                :key="attachment.id"
                class="flex items-center gap-3 rounded-lg border border-border bg-card/60 p-2"
            >
                <div
                    class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-md bg-muted"
                >
                    <img
                        v-if="previews[attachment.id]"
                        :src="previews[attachment.id]"
                        :alt="attachment.original_name"
                        class="size-full object-cover"
                    />
                    <ImageIcon
                        v-else-if="isImage(attachment)"
                        class="size-4 text-muted-foreground"
                    />
                    <FileText v-else class="size-4 text-muted-foreground" />
                </div>

                <div class="min-w-0 flex-1">
                    <p class="truncate text-xs font-medium">
                        {{ attachment.original_name }}
                    </p>
                    <p class="text-[11px] text-muted-foreground">
                        {{ formatSize(attachment.size_bytes) }}
                        <template v-if="attachment.uploader">
                            · {{ attachment.uploader.name }}
                        </template>
                    </p>
                </div>

                <div class="flex shrink-0 items-center gap-1">
                    <Button
                        type="button"
                        size="icon-sm"
                        variant="ghost"
                        :disabled="downloadingIds.includes(attachment.id)"
                        aria-label="Download attachment"
                        @click="downloadAttachment(attachment)"
                    >
                        <Spinner
                            v-if="downloadingIds.includes(attachment.id)"
                            class="size-3.5"
                        />
                        <Download v-else class="size-3.5" />
                    </Button>
                    <Button
                        type="button"
                        size="icon-sm"
                        variant="ghost"
                        class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                        :disabled="deletingIds.includes(attachment.id)"
                        aria-label="Delete attachment"
                        @click="deleteAttachment(attachment)"
                    >
                        <Spinner
                            v-if="deletingIds.includes(attachment.id)"
                            class="size-3.5"
                        />
                        <Trash2 v-else class="size-3.5" />
                    </Button>
                </div>
            </li>
        </ul>
    </section>
</template>
