<script setup lang="ts">
import { onMounted, onUnmounted } from 'vue';
import { useRouter } from 'vue-router';
import { Toaster } from '@/components/ui/sonner';
import { useAuthStore } from '@/stores/auth';

const router = useRouter();
const auth = useAuthStore();

function onUnauthorized(): void {
    auth.clear();
    void router.push('/login');
}

onMounted(() => {
    window.addEventListener('trellis:unauthorized', onUnauthorized);
});

onUnmounted(() => {
    window.removeEventListener('trellis:unauthorized', onUnauthorized);
});
</script>

<template>
    <RouterView />
    <Toaster />
</template>
