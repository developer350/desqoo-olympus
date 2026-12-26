<script setup lang="ts">
import { computed } from 'vue';

interface Props {
    variant?: 'success' | 'error' | 'info';
    message: string;
}

const props = withDefaults(defineProps<Props>(), {
    variant: 'info',
});

const role = computed(() => (props.variant === 'error' ? 'alert' : 'status'));

const containerClasses = computed(() => {
    switch (props.variant) {
        case 'success':
            return 'border-emerald-500/40 bg-emerald-950/60 text-emerald-200';
        case 'error':
            return 'border-red-500/40 bg-red-950/60 text-red-200';
        default:
            return 'border-sky-500/40 bg-sky-950/60 text-sky-200';
    }
});

const iconClasses = computed(() => {
    switch (props.variant) {
        case 'success':
            return 'text-emerald-400';
        case 'error':
            return 'text-red-400';
        default:
            return 'text-sky-400';
    }
});
</script>

<template>
    <div
        :role="role"
        :aria-live="variant === 'error' ? 'assertive' : 'polite'"
        class="flex items-start gap-2.5 rounded-md border px-3.5 py-3 text-sm leading-5"
        :class="containerClasses"
    >
        <svg
            v-if="variant === 'success'"
            class="mt-0.5 h-4 w-4 shrink-0"
            :class="iconClasses"
            viewBox="0 0 20 20"
            fill="currentColor"
            aria-hidden="true"
        >
            <path
                fill-rule="evenodd"
                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z"
                clip-rule="evenodd"
            />
        </svg>

        <svg
            v-else-if="variant === 'error'"
            class="mt-0.5 h-4 w-4 shrink-0"
            :class="iconClasses"
            viewBox="0 0 20 20"
            fill="currentColor"
            aria-hidden="true"
        >
            <path
                fill-rule="evenodd"
                d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z"
                clip-rule="evenodd"
            />
        </svg>

        <svg
            v-else
            class="mt-0.5 h-4 w-4 shrink-0"
            :class="iconClasses"
            viewBox="0 0 20 20"
            fill="currentColor"
            aria-hidden="true"
        >
            <path
                fill-rule="evenodd"
                d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z"
                clip-rule="evenodd"
            />
        </svg>

        <span>{{ message }}</span>
    </div>
</template>
