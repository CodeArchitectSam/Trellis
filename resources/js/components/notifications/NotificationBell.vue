<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Bell, CheckCheck } from '@lucide/vue';
import { api } from '@/lib/api';
import type { AppNotification } from '@/types/board';

const router = useRouter();

const open = ref(false);
const loading = ref(false);
const notifications = ref<AppNotification[]>([]);
const unreadCount = ref(0);
const containerRef = ref<HTMLElement | null>(null);
let pollTimer: number | null = null;

const hasUnread = computed(() => unreadCount.value > 0);

function describeNotification(item: AppNotification): string {
    const actor = item.data.actor?.name ?? 'Someone';
    const key = item.data.issue_key;

    switch (item.data.kind) {
        case 'mention':
            return `${actor} mentioned you in ${key}`;
        case 'assigned':
            return `${actor} assigned ${key} to you`;
        case 'comment':
            return `${actor} commented on ${key}`;
        case 'updated':
            return `${actor} updated ${key}`;
        case 'deleted':
            return `${actor} deleted ${key}`;
    }
}

function formatTime(value: string | null): string {
    if (!value) {
        return '';
    }

    return new Date(value).toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

async function fetchNotifications(): Promise<void> {
    if (loading.value) {
        return;
    }

    loading.value = true;

    try {
        const response = await api.get<{
            data: AppNotification[];
            meta: { unread_count: number };
        }>('/notifications');
        notifications.value = response.data;
        unreadCount.value = response.meta.unread_count;
    } catch {
        // Ignore transient polling failures.
    } finally {
        loading.value = false;
    }
}

async function markAllRead(): Promise<void> {
    try {
        await api.post('/notifications/read-all');
        const now = new Date().toISOString();
        notifications.value = notifications.value.map((item) => ({
            ...item,
            read_at: item.read_at ?? now,
        }));
        unreadCount.value = 0;
    } catch {
        // Ignore.
    }
}

async function openNotification(item: AppNotification): Promise<void> {
    open.value = false;

    if (item.read_at === null) {
        item.read_at = new Date().toISOString();
        unreadCount.value = Math.max(0, unreadCount.value - 1);
        void api.post(`/notifications/${item.id}/read`).catch(() => undefined);
    }

    if (item.data.kind === 'deleted') {
        await router.push({
            path: `/projects/${item.data.project_id}/board`,
        });

        return;
    }

    await router.push({
        path: `/projects/${item.data.project_id}/board`,
        query: { issue: String(item.data.issue_id) },
    });
}

function toggle(): void {
    open.value = !open.value;

    if (open.value) {
        void fetchNotifications();
    }
}

function onDocumentClick(event: MouseEvent): void {
    if (
        open.value &&
        containerRef.value !== null &&
        !containerRef.value.contains(event.target as Node)
    ) {
        open.value = false;
    }
}

function onWindowFocus(): void {
    void fetchNotifications();
}

onMounted(() => {
    void fetchNotifications();
    pollTimer = window.setInterval(() => {
        void fetchNotifications();
    }, 30000);
    document.addEventListener('click', onDocumentClick);
    window.addEventListener('focus', onWindowFocus);
});

onUnmounted(() => {
    if (pollTimer !== null) {
        window.clearInterval(pollTimer);
    }

    document.removeEventListener('click', onDocumentClick);
    window.removeEventListener('focus', onWindowFocus);
});
</script>

<template>
    <div ref="containerRef" class="relative">
        <button
            type="button"
            class="relative flex size-9 items-center justify-center rounded-xl border border-[#E6E2DA] bg-white text-[#57534E] transition hover:bg-[#F3F1ED] hover:text-[#3B2874]"
            aria-label="Notifications"
            @click="toggle"
        >
            <Bell class="size-4.5" />
            <span
                v-if="hasUnread"
                class="absolute -top-1 -right-1 flex min-w-4.5 items-center justify-center rounded-full bg-[#5B4699] px-1 text-[10px] font-semibold text-white"
            >
                {{ unreadCount > 99 ? '99+' : unreadCount }}
            </span>
        </button>

        <div
            v-if="open"
            class="absolute right-0 z-40 mt-2 w-80 overflow-hidden rounded-2xl border border-[#E6E2DA] bg-white shadow-xl sm:w-96"
        >
            <div
                class="flex items-center justify-between border-b border-[#E6E2DA] px-4 py-3"
            >
                <span class="text-sm font-semibold text-[#3B2874]">
                    Notifications
                </span>
                <button
                    v-if="hasUnread"
                    type="button"
                    class="inline-flex items-center gap-1 text-xs font-medium text-[#5B4699] hover:underline"
                    @click="markAllRead"
                >
                    <CheckCheck class="size-3.5" />
                    Mark all read
                </button>
            </div>

            <div class="max-h-96 divide-y divide-[#F3F1ED] overflow-y-auto">
                <p
                    v-if="notifications.length === 0"
                    class="px-4 py-8 text-center text-xs text-[#78716C]"
                >
                    You’re all caught up. Mentions, assignments, and comments
                    will appear here.
                </p>

                <button
                    v-for="item in notifications"
                    :key="item.id"
                    type="button"
                    class="flex w-full items-start gap-2.5 px-4 py-3 text-left transition hover:bg-[#FAF9F6]"
                    :class="item.read_at === null ? 'bg-[#EDE8FC]/30' : ''"
                    @click="openNotification(item)"
                >
                    <span
                        class="mt-1.5 size-2 shrink-0 rounded-full"
                        :class="
                            item.read_at === null
                                ? 'bg-[#5B4699]'
                                : 'bg-transparent'
                        "
                    />
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-medium text-[#292524]">
                            {{ describeNotification(item) }}
                        </p>
                        <p class="mt-0.5 truncate text-xs text-[#78716C]">
                            {{ item.data.issue_title }}
                        </p>
                        <p
                            v-if="item.data.excerpt"
                            class="mt-1 line-clamp-2 rounded bg-[#FAF9F6] px-2 py-1 text-[11px] text-[#57534E]"
                        >
                            {{ item.data.excerpt }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#A8A29E]">
                            {{ formatTime(item.created_at) }}
                        </p>
                    </div>
                </button>
            </div>
        </div>
    </div>
</template>
