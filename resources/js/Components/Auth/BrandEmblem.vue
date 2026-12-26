<script setup lang="ts">
interface Props {
    size?: 'sm' | 'md';
    showText?: boolean;
    theme?: 'dark' | 'light';
}

withDefaults(defineProps<Props>(), {
    size: 'md',
    showText: true,
    theme: 'dark',
});
</script>

<template>
    <div class="inline-flex items-center gap-3 select-none">
        <svg
            :class="size === 'sm' ? 'h-9 w-9 shrink-0' : 'h-11 w-11 shrink-0'"
            viewBox="0 0 44 44"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <!-- Geometric Olympus summit mark -->
            <polygon points="5,32 18,10 22,18 13,32" fill="#38BDF8" />
            <polygon points="26,10 39,32 31,32 22,18" fill="#22C55E" />
            <polygon points="14,34 22,6 22,24" fill="#F97316" />
            <polygon points="22,6 30,34 22,24" fill="#FACC15" />
            <polygon
                points="17,34 22,23 27,34 22,38"
                :fill="theme === 'light' ? '#0F172A' : '#080D24'"
                fill-opacity="0.9"
            />
        </svg>

        <div v-if="showText" class="flex flex-col">
            <span
                class="font-bold tracking-tight leading-none"
                :class="[
                    size === 'sm' ? 'text-lg' : 'text-xl sm:text-2xl',
                    theme === 'light' ? 'text-slate-900' : 'text-white',
                ]"
            >
                Desqoo Olympus
            </span>
            <span
                class="mt-1 text-[10px] font-semibold tracking-[0.2em] uppercase leading-none"
                :class="theme === 'light' ? 'text-slate-500' : 'text-slate-400'"
            >
                PRODUCTION MANAGEMENT
            </span>
        </div>
    </div>
</template>
