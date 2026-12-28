<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { ChevronDown, Search, X } from 'lucide-vue-next';
import type { ParentCategoryOption } from '@/types/item-categories';

interface Props {
    id?: string;
    modelValue: number | null;
    options: ParentCategoryOption[];
    placeholder?: string;
    disabled?: boolean;
    error?: string;
    ariaDescribedby?: string;
}

const props = withDefaults(defineProps<Props>(), {
    id: undefined,
    placeholder: 'None (Root Category)',
    disabled: false,
    error: undefined,
    ariaDescribedby: undefined,
});

const emit = defineEmits<{
    'update:modelValue': [value: number | null];
}>();

const containerRef = ref<HTMLElement | null>(null);
const triggerRef = ref<HTMLButtonElement | null>(null);
const searchInputRef = ref<HTMLInputElement | null>(null);
const isOpen = ref(false);
const query = ref('');
const highlightedIndex = ref(0);

const selectedOption = computed(() =>
    props.options.find((opt) => opt.id === props.modelValue) ?? null
);

const filteredOptions = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (!q) {
        return props.options;
    }

    return props.options.filter(
        (opt) =>
            opt.category_name.toLowerCase().includes(q) ||
            opt.category_code.toLowerCase().includes(q) ||
            opt.full_path.toLowerCase().includes(q)
    );
});

watch(isOpen, async (open) => {
    if (open) {
        highlightedIndex.value = 0;
        await nextTick();
        searchInputRef.value?.focus();
    }
});

watch(filteredOptions, () => {
    highlightedIndex.value = 0;
});

function selectOption(id: number | null): void {
    emit('update:modelValue', id);
    isOpen.value = false;
    query.value = '';
    triggerRef.value?.focus();
}

function closeDropdown(): void {
    isOpen.value = false;
    triggerRef.value?.focus();
}

function onDropdownKeydown(event: KeyboardEvent): void {
    const totalItems = filteredOptions.value.length + 1; // +1 for Root option at index 0
    if (event.key === 'Escape') {
        event.preventDefault();
        closeDropdown();
    } else if (event.key === 'ArrowDown') {
        event.preventDefault();
        highlightedIndex.value = (highlightedIndex.value + 1) % totalItems;
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        highlightedIndex.value = (highlightedIndex.value - 1 + totalItems) % totalItems;
    } else if (event.key === 'Enter' && isOpen.value) {
        event.preventDefault();
        if (highlightedIndex.value === 0) {
            selectOption(null);
        } else {
            const chosen = filteredOptions.value[highlightedIndex.value - 1];
            if (chosen) {
                selectOption(chosen.id);
            }
        }
    }
}

function handleOutsideClick(event: MouseEvent): void {
    if (containerRef.value && !containerRef.value.contains(event.target as Node)) {
        isOpen.value = false;
    }
}

onMounted(() => document.addEventListener('mousedown', handleOutsideClick));
onUnmounted(() => document.removeEventListener('mousedown', handleOutsideClick));
</script>

<template>
    <div ref="containerRef" class="relative" @keydown="onDropdownKeydown">
        <button
            :id="id"
            ref="triggerRef"
            type="button"
            :disabled="disabled"
            aria-haspopup="listbox"
            :aria-expanded="isOpen"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="ariaDescribedby"
            class="flex w-full items-center justify-between rounded-lg border bg-white px-3 py-2 text-left text-sm transition-colors focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-slate-50"
            :class="error ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
            @click="isOpen = !isOpen"
        >
            <span class="truncate" :class="selectedOption ? 'text-slate-900' : 'text-slate-500'">
                {{
                    selectedOption
                        ? `${selectedOption.full_path} (${selectedOption.category_code})`
                        : placeholder
                }}
            </span>
            <span class="ml-2 flex items-center gap-1">
                <span
                    v-if="selectedOption && !disabled"
                    role="button"
                    tabindex="0"
                    aria-label="Clear parent category"
                    class="rounded p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                    @click.stop="selectOption(null)"
                    @keydown.enter.prevent.stop="selectOption(null)"
                    @keydown.space.prevent.stop="selectOption(null)"
                >
                    <X class="h-3.5 w-3.5" aria-hidden="true" />
                </span>
                <ChevronDown class="h-4 w-4 text-slate-400" aria-hidden="true" />
            </span>
        </button>

        <div
            v-if="isOpen"
            class="absolute z-30 mt-1 w-full rounded-xl border border-slate-200 bg-white shadow-lg"
        >
            <div class="border-b border-slate-100 p-2">
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"
                        aria-hidden="true"
                    />
                    <input
                        ref="searchInputRef"
                        v-model="query"
                        type="text"
                        aria-label="Search parent category"
                        placeholder="Search parent category..."
                        class="w-full rounded-md border border-slate-200 py-1.5 pl-8 pr-2.5 text-xs text-slate-900 focus:border-blue-600 focus:outline-none"
                    />
                </div>
            </div>

            <div role="listbox" class="max-h-56 overflow-y-auto p-1">
                <button
                    type="button"
                    role="option"
                    :aria-selected="modelValue === null"
                    class="flex w-full items-center justify-between rounded-lg px-2.5 py-2 text-left text-xs transition-colors"
                    :class="[
                        modelValue === null
                            ? 'bg-blue-50 font-semibold text-blue-700'
                            : 'text-slate-700 hover:bg-slate-50',
                        highlightedIndex === 0 ? 'ring-1 ring-inset ring-blue-300' : '',
                    ]"
                    @click="selectOption(null)"
                >
                    <span>None (Root Category)</span>
                    <span class="text-[11px] text-slate-400">Level 1</span>
                </button>

                <button
                    v-for="(opt, idx) in filteredOptions"
                    :key="opt.id"
                    type="button"
                    role="option"
                    :aria-selected="modelValue === opt.id"
                    class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-xs transition-colors"
                    :class="[
                        modelValue === opt.id
                            ? 'bg-blue-50 font-semibold text-blue-700'
                            : 'text-slate-700 hover:bg-slate-50',
                        highlightedIndex === idx + 1 ? 'ring-1 ring-inset ring-blue-300' : '',
                    ]"
                    @click="selectOption(opt.id)"
                >
                    <span class="truncate">{{ opt.full_path }}</span>
                    <span class="shrink-0 font-mono text-[11px] text-slate-400">
                        {{ opt.category_code }}
                    </span>
                </button>

                <p
                    v-if="filteredOptions.length === 0"
                    class="px-3 py-4 text-center text-xs text-slate-500"
                >
                    No matching active categories found.
                </p>
            </div>
        </div>
    </div>
</template>
