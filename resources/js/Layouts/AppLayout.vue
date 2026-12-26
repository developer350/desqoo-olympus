<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppHeader from '@/Components/AppHeader.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Sidebar from '@/Components/Sidebar.vue';
import type { BreadcrumbItem } from '@/types/navigation';

const SIDEBAR_STORAGE_KEY = 'sparta_sidebar_collapsed';

interface Props {
    title: string;
    breadcrumbs?: BreadcrumbItem[];
    pageTitle?: string;
    pageSubtitle?: string;
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
    pageTitle: undefined,
    pageSubtitle: undefined,
});

const sidebarCollapsed = ref(false);
const mobileSidebarOpen = ref(false);
const headerRef = ref<InstanceType<typeof AppHeader> | null>(null);

let removeNavigateListener: (() => void) | null = null;

function readSidebarPreference(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }
    try {
        return window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === 'true';
    } catch {
        return false;
    }
}

function writeSidebarPreference(collapsed: boolean): void {
    if (typeof window === 'undefined') {
        return;
    }
    try {
        window.localStorage.setItem(
            SIDEBAR_STORAGE_KEY,
            collapsed ? 'true' : 'false'
        );
    } catch {
        // Ignore storage write errors in restricted browser contexts
    }
}

function toggleSidebar(): void {
    sidebarCollapsed.value = !sidebarCollapsed.value;
    writeSidebarPreference(sidebarCollapsed.value);
}

function openMobileSidebar(): void {
    mobileSidebarOpen.value = true;
}

function closeMobileSidebar(): void {
    mobileSidebarOpen.value = false;
}

function restoreMobileMenuFocus(): void {
    headerRef.value?.focusMobileMenuButton();
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && mobileSidebarOpen.value) {
        closeMobileSidebar();
    }
}

watch(mobileSidebarOpen, (open) => {
    if (typeof document === 'undefined') {
        return;
    }
    document.body.style.overflow = open ? 'hidden' : '';
});

onMounted(() => {
    sidebarCollapsed.value = readSidebarPreference();
    document.addEventListener('keydown', handleKeydown);
    removeNavigateListener = router.on('navigate', () => {
        closeMobileSidebar();
    });
});

onUnmounted(() => {
    document.removeEventListener('keydown', handleKeydown);
    if (removeNavigateListener) {
        removeNavigateListener();
        removeNavigateListener = null;
    }
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
});
</script>

<template>
    <Head :title="title" />

    <div class="min-h-screen bg-slate-50 text-slate-900">
        <!-- Skip to content link -->
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-blue-700 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white focus:shadow-lg"
        >
            Skip to main content
        </a>

        <Sidebar
            :collapsed="sidebarCollapsed"
            :mobile-open="mobileSidebarOpen"
            @close-mobile="closeMobileSidebar"
            @restore-focus="restoreMobileMenuFocus"
        />

        <div
            class="flex min-h-screen flex-col transition-[padding] duration-200 ease-in-out"
            :class="sidebarCollapsed ? 'lg:pl-[72px]' : 'lg:pl-64'"
        >
            <AppHeader
                ref="headerRef"
                :title="title"
                :breadcrumbs="breadcrumbs"
                :sidebar-collapsed="sidebarCollapsed"
                @toggle-sidebar="toggleSidebar"
                @open-mobile-sidebar="openMobileSidebar"
            />

            <main id="main-content" class="flex-1">
                <div class="mx-auto max-w-[1600px] p-4 sm:p-6 lg:p-8">
                    <PageHeader
                        v-if="pageTitle"
                        :title="pageTitle"
                        :subtitle="pageSubtitle"
                    />
                    <slot />
                </div>
            </main>
        </div>
    </div>
</template>
