<script setup lang="ts">
import { computed, useSlots } from 'vue';

interface Props {
    id: string;
    label: string;
    modelValue: string;
    type?: string;
    autocomplete?: string;
    placeholder?: string;
    required?: boolean;
    readonly?: boolean;
    disabled?: boolean;
    autofocus?: boolean;
    error?: string;
}

const props = withDefaults(defineProps<Props>(), {
    type: 'text',
    autocomplete: undefined,
    placeholder: undefined,
    required: false,
    readonly: false,
    disabled: false,
    autofocus: false,
    error: undefined,
});

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();

const slots = useSlots();
const hasIcon = computed(() => Boolean(slots.icon));
const errorId = computed(() => `${props.id}-error`);

function onInput(event: Event): void {
    const target = event.target as HTMLInputElement;
    emit('update:modelValue', target.value);
}
</script>

<template>
    <div>
        <label
            :for="id"
            class="mb-1.5 block text-xs font-semibold tracking-wide text-slate-200 uppercase"
        >
            {{ label }}
        </label>

        <div class="relative">
            <div
                v-if="hasIcon"
                class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400"
            >
                <slot name="icon" />
            </div>

            <input
                :id="id"
                :type="type"
                :value="modelValue"
                :autocomplete="autocomplete"
                :placeholder="placeholder"
                :required="required"
                :readonly="readonly"
                :disabled="disabled"
                :autofocus="autofocus"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="error ? errorId : undefined"
                class="block h-11 min-h-[44px] w-full rounded-md border pr-3 text-base placeholder:text-slate-400 transition focus:outline-none focus:ring-2 sm:text-sm"
                :class="[
                    hasIcon ? 'pl-10' : 'pl-3',
                    readonly ? 'bg-slate-900/70 text-slate-300' : 'bg-[#0B101D] text-slate-100',
                    error
                        ? 'border-red-400 focus:border-red-400 focus:ring-red-400/25'
                        : 'border-[#52637A] hover:border-slate-400 focus:border-sky-400 focus:ring-sky-400/25',
                ]"
                @input="onInput"
            />
        </div>

        <p
            v-if="error"
            :id="errorId"
            class="mt-1.5 text-xs font-medium text-red-400"
            role="alert"
        >
            {{ error }}
        </p>
    </div>
</template>
