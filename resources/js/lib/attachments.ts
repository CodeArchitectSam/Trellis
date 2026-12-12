import { api } from '@/lib/api';
import type { IssueAttachment } from '@/types/board';

export function formatAttachmentSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export async function uploadIssueAttachments(
    projectId: number,
    issueId: number,
    files: File[],
    options: { commentId?: number; worklogId?: number } = {},
): Promise<IssueAttachment[]> {
    const uploaded: IssueAttachment[] = [];

    for (const file of files) {
        const formData = new FormData();
        formData.append('file', file);

        if (options.commentId !== undefined) {
            formData.append('comment_id', String(options.commentId));
        }

        if (options.worklogId !== undefined) {
            formData.append('worklog_id', String(options.worklogId));
        }

        const response = await api.upload<{ data: IssueAttachment }>(
            `/projects/${projectId}/issues/${issueId}/attachments`,
            formData,
        );
        uploaded.push(response.data);
    }

    return uploaded;
}
