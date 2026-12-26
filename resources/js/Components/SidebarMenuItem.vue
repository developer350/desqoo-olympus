<script setup lang="ts">
import { computed, useId, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    BarChart3,
    Boxes,
    CalendarRange,
    ClipboardList,
    Clock,
    Database,
    Factory,
    Layers,
    LayoutDashboard,
    PackageCheck,
    PackageMinus,
    Scissors,
    ShieldCheck,
    Users,
    Wrench,
} from 'lucide-vue-next';
import { isNavigationItemActive } from '@/config/navigation';
import type { NavIconKey, NavigationItem } from '@/types/navigation';

interface Props {
    item: NavigationItem;
    currentUrl: string;
    collapsed?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    collapsed: false,
});

const ICON_MAP: Record<NavIconKey, Component> = {
    dashboard: LayoutDashboard,
    'production-orders': ClipboardList,
    'pre-production': Layers,
    'cutting-optimisation': Scissors,
    'off-cut-management': PackageMinus,
    'production-planning': CalendarRange,
    'production-scheduling': Clock,
    'shop-floor': Factory,
    'quality-control': ShieldCheck,
    'packing-labelling': PackageCheck,
    'production-inventory': Boxes,
    'production-reports': BarChart3,
    masters: Database,
    'machine-maintenance': Wrench,
    'user-management': Users,
};

const iconComponent = computed(() => ICON_MAP[props.item.icon]);
const active = computed(() =>
    isNavigationItemActive(props.item, props.currentUrl)
);
const tooltipId = useId();
</script>

<template>
    <div class="group relative">
        <Link
            v-if="item.implemented"
            :href="item.route"
            :aria-current="active ? 'page' : undefined"
            :aria-label="collapsed ? item.label : undefined"
            :aria-describedby="collapsed ? tooltipId : undefined"
            class="relative flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1"
            :class="[
                active
                    ? 'bg-blue-50 text-blue-700 font-semibold'
                    : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900',
                collapsed ? 'justify-center px-0' : '',
            ]"
        >
            <span
                v-if="active && !collapsed"
                class="absolute inset-y-1.5 left-0 w-1 rounded-r-full bg-blue-700"
                aria-hidden="true"
            />
            <component
                :is="iconComponent"
                class="h-[18px] w-[18px] shrink-0"
                :class="active ? 'text-blue-700' : 'text-slate-500 group-hover:text-slate-700'"
                aria-hidden="true"
            />
            <span v-if="!collapsed" class="truncate">
                {{ item.label }}
            </span>
        </Link>

        <span
            v-else
            role="link"
            aria-disabled="true"
            tabindex="0"
            :aria-label="collapsed ? item.label : undefined"
            :aria-describedby="collapsed ? tooltipId : undefined"
            class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-slate-500 opacity-60 cursor-not-allowed select-none focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
            :class="collapsed ? 'justify-center px-0' : 'justify-between'"
        >
            <span class="flex min-w-0 items-center gap-3">
                <component
                    :is="iconComponent"
                    class="h-[18px] w-[18px] shrink-0 text-slate-400"
                    aria-hidden="true"
                />
                <span v-if="!collapsed" class="truncate">
                    {{ item.label }}
                </span>
            </span>

            <span
                v-if="!collapsed && item.badge"
                class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-slate-500 uppercase border border-slate-200"
            >
                {{ item.badge }}
            </span>
        </span>

        <!-- Collapsed tooltip -->
        <div
            v-if="collapsed"
            :id="tooltipId"
            role="tooltip"
            class="pointer-events-none absolute left-full top-1/2 z-50 ml-3 -translate-y-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-white opacity-0 shadow-lg transition-opacity duration-150 group-hover:opacity-100 group-focus-within:opacity-100"
        >
            <span>{{ item.label }}</span>
            <span v-if="!item.implemented" class="text-slate-300">
                &middot; Coming Soon
            </span>
        </div>
    </div>
</template>
