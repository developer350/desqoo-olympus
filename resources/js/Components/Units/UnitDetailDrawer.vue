<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Edit3, ExternalLink, X } from 'lucide-vue-next';
import UnitStatusBadge from '@/Components/Units/UnitStatusBadge.vue';
import { routes } from '@/lib/routes';
import type { UnitRecord } from '@/types/units';

interface Props {
    unit: UnitRecord | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    close: [];
    edit: [unit: UnitRecord];
}>();

const closeButtonRef = ref<HTMLButtonElement | null>(null);
let previouslyFocused: HTMLElement | null = null;
let previousOverflow = '';

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.unit !== null) {
        emit('close');
    }
}

watch(
    () => props.unit,
    async (next, prev) => {
        if (next && !prev) {
            previouslyFocused = document.activeElement as HTMLElement | null;
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            window.addEventListener('keydown', onKeydown);
            await nextTick();
            closeButtonRef.value?.focus();
        } else if (!next && prev) {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', onKeydown);
            previouslyFocused?.focus();
            previouslyFocused = null;
        }
    }
);

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    if (props.unit !== null) {
        document.body.style.overflow = previousOverflow;
    }
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="unit"
            class="fixed inset-0 z-50 flex justify-end bg-slate-900/40 backdrop-blur-[1px]"
            @click.self="emit('close')"
        >
            <aside
                role="dialog"
                aria-modal="true"
                aria-labelledby="unit-drawer-title"
                class="flex h-full w-full max-w-lg flex-col bg-white text-slate-900 shadow-2xl"
            >
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <div>
                        <span class="font-mono text-xs font-semibold text-blue-700">
                            {{ unit.unit_code }}
                        </span>
                        <h2 id="unit-drawer-title" class="text-lg font-bold text-slate-900">
                            {{ unit.unit_name }} ({{ unit.unit_symbol }})
                        </h2>
                    </div>
                    <button
                        ref="closeButtonRef"
                        type="button"
                        aria-label="Close drawer"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                        @click="emit('close')"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto p-6 text-sm">
                    <div class="flex items-center gap-2">
                        <UnitStatusBadge :status="unit.status" />
                        <span
                            v-if="unit.is_base_unit"
                            class="inline-flex items-center rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-700 border border-indigo-200"
                        >
                            Base Unit
                        </span>
                        <span
                            v-if="unit.is_variable_factor"
                            class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 border border-amber-200"
                        >
                            Variable Factor
                        </span>
                    </div>

                    <!-- Conversion Formula Box -->
                    <div class="rounded-xl border border-blue-200 bg-blue-50/70 p-4">
                        <span class="text-[11px] font-semibold text-blue-700 uppercase tracking-wide">
                            Conversion Formula
                        </span>
                        <p v-if="unit.is_base_unit" class="mt-1 font-mono text-sm font-semibold text-blue-950">
                            1 {{ unit.unit_symbol }} = 1 {{ unit.unit_symbol }} (Base Unit)
                        </p>
                        <p v-else class="mt-1 font-mono text-sm font-semibold text-blue-950">
                            1 {{ unit.unit_symbol }} = {{ unit.conversion_factor }} × {{ unit.base_unit?.unit_symbol ?? 'Base' }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4">
                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <span class="text-xs font-semibold text-slate-500 uppercase">Display Order</span>
                                <p class="mt-0.5 text-slate-800">{{ unit.display_order }}</p>
                            </div>
                            <div>
                                <span class="text-xs font-semibold text-slate-500 uppercase">Derived Units</span>
                                <p class="mt-0.5 text-slate-800">{{ unit.derived_units_count }}</p>
                            </div>
                            <div>
                                <span class="text-xs font-semibold text-slate-500 uppercase">Linked Usage</span>
                                <p class="mt-0.5 text-slate-800">{{ unit.linked_items_count }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Precision &amp; Flags</h3>
                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div class="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50/70 px-3 py-2 text-slate-700">
                                <span>Allow Decimals</span>
                                <strong :class="unit.allow_decimal_quantity ? 'text-emerald-700' : 'text-slate-600'">
                                    {{ unit.allow_decimal_quantity ? 'Yes' : 'No' }}
                                </strong>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50/70 px-3 py-2 text-slate-700">
                                <span>Decimal Precision</span>
                                <strong class="text-slate-900">{{ unit.decimal_precision }}</strong>
                            </div>
                        </div>
                    </div>

                    <div v-if="unit.description">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Description</h3>
                        <p class="mt-1 text-slate-700 whitespace-pre-line">{{ unit.description }}</p>
                    </div>

                    <div v-if="unit.remarks">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Remarks</h3>
                        <p class="mt-1 text-slate-700 whitespace-pre-line">{{ unit.remarks }}</p>
                    </div>

                    <div class="border-t border-slate-200 pt-4 text-xs text-slate-500 space-y-1">
                        <p>
                            Created: {{ unit.created_at_formatted ?? '—' }}
                            <span v-if="unit.creator_name">by {{ unit.creator_name }}</span>
                        </p>
                        <p>
                            Updated: {{ unit.updated_at_formatted ?? '—' }}
                            <span v-if="unit.updater_name">by {{ unit.updater_name }}</span>
                        </p>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-6 py-3.5">
                    <Link
                        :href="routes.unitShow(unit.id)"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-700 hover:underline"
                    >
                        <ExternalLink class="h-3.5 w-3.5" aria-hidden="true" />
                        Open Full Details
                    </Link>

                    <button
                        v-if="unit.can.update"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                        @click="emit('edit', unit)"
                    >
                        <Edit3 class="h-3.5 w-3.5" aria-hidden="true" />
                        Edit Unit
                    </button>
                </div>
            </aside>
        </div>
    </Teleport>
</template>
