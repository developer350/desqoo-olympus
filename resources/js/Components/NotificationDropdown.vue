<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Bell, CheckCheck } from 'lucide-vue-next';
import { DEMO_NOTIFICATIONS } from '@/data/dashboardDemo';
import type { DemoNotification, NotificationSeverity } from '@/types/dashboard';

const isOpen = ref(false);
const containerRef = ref<HTMLElement | null>(null);
const notifications = ref<DemoNotification[]>(
    DEMO_NOTIFICATIONS.map((item) => ({ ...item }))
);

const unreadCount = computed(
    () => notifications.value.filter((item) => item.unread).length
);

const severityDotClass: Record<NotificationSeverity, string> = {
    warning: 'bg-amber-500',
    success: 'bg-emerald-500',
    info: 'bg-blue-600',
};

function toggleDropdown(): void {
    isOpen.value = !isOpen.value;
}

function closeDropdown(): void {
    isOpen.value = false;
}

function markAllRead(): void {
    notifications.value = notifications.value.map((item) => ({
        ...item,
        unread: false,
    }));
}

function handleDocumentClick(event: MouseEvent): void {
    if (
        isOpen.value &&
        containerRef.value &&
        !containerRef.value.contains(event.target as Node)
    ) {
        closeDropdown();
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isOpen.value) {
        closeDropdown();
    }
}

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div ref="containerRef" class="relative">
        <button
            type="button"
            aria-label="Factory notifications"
            :aria-expanded="isOpen"
            aria-haspopup="true"
            class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
            @click="toggleDropdown"
        >
            <Bell class="h-[18px] w-[18px]" aria-hidden="true" />
            <span
                v-if="unreadCount > 0"
                class="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-blue-700 px-1 text-[10px] font-bold text-white tabular-nums"
            >
                {{ unreadCount }}
            </span>
        </button>

        <div
            v-if="isOpen"
            role="region"
            aria-label="Factory alerts"
            class="absolute right-0 mt-2 w-80 sm:w-96 origin-top-right rounded-xl border border-slate-200 bg-white shadow-lg z-40"
        >
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900">
                        Factory Alerts
                    </h3>
                    <p class="text-xs text-slate-500">
                        Sample operational notifications
                    </p>
                </div>

                <button
                    v-if="unreadCount > 0"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-blue-700 transition-colors hover:bg-blue-50"
                    @click="markAllRead"
                >
                    <CheckCheck class="h-3.5 w-3.5" aria-hidden="true" />
                    Mark all read
                </button>
            </div>

            <ul class="max-h-80 divide-y divide-slate-100 overflow-y-auto">
                <li
                    v-for="item in notifications"
                    :key="item.id"
                    class="px-4 py-3 transition-colors hover:bg-slate-50"
                    :class="item.unread ? 'bg-blue-50/30' : ''"
                >
                    <div class="flex items-start gap-3">
                        <span
                            class="mt-1.5 h-2 w-2 shrink-0 rounded-full"
                            :class="severityDotClass[item.severity]"
                            aria-hidden="true"
                        />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-xs font-semibold text-slate-900">
                                    {{ item.title }}
                                </p>
                                <span class="shrink-0 text-[11px] text-slate-500">
                                    {{ item.time }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs leading-relaxed text-slate-600">
                                {{ item.message }}
                            </p>
                        </div>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</template>
