<script setup lang="ts">
interface Props {
    type?: 'submit' | 'button' | 'reset';
    variant?: 'primary' | 'secondary';
    loading?: boolean;
    disabled?: boolean;
}

withDefaults(defineProps<Props>(), {
    type: 'submit',
    variant: 'primary',
    loading: false,
    disabled: false,
});
</script>

<template>
    <button
        :type="type"
        :disabled="disabled || loading"
        :aria-busy="loading ? 'true' : undefined"
        class="inline-flex h-11 min-h-[44px] w-full items-center justify-center gap-2 rounded-md px-4 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-offset-[#050811] disabled:cursor-not-allowed disabled:opacity-60"
        :class="
            variant === 'primary'
                ? 'bg-[#4DA8EA] text-[#050811] hover:bg-[#3B96D8] active:bg-[#2F85C7] focus:ring-sky-400'
                : 'border border-[#52637A] bg-[#0B101D] text-slate-100 hover:bg-slate-800/80 focus:ring-sky-400'
        "
    >
        <svg
            v-if="loading"
            class="h-4 w-4 animate-spin"
            viewBox="0 0 24 24"
            fill="none"
            aria-hidden="true"
        >
            <circle
                class="opacity-25"
                cx="12"
                cy="12"
                r="10"
                stroke="currentColor"
                stroke-width="3"
            />
            <path
                class="opacity-75"
                fill="currentColor"
                d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"
            />
        </svg>
        <slot />
    </button>
</template>
