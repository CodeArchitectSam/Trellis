<script setup lang="ts">
import { Download, FileUp, Upload } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { api, apiErrorMessage, getAuthToken } from '@/lib/api';

const props = withDefaults(
    defineProps<{
        open: boolean;
        projectId: number;
        projectKey: string;
        canImport?: boolean;
    }>(),
    {
        canImport: true,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    imported: [];
}>();

const format = ref<'csv' | 'json'>('csv');
const payload = ref('');
const importing = ref(false);
const exportingFormat = ref<'csv' | 'json' | null>(null);
const importErrors = ref<string[]>([]);

async function downloadExport(kind: 'csv' | 'json'): Promise<void> {
    if (exportingFormat.value !== null) {
        return;
    }

    exportingFormat.value = kind;

    try {
        const token = getAuthToken();
        const headers: Record<string, string> = {
            Accept: kind === 'csv' ? 'text/csv' : 'application/json',
        };

        if (token !== null && token !== '') {
            headers.Authorization = `Bearer ${token}`;
        }

        const response = await fetch(
            `/api/v1/projects/${props.projectId}/issues/export?format=${kind}`,
            {
                method: 'GET',
                headers,
                credentials: 'same-origin',
            },
        );

        if (!response.ok) {
            throw new Error(`Export failed (HTTP ${response.status}).`);
        }

        const blob = await response.blob();
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `${props.projectKey.toLowerCase()}-issues.${kind}`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
        toast.success(`Exported issues as ${kind.toUpperCase()}`);
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        exportingFormat.value = null;
    }
}

async function onFileSelected(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    if (file.name.toLowerCase().endsWith('.json')) {
        format.value = 'json';
    } else if (file.name.toLowerCase().endsWith('.csv')) {
        format.value = 'csv';
    }

    payload.value = await file.text();
    input.value = '';
}

async function submitImport(): Promise<void> {
    if (!props.canImport || importing.value || payload.value.trim() === '') {
        return;
    }

    importing.value = true;
    importErrors.value = [];

    try {
        const response = await api.post<{
            meta: { imported_count: number; errors: string[] };
        }>(`/projects/${props.projectId}/issues/import`, {
            format: format.value,
            payload: payload.value,
        });

        importErrors.value = response.meta.errors ?? [];
        toast.success(
            `Imported ${response.meta.imported_count} issue${response.meta.imported_count === 1 ? '' : 's'}`,
        );
        emit('imported');

        if (importErrors.value.length === 0) {
            payload.value = '';
            emit('update:open', false);
        }
    } catch (caught) {
        toast.error(apiErrorMessage(caught));
    } finally {
        importing.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>Import &amp; Export Issues</DialogTitle>
                <DialogDescription>
                    Export {{ projectKey }} issues as CSV or JSON, or bulk
                    import new issues with optional parent keys, statuses, story
                    points, and labels.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-muted/30 p-3"
                >
                    <span class="text-xs font-medium"
                        >Export project issues</span
                    >
                    <div class="flex items-center gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="exportingFormat !== null"
                            @click="downloadExport('csv')"
                        >
                            <Spinner
                                v-if="exportingFormat === 'csv'"
                                class="size-3.5"
                            />
                            <Download v-else class="size-3.5" />
                            CSV
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="exportingFormat !== null"
                            @click="downloadExport('json')"
                        >
                            <Spinner
                                v-if="exportingFormat === 'json'"
                                class="size-3.5"
                            />
                            <Download v-else class="size-3.5" />
                            JSON
                        </Button>
                    </div>
                </div>

                <form
                    v-if="canImport"
                    class="space-y-3"
                    @submit.prevent="submitImport"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div
                            class="inline-flex rounded-lg border border-border bg-muted/40 p-0.5 text-xs"
                        >
                            <button
                                type="button"
                                class="rounded-md px-2.5 py-1 font-medium"
                                :class="
                                    format === 'csv'
                                        ? 'bg-background text-foreground shadow-2xs'
                                        : 'text-muted-foreground'
                                "
                                @click="format = 'csv'"
                            >
                                CSV
                            </button>
                            <button
                                type="button"
                                class="rounded-md px-2.5 py-1 font-medium"
                                :class="
                                    format === 'json'
                                        ? 'bg-background text-foreground shadow-2xs'
                                        : 'text-muted-foreground'
                                "
                                @click="format = 'json'"
                            >
                                JSON
                            </button>
                        </div>

                        <label
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-input bg-background px-2.5 py-1 text-xs font-medium hover:bg-muted"
                        >
                            <FileUp class="size-3.5" />
                            Load file
                            <input
                                type="file"
                                accept=".csv,.json,text/csv,application/json"
                                class="sr-only"
                                @change="onFileSelected"
                            />
                        </label>
                    </div>

                    <textarea
                        v-model="payload"
                        rows="8"
                        class="w-full rounded-lg border border-input bg-background p-2.5 font-mono text-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        :placeholder="
                            format === 'csv'
                                ? 'title,type,priority,status,story_points\nBuild webhook receiver,task,high,Backlog,3'
                                : '[{\x22title\x22: \x22Build webhook receiver\x22, \x22type\x22: \x22task\x22, \x22priority\x22: \x22high\x22}]'
                        "
                    />

                    <div
                        v-if="importErrors.length > 0"
                        class="max-h-24 overflow-y-auto rounded-lg border border-amber-300 bg-amber-50 p-2 text-xs text-amber-800"
                    >
                        <p v-for="(err, idx) in importErrors" :key="idx">
                            {{ err }}
                        </p>
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="emit('update:open', false)"
                        >
                            Close
                        </Button>
                        <Button
                            type="submit"
                            :disabled="importing || payload.trim() === ''"
                        >
                            <Spinner v-if="importing" class="size-3.5" />
                            <Upload v-else class="size-3.5" />
                            Import issues
                        </Button>
                    </DialogFooter>
                </form>
            </div>
        </DialogContent>
    </Dialog>
</template>
