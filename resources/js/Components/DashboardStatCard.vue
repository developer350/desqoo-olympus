<script setup lang="ts">
import { computed } from 'vue';
import type { KpiAccent, KpiTrend } from '@/types/dashboard';

interface Props {
    label: string;
    value: string | number;
    delta?: string;
    trend?: KpiTrend;
    accent?: KpiAccent;
}

const props = withDefaults(defineProps<Props>(), {
    delta: undefined,
    trend: 'neutral',
    accent: 'blue',
});

const accentStyles: Record<KpiAccent, { iconBg: string; iconText: string; bar: string }> = {
    blue: {
        iconBg: 'bg-blue-50',
        iconText: 'text-blue-700',
        bar: 'bg-blue-700',
    },
    emerald: {
        iconBg: 'bg-emerald-50',
        iconText: 'text-emerald-700',
        bar: 'bg-emerald-600',
    },
    amber: {
        iconBg: 'bg-amber-50',
        iconText: 'text-amber-700',
        bar: 'bg-amber-500',
    },
    rose: {
        iconBg: 'bg-rose-50',
        iconText: 'text-rose-700',
        bar: 'bg-rose-600',
    },
    indigo: {
        iconBg: 'bg-indigo-50',
        iconText: 'text-indigo-700',
        bar: 'bg-indigo-600',
    },
    slate: {
        iconBg: 'bg-slate-100',
        iconText: 'text-slate-700',
        bar: 'bg-slate-700',
    },
};

const deltaClass = computed(() => {
    if (props.trend === 'up') {
        return 'text-emerald-700';
    }
    if (props.trend === 'down') {
        return 'text-rose-700';
    }
    return 'text-slate-500';
});

const styles = computed(() => accentStyles[props.accent]);
</script>

<template>
    <article
        class="relative overflow-hidden rounded-xl border border-slate-200 bg-white p-5 shadow-xs transition-shadow hover:shadow-sm"
    >
        <div
            class="absolute inset-x-0 top-0 h-0.5"
            :class="styles.bar"
            aria-hidden="true"
        />

        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="truncate text-xs font-semibold tracking-wide text-slate-500 uppercase">
                    {{ label }}
                </p>
                <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                    {{ value }}
                </p>
            </div>

            <div
                v-if="$slots.icon"
                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg"
                :class="[styles.iconBg, styles.iconText]"
            >
                <slot name="icon" />
            </div>
        </div>

        <p v-if="delta" class="mt-3 text-xs font-medium" :class="deltaClass">
            {{ delta }}
        </p>
    </article>
</template>
