<script setup lang="ts">
import { computed, ref, type Component } from 'vue';
import {
    Activity,
    AlertTriangle,
    CheckCircle2,
    ClipboardList,
    Clock,
    Cpu,
    Gauge,
    PlayCircle,
    ShieldCheck,
    Wrench,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import PageHeader from '@/Components/PageHeader.vue';
import {
    DASHBOARD_KPIS,
    MACHINE_PERFORMANCE,
    PRODUCTION_CHART_7D,
    PRODUCTION_CHART_SHIFT,
    RECENT_ACTIVITIES,
    RECENT_PRODUCTION_ORDERS,
    STATUS_BREAKDOWN,
} from '@/data/dashboardDemo';
import AppLayout from '@/Layouts/AppLayout.vue';
import type {
    ActivityType,
    KpiIconKey,
    MachineStatus,
    ProductionChartMode,
    ProductionOrderStatus,
} from '@/types/dashboard';

const chartMode = ref<ProductionChartMode>('7d');

const activeChartData = computed(() =>
    chartMode.value === '7d' ? PRODUCTION_CHART_7D : PRODUCTION_CHART_SHIFT
);

const maxChartValue = computed(() => {
    const values = activeChartData.value.flatMap((d) => [d.planned, d.completed]);
    const rawMax = Math.max(...values, 100);
    return Math.ceil(rawMax / 25) * 25;
});

const yAxisTicks = computed(() => {
    const max = maxChartValue.value;
    return [0, Math.round(max * 0.25), Math.round(max * 0.5), Math.round(max * 0.75), max];
});

const chartSvgWidth = 640;
const chartSvgHeight = 240;
const chartPadding = { top: 16, right: 16, bottom: 36, left: 42 };
const plotWidth = chartSvgWidth - chartPadding.left - chartPadding.right;
const plotHeight = chartSvgHeight - chartPadding.top - chartPadding.bottom;

function barY(value: number): number {
    const ratio = value / maxChartValue.value;
    return chartPadding.top + plotHeight * (1 - ratio);
}

function barHeight(value: number): number {
    return (value / maxChartValue.value) * plotHeight;
}

const totalBreakdownOrders = computed(() =>
    STATUS_BREAKDOWN.reduce((sum, item) => sum + item.count, 0)
);

const kpiIconMap: Record<KpiIconKey, Component> = {
    orders: ClipboardList,
    'in-progress': Activity,
    pending: Clock,
    completed: CheckCircle2,
    delayed: AlertTriangle,
    utilisation: Gauge,
};

const machineStatusClasses: Record<MachineStatus, string> = {
    Running: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    Idle: 'bg-amber-50 text-amber-700 border-amber-200',
    Maintenance: 'bg-rose-50 text-rose-700 border-rose-200',
};

const orderStatusClasses: Record<ProductionOrderStatus, string> = {
    'In Progress': 'bg-blue-50 text-blue-700 border-blue-200',
    Pending: 'bg-amber-50 text-amber-700 border-amber-200',
    Completed: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    Delayed: 'bg-rose-50 text-rose-700 border-rose-200',
};

const activityIconMap: Record<ActivityType, { icon: Component; bg: string; text: string }> = {
    completed: { icon: CheckCircle2, bg: 'bg-emerald-50', text: 'text-emerald-700' },
    started: { icon: PlayCircle, bg: 'bg-blue-50', text: 'text-blue-700' },
    quality: { icon: ShieldCheck, bg: 'bg-indigo-50', text: 'text-indigo-700' },
    alert: { icon: AlertTriangle, bg: 'bg-rose-50', text: 'text-rose-700' },
    maintenance: { icon: Wrench, bg: 'bg-amber-50', text: 'text-amber-700' },
};
</script>

<template>
    <AppLayout
        title="Production Dashboard"
        :breadcrumbs="[{ label: 'Main' }, { label: 'Dashboard' }]"
    >
        <PageHeader
            title="Production Dashboard"
            subtitle="Monitor factory operations and production performance."
            badge="Demo Data · Sample Factory Metrics"
        />

        <!-- 6 KPI Cards -->
        <section aria-label="Key production metrics" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
            <DashboardStatCard
                v-for="kpi in DASHBOARD_KPIS"
                :key="kpi.id"
                :label="kpi.label"
                :value="kpi.value"
                :delta="kpi.delta"
                :trend="kpi.trend"
                :accent="kpi.accent"
            >
                <template #icon>
                    <component
                        :is="kpiIconMap[kpi.icon]"
                        class="h-5 w-5"
                        aria-hidden="true"
                    />
                </template>
            </DashboardStatCard>
        </section>

        <!-- Row 1: Production Overview Chart + Status Breakdown -->
        <section class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
            <!-- 1. Production Overview Chart -->
            <div class="xl:col-span-2 rounded-xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">
                            Production Overview
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Planned vs. completed unit output across factory lines
                        </p>
                    </div>

                    <div
                        role="group"
                        aria-label="Chart timeframe"
                        class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 self-start sm:self-auto"
                    >
                        <button
                            type="button"
                            :aria-pressed="chartMode === '7d'"
                            class="rounded-md px-3 py-1.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                            :class="
                                chartMode === '7d'
                                    ? 'bg-white text-blue-700 shadow-xs'
                                    : 'text-slate-600 hover:text-slate-900'
                            "
                            @click="chartMode = '7d'"
                        >
                            7 Days
                        </button>
                        <button
                            type="button"
                            :aria-pressed="chartMode === 'shift'"
                            class="rounded-md px-3 py-1.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                            :class="
                                chartMode === 'shift'
                                    ? 'bg-white text-blue-700 shadow-xs'
                                    : 'text-slate-600 hover:text-slate-900'
                            "
                            @click="chartMode = 'shift'"
                        >
                            By Shift
                        </button>
                    </div>
                </div>

                <!-- Legend -->
                <div class="mt-4 flex flex-wrap items-center gap-4 text-xs text-slate-600">
                    <div class="flex items-center gap-1.5">
                        <span class="h-2.5 w-2.5 rounded-xs bg-slate-300" aria-hidden="true" />
                        <span>Planned Output</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="h-2.5 w-2.5 rounded-xs bg-blue-700" aria-hidden="true" />
                        <span>Completed Output</span>
                    </div>
                </div>

                <!-- Inline SVG Grouped Bar Chart -->
                <div class="mt-4 w-full overflow-x-auto">
                    <svg
                        :viewBox="`0 0 ${chartSvgWidth} ${chartSvgHeight}`"
                        class="w-full min-w-[460px] h-auto"
                        role="img"
                        aria-label="Production planned versus completed bar chart"
                    >
                        <!-- Horizontal gridlines & Y-axis labels -->
                        <g v-for="tick in yAxisTicks" :key="tick">
                            <line
                                :x1="chartPadding.left"
                                :x2="chartSvgWidth - chartPadding.right"
                                :y1="barY(tick)"
                                :y2="barY(tick)"
                                stroke="#E2E8F0"
                                stroke-dasharray="3 3"
                            />
                            <text
                                :x="chartPadding.left - 8"
                                :y="barY(tick) + 4"
                                text-anchor="end"
                                class="fill-slate-500 text-[11px] tabular-nums"
                            >
                                {{ tick }}
                            </text>
                        </g>

                        <!-- Grouped Bars -->
                        <g
                            v-for="(point, idx) in activeChartData"
                            :key="point.label"
                        >
                            <template
                                v-for="slot in [
                                    {
                                        cx:
                                            chartPadding.left +
                                            ((idx + 0.5) * plotWidth) /
                                                activeChartData.length,
                                        bw: Math.min(24, (plotWidth / activeChartData.length) * 0.28),
                                    },
                                ]"
                                :key="`${point.label}-bars`"
                            >
                                <!-- Planned Bar -->
                                <rect
                                    :x="slot.cx - slot.bw - 2"
                                    :y="barY(point.planned)"
                                    :width="slot.bw"
                                    :height="barHeight(point.planned)"
                                    rx="4"
                                    fill="#CBD5E1"
                                >
                                    <title>{{ point.label }} Planned: {{ point.planned }}</title>
                                </rect>

                                <!-- Completed Bar -->
                                <rect
                                    :x="slot.cx + 2"
                                    :y="barY(point.completed)"
                                    :width="slot.bw"
                                    :height="barHeight(point.completed)"
                                    rx="4"
                                    fill="#1D4ED8"
                                >
                                    <title>{{ point.label }} Completed: {{ point.completed }} ({{ point.efficiency }}%)</title>
                                </rect>

                                <!-- X-Axis Label -->
                                <text
                                    :x="slot.cx"
                                    :y="chartSvgHeight - 12"
                                    text-anchor="middle"
                                    class="fill-slate-600 text-[11px] font-medium"
                                >
                                    {{ point.label }}
                                </text>
                            </template>
                        </g>
                    </svg>
                </div>
            </div>

            <!-- 2. Production Status Breakdown -->
            <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h2 class="text-base font-semibold text-slate-900">
                                Production Status Breakdown
                            </h2>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Distribution across {{ totalBreakdownOrders }} active orders
                            </p>
                        </div>
                        <span class="rounded-md bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-700 tabular-nums">
                            {{ totalBreakdownOrders }} Total
                        </span>
                    </div>

                    <!-- Segmented Bar -->
                    <div
                        class="mt-5 flex h-3.5 w-full overflow-hidden rounded-full bg-slate-100"
                        role="img"
                        aria-label="Segmented production status bar"
                    >
                        <div
                            v-for="item in STATUS_BREAKDOWN"
                            :key="item.id"
                            :class="item.barClass"
                            :style="{ width: `${item.percentage}%` }"
                            :title="`${item.label}: ${item.count} (${item.percentage}%)`"
                        />
                    </div>

                    <!-- Status Rows -->
                    <ul class="mt-5 space-y-3.5">
                        <li
                            v-for="item in STATUS_BREAKDOWN"
                            :key="item.id"
                            class="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50/70 px-3.5 py-2.5"
                        >
                            <div class="flex items-center gap-2.5">
                                <span
                                    class="h-2.5 w-2.5 rounded-full shrink-0"
                                    :class="item.dotClass"
                                    aria-hidden="true"
                                />
                                <span class="text-sm font-medium text-slate-700">
                                    {{ item.label }}
                                </span>
                            </div>

                            <div class="flex items-center gap-3 tabular-nums">
                                <span class="text-sm font-bold text-slate-900">
                                    {{ item.count }}
                                </span>
                                <span
                                    class="w-12 text-right text-xs font-semibold"
                                    :class="item.textClass"
                                >
                                    {{ item.percentage.toFixed(1) }}%
                                </span>
                            </div>
                        </li>
                    </ul>
                </div>

                <p class="mt-4 text-xs text-slate-500">
                    Updated for current production cycle (Shift A/B/C).
                </p>
            </div>
        </section>

        <!-- Row 2: Machine Performance + Recent Production Orders -->
        <section class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
            <!-- 3. Machine Performance -->
            <div class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">
                            Machine Performance
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            OEE &amp; uptime across primary work centers
                        </p>
                    </div>
                    <Cpu class="h-5 w-5 text-slate-400" aria-hidden="true" />
                </div>

                <ul class="mt-5 space-y-4">
                    <li
                        v-for="machine in MACHINE_PERFORMANCE"
                        :key="machine.id"
                        class="rounded-lg border border-slate-100 p-3"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-bold text-slate-700">
                                        {{ machine.code }}
                                    </span>
                                    <p class="truncate text-sm font-semibold text-slate-900">
                                        {{ machine.name }}
                                    </p>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    {{ machine.line }}
                                </p>
                            </div>

                            <span
                                class="shrink-0 rounded-full border px-2 py-0.5 text-[11px] font-semibold"
                                :class="machineStatusClasses[machine.status]"
                            >
                                {{ machine.status }}
                            </span>
                        </div>

                        <div class="mt-3 grid grid-cols-2 gap-3 text-xs tabular-nums">
                            <div>
                                <div class="flex justify-between text-slate-500">
                                    <span>OEE</span>
                                    <span class="font-semibold text-slate-800">{{ machine.oee }}%</span>
                                </div>
                                <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                                    <div
                                        class="h-full rounded-full bg-blue-700"
                                        :style="{ width: `${machine.oee}%` }"
                                    />
                                </div>
                            </div>

                            <div>
                                <div class="flex justify-between text-slate-500">
                                    <span>Uptime</span>
                                    <span class="font-semibold text-slate-800">{{ machine.uptime }}%</span>
                                </div>
                                <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                                    <div
                                        class="h-full rounded-full bg-emerald-600"
                                        :style="{ width: `${machine.uptime}%` }"
                                    />
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>
            </div>

            <!-- 4. Recent Production Orders -->
            <div class="xl:col-span-2 rounded-xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">
                            Recent Production Orders
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Latest scheduled batches and shop-floor line assignments
                        </p>
                    </div>
                    <span class="text-xs font-medium text-slate-500">
                        Showing {{ RECENT_PRODUCTION_ORDERS.length }} orders
                    </span>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                <th scope="col" class="py-3 pr-4">Order ID</th>
                                <th scope="col" class="py-3 pr-4">Product</th>
                                <th scope="col" class="py-3 pr-4">Line</th>
                                <th scope="col" class="py-3 pr-4">Due Date</th>
                                <th scope="col" class="py-3 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="order in RECENT_PRODUCTION_ORDERS"
                                :key="order.orderId"
                                class="transition-colors hover:bg-slate-50/80"
                            >
                                <td class="whitespace-nowrap py-3.5 pr-4 font-semibold text-blue-700 tabular-nums">
                                    {{ order.orderId }}
                                </td>
                                <td class="py-3.5 pr-4">
                                    <div class="font-medium text-slate-900">
                                        {{ order.product }}
                                    </div>
                                    <div class="text-xs text-slate-500 tabular-nums">
                                        Batch: {{ order.batchQty }}
                                    </div>
                                </td>
                                <td class="whitespace-nowrap py-3.5 pr-4 text-slate-600">
                                    {{ order.line }}
                                </td>
                                <td class="whitespace-nowrap py-3.5 pr-4 text-xs font-medium text-slate-600 tabular-nums">
                                    {{ order.dueDate }}
                                </td>
                                <td class="whitespace-nowrap py-3.5 text-right">
                                    <span
                                        class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold"
                                        :class="orderStatusClasses[order.status]"
                                    >
                                        {{ order.status }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- Row 3: 5. Recent Production Activities -->
        <section class="mt-6 rounded-xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">
                        Recent Production Activities
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Live shop-floor events, quality sign-offs, and maintenance logs
                    </p>
                </div>
            </div>

            <ol class="mt-5 space-y-4">
                <li
                    v-for="activity in RECENT_ACTIVITIES"
                    :key="activity.id"
                    class="flex items-start gap-3.5 rounded-lg border border-slate-100 bg-slate-50/50 p-3.5"
                >
                    <div
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"
                        :class="[activityIconMap[activity.type].bg, activityIconMap[activity.type].text]"
                    >
                        <component
                            :is="activityIconMap[activity.type].icon"
                            class="h-[18px] w-[18px]"
                            aria-hidden="true"
                        />
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between">
                            <p class="text-sm font-semibold text-slate-900">
                                {{ activity.title }}
                            </p>
                            <span class="shrink-0 text-xs font-medium text-slate-500">
                                {{ activity.timestamp }}
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-600">
                            {{ activity.description }}
                        </p>
                        <p class="mt-1 text-[11px] font-medium text-slate-500">
                            Logged by: {{ activity.operator }}
                        </p>
                    </div>
                </li>
            </ol>
        </section>
    </AppLayout>
</template>
