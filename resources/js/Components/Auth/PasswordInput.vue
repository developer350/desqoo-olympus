<script setup lang="ts">
import { computed, ref } from 'vue';

interface Props {
    id: string;
    label: string;
    modelValue: string;
    autocomplete?: 'current-password' | 'new-password';
    placeholder?: string;
    required?: boolean;
    disabled?: boolean;
    error?: string;
}

const props = withDefaults(defineProps<Props>(), {
    autocomplete: 'current-password',
    placeholder: undefined,
    required: false,
    disabled: false,
    error: undefined,
});

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();

const visible = ref(false);
const errorId = computed(() => `${props.id}-error`);

function toggleVisibility(): void {
    visible.value = !visible.value;
}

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
                class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400"
            >
                <svg
                    class="h-4 w-4"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    aria-hidden="true"
                >
                    <path
                        fill-rule="evenodd"
                        d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z"
                        clip-rule="evenodd"
                    />
                </svg>
            </div>

            <input
                :id="id"
                :type="visible ? 'text' : 'password'"
                :value="modelValue"
                :autocomplete="autocomplete"
                :placeholder="placeholder"
                :required="required"
                :disabled="disabled"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="error ? errorId : undefined"
                class="block h-11 min-h-[44px] w-full rounded-md border bg-[#0B101D] pl-10 pr-11 text-base text-slate-100 placeholder:text-slate-400 transition focus:outline-none focus:ring-2 sm:text-sm"
                :class="
                    error
                        ? 'border-red-400 focus:border-red-400 focus:ring-red-400/25'
                        : 'border-[#52637A] hover:border-slate-400 focus:border-sky-400 focus:ring-sky-400/25'
                "
                @input="onInput"
            />

            <button
                type="button"
                class="absolute inset-y-0 right-0 flex w-11 min-h-[44px] items-center justify-center rounded-r-md text-slate-400 hover:text-slate-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                :aria-label="visible ? 'Hide password' : 'Show password'"
                :aria-pressed="visible"
                @click="toggleVisibility"
            >
                <svg
                    v-if="!visible"
                    class="h-4 w-4"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    aria-hidden="true"
                >
                    <path d="M10 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z" />
                    <path
                        fill-rule="evenodd"
                        d="M.664 10.59a1.651 1.651 0 010-1.186A10.004 10.004 0 0110 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0110 17c-4.257 0-7.893-2.66-9.336-6.41zM14 10a4 4 0 11-8 0 4 4 0 018 0z"
                        clip-rule="evenodd"
                    />
                </svg>

                <svg
                    v-else
                    class="h-4 w-4"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    aria-hidden="true"
                >
                    <path
                        fill-rule="evenodd"
                        d="M3.28 2.22a.75.75 0 00-1.06 1.06l14.5 14.5a.75.75 0 101.06-1.06l-1.745-1.745a10.029 10.029 0 003.3-4.38 1.651 1.651 0 000-1.185A10.004 10.004 0 009.999 3a9.956 9.956 0 00-4.744 1.194L3.28 2.22zM7.752 6.69l1.092 1.092a2.5 2.5 0 013.374 3.373l1.091 1.092a4 4 0 00-5.557-5.557z"
                        clip-rule="evenodd"
                    />
                    <path
                        d="M10.748 13.93l2.523 2.523a9.987 9.987 0 01-3.27.547c-4.258 0-7.894-2.66-9.337-6.41a1.651 1.651 0 010-1.186A10.007 10.007 0 012.839 6.02L6.07 9.252a4 4 0 004.678 4.678z"
                    />
                </svg>
            </button>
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
