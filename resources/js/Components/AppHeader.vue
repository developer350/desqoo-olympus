<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import {
    HelpCircle,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Search,
} from 'lucide-vue-next';
import Breadcrumbs from '@/Components/Breadcrumbs.vue';
import NotificationDropdown from '@/Components/NotificationDropdown.vue';
import UserDropdown from '@/Components/UserDropdown.vue';
import type { BreadcrumbItem } from '@/types/navigation';

interface Props {
    title: string;
    breadcrumbs?: BreadcrumbItem[];
    sidebarCollapsed: boolean;
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const emit = defineEmits<{
    (e: 'toggle-sidebar'): void;
    (e: 'open-mobile-sidebar'): void;
}>();

const searchQuery = ref('');
const searchFocused = ref(false);
const searchContainerRef = ref<HTMLElement | null>(null);
const searchInputRef = ref<HTMLInputElement | null>(null);
const mobileMenuButtonRef = ref<HTMLButtonElement | null>(null);
const helpOpen = ref(false);
const helpContainerRef = ref<HTMLElement | null>(null);

defineExpose({
    focusMobileMenuButton: () => {
        mobileMenuButtonRef.value?.focus();
    },
});

function dismissSearch(): void {
    searchFocused.value = false;
    searchInputRef.value?.blur();
}

function toggleHelp(): void {
    helpOpen.value = !helpOpen.value;
}

function handleDocumentClick(event: MouseEvent): void {
    if (
        helpOpen.value &&
        helpContainerRef.value &&
        !helpContainerRef.value.contains(event.target as Node)
    ) {
        helpOpen.value = false;
    }
}

function handleDocumentPointerdown(event: PointerEvent): void {
    if (
        searchFocused.value &&
        searchContainerRef.value &&
        !searchContainerRef.value.contains(event.target as Node)
    ) {
        dismissSearch();
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        if (helpOpen.value) {
            helpOpen.value = false;
        }
        if (searchFocused.value) {
            dismissSearch();
        }
    }
}

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('pointerdown', handleDocumentPointerdown);
    document.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('pointerdown', handleDocumentPointerdown);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <header
        class="sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-4 border-b border-slate-200 bg-white/95 px-4 backdrop-blur sm:px-6 lg:px-8"
    >
        <!-- Left: Sidebar toggles, Breadcrumbs & Title -->
        <div class="flex min-w-0 items-center gap-3">
            <!-- Mobile Hamburger -->
            <button
                ref="mobileMenuButtonRef"
                type="button"
                aria-label="Open navigation menu"
                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 lg:hidden"
                @click="emit('open-mobile-sidebar')"
            >
                <Menu class="h-[18px] w-[18px]" aria-hidden="true" />
            </button>

            <!-- Desktop Collapse Toggle -->
            <button
                type="button"
                :aria-label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                :aria-expanded="!sidebarCollapsed"
                class="hidden lg:inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                @click="emit('toggle-sidebar')"
            >
                <PanelLeftOpen
                    v-if="sidebarCollapsed"
                    class="h-[18px] w-[18px]"
                    aria-hidden="true"
                />
                <PanelLeftClose
                    v-else
                    class="h-[18px] w-[18px]"
                    aria-hidden="true"
                />
            </button>

            <div class="min-w-0">
                <Breadcrumbs :items="breadcrumbs" />
                <p class="truncate text-sm font-semibold text-slate-900 sm:text-base">
                    {{ title }}
                </p>
            </div>
        </div>

        <!-- Right: Search, Notifications, Help, User -->
        <div class="flex items-center gap-2 sm:gap-2.5">
            <!-- Interactive UI-only Search -->
            <div ref="searchContainerRef" class="relative hidden md:block">
                <div class="relative flex items-center">
                    <Search
                        class="pointer-events-none absolute left-3 h-4 w-4 text-slate-400"
                        aria-hidden="true"
                    />
                    <input
                        ref="searchInputRef"
                        v-model="searchQuery"
                        type="search"
                        aria-label="Search orders, machines, or modules"
                        placeholder="Search orders, lines..."
                        class="h-9 w-56 lg:w-64 rounded-lg border border-slate-200 bg-slate-50 pl-9 pr-12 text-xs text-slate-800 placeholder:text-slate-500 transition-colors focus:border-blue-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                        @focus="searchFocused = true"
                        @blur="searchFocused = false"
                    />
                    <kbd
                        class="pointer-events-none absolute right-2.5 rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-500"
                    >
                        ⌘K
                    </kbd>
                </div>

                <div
                    v-if="searchFocused"
                    class="absolute right-0 mt-2 w-72 rounded-lg border border-slate-200 bg-white p-3 text-xs text-slate-600 shadow-lg z-40"
                >
                    <p class="font-semibold text-slate-800">
                        Global Search Preview
                    </p>
                    <p class="mt-1 text-slate-500">
                        <template v-if="searchQuery.trim()">
                            No live index connected yet for
                            <span class="font-medium text-slate-700">"{{ searchQuery }}"</span>.
                            Module search activates with Production Orders.
                        </template>
                        <template v-else>
                            Search across production orders, machines, and batches will be enabled in upcoming modules.
                        </template>
                    </p>
                </div>
            </div>

            <NotificationDropdown />

            <!-- Help Popover -->
            <div ref="helpContainerRef" class="relative">
                <button
                    type="button"
                    aria-label="ERP demo mode information"
                    :aria-expanded="helpOpen"
                    aria-haspopup="true"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                    @click="toggleHelp"
                >
                    <HelpCircle class="h-[18px] w-[18px]" aria-hidden="true" />
                </button>

                <div
                    v-if="helpOpen"
                    role="dialog"
                    aria-label="ERP System Information"
                    class="absolute right-0 mt-2 w-72 rounded-xl border border-slate-200 bg-white p-4 shadow-lg z-40"
                >
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-900">
                        Desqoo Olympus ERP · Preview
                    </h3>
                    <p class="mt-1.5 text-xs leading-relaxed text-slate-600">
                        The Production Dashboard currently displays representative sample factory metrics. Navigation items marked
                        <span class="font-semibold text-slate-700">Soon</span>
                        will unlock as each production module is released.
                    </p>
                </div>
            </div>

            <UserDropdown />
        </div>
    </header>
</template>
