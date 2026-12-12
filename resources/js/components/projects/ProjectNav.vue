<script setup lang="ts">
import { RouterLink } from 'vue-router';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        projectId: number;
        active: 'board' | 'backlog' | 'list' | 'epics' | 'reports' | 'settings';
        canManage?: boolean;
    }>(),
    {
        canManage: false,
    },
);

type NavLink = {
    key: 'board' | 'backlog' | 'list' | 'epics' | 'reports' | 'settings';
    label: string;
    href: string;
};

const links = computed<NavLink[]>(() => {
    const base: NavLink[] = [
        {
            key: 'board',
            label: 'Board',
            href: `/projects/${props.projectId}/board`,
        },
        {
            key: 'backlog',
            label: 'Backlog',
            href: `/projects/${props.projectId}/backlog`,
        },
        {
            key: 'list',
            label: 'List',
            href: `/projects/${props.projectId}/list`,
        },
        {
            key: 'epics',
            label: 'Epics',
            href: `/projects/${props.projectId}/epics`,
        },
    ];

    if (props.canManage) {
        base.push(
            {
                key: 'reports',
                label: 'Reports',
                href: `/projects/${props.projectId}/reports`,
            },
            {
                key: 'settings',
                label: 'Settings',
                href: `/projects/${props.projectId}/settings`,
            },
        );
    }

    return base;
});
</script>

<template>
    <nav
        class="flex items-center gap-1 rounded-xl border border-border bg-card/60 p-1"
        aria-label="Project views"
    >
        <RouterLink
            v-for="link in links"
            :key="link.key"
            :to="link.href"
            class="rounded-lg px-3 py-1.5 text-sm font-medium transition"
            :class="
                link.key === active
                    ? 'bg-primary text-primary-foreground shadow-xs'
                    : 'text-muted-foreground hover:bg-muted hover:text-foreground'
            "
            :aria-current="link.key === active ? 'page' : undefined"
        >
            {{ link.label }}
        </RouterLink>
    </nav>
</template>
