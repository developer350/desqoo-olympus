<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import BrandEmblem from '@/Components/Auth/BrandEmblem.vue';
import SidebarGroup from '@/Components/SidebarGroup.vue';
import { NAVIGATION_GROUPS } from '@/config/navigation';

interface Props {
    collapsed: boolean;
    mobileOpen: boolean;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'close-mobile'): void;
    (e: 'restore-focus'): void;
}>();

const page = usePage();
const currentUrl = computed(() => page.url);

const mobileDrawerRef = ref<HTMLElement | null>(null);
const closeButtonRef = ref<HTMLButtonElement | null>(null);

watch(
    () => props.mobileOpen,
    async (open, wasOpen) => {
        if (open) {
            await nextTick();
            closeButtonRef.value?.focus();
        } else if (wasOpen) {
            await nextTick();
            emit('restore-focus');
        }
    }
);

function handleDrawerKeydown(event: KeyboardEvent): void {
    if (event.key !== 'Tab' || !mobileDrawerRef.value) {
        return;
    }

    const focusableSelector =
        'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';
    const focusables = Array.from(
        mobileDrawerRef.value.querySelectorAll<HTMLElement>(focusableSelector)
    ).filter(
        (el) => el.offsetParent !== null || el === document.activeElement
    );

    if (focusables.length === 0) {
        event.preventDefault();
        return;
    }

    const first = focusables[0];
    const last = focusables[focusables.length - 1];

    if (event.shiftKey) {
        if (
            document.activeElement === first ||
            !mobileDrawerRef.value.contains(document.activeElement)
        ) {
            event.preventDefault();
            last.focus();
        }
    } else if (
        document.activeElement === last ||
        !mobileDrawerRef.value.contains(document.activeElement)
    ) {
        event.preventDefault();
        first.focus();
    }
}
</script>

<template>
    <!-- Desktop Fixed Sidebar -->
    <aside
        aria-label="Primary Navigation"
        class="hidden lg:fixed lg:inset-y-0 lg:left-0 lg:z-30 lg:flex lg:flex-col border-r border-slate-200 bg-white transition-[width] duration-200 ease-in-out"
        :class="collapsed ? 'lg:w-[72px]' : 'lg:w-64'"
    >
        <!-- Brand Header -->
        <div
            class="flex h-16 shrink-0 items-center border-b border-slate-200"
            :class="collapsed ? 'justify-center px-2' : 'gap-2.5 px-4'"
        >
            <BrandEmblem size="sm" theme="light" :show-text="false" />
            <div v-if="!collapsed" class="flex min-w-0 flex-col">
                <span class="truncate text-sm font-bold tracking-tight text-slate-900 leading-none">
                    DESQOO OLYMPUS
                </span>
                <span class="mt-1 truncate text-[10px] font-semibold tracking-[0.14em] text-slate-500 uppercase leading-none">
                    PRODUCTION MANAGEMENT
                </span>
            </div>
        </div>

        <!-- Scrollable Navigation Groups -->
        <nav class="flex-1 overflow-y-auto overflow-x-hidden px-2.5 py-4 space-y-4">
            <SidebarGroup
                v-for="(group, index) in NAVIGATION_GROUPS"
                :key="group.id"
                :group="group"
                :current-url="currentUrl"
                :collapsed="collapsed"
                :is-first="index === 0"
            />
        </nav>

        <!-- Footer Status -->
        <div
            class="shrink-0 border-t border-slate-200 px-3 py-3 text-xs text-slate-500"
            :class="collapsed ? 'flex justify-center' : ''"
        >
            <div class="flex items-center gap-2">
                <span
                    class="h-2 w-2 shrink-0 rounded-full bg-emerald-500"
                    aria-hidden="true"
                />
                <span v-if="!collapsed" class="truncate font-medium">
                    Plant Floor Online
                </span>
            </div>
        </div>
    </aside>

    <!-- Mobile Slide-Over Drawer -->
    <div v-if="mobileOpen" class="relative z-50 lg:hidden">
        <!-- Backdrop -->
        <div
            class="fixed inset-0 bg-slate-900/50 backdrop-blur-[1px] transition-opacity"
            aria-hidden="true"
            @click="emit('close-mobile')"
        />

        <!-- Drawer Panel -->
        <aside
            ref="mobileDrawerRef"
            role="dialog"
            aria-modal="true"
            aria-label="Mobile Navigation"
            class="fixed inset-y-0 left-0 flex w-72 max-w-[85vw] flex-col border-r border-slate-200 bg-white shadow-xl"
            @keydown="handleDrawerKeydown"
        >
            <div class="flex h-16 shrink-0 items-center justify-between border-b border-slate-200 px-4">
                <div class="flex min-w-0 items-center gap-2.5">
                    <BrandEmblem size="sm" theme="light" :show-text="false" />
                    <div class="flex min-w-0 flex-col">
                        <span class="truncate text-sm font-bold tracking-tight text-slate-900 leading-none">
                            DESQOO OLYMPUS
                        </span>
                        <span class="mt-1 truncate text-[10px] font-semibold tracking-[0.14em] text-slate-500 uppercase leading-none">
                            PRODUCTION MANAGEMENT
                        </span>
                    </div>
                </div>

                <button
                    ref="closeButtonRef"
                    type="button"
                    aria-label="Close navigation menu"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                    @click="emit('close-mobile')"
                >
                    <X class="h-[18px] w-[18px]" aria-hidden="true" />
                </button>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-4">
                <SidebarGroup
                    v-for="(group, index) in NAVIGATION_GROUPS"
                    :key="group.id"
                    :group="group"
                    :current-url="currentUrl"
                    :collapsed="false"
                    :is-first="index === 0"
                />
            </nav>
        </aside>
    </div>
</template>
