<script setup lang="ts">
import { nextTick, onUnmounted, reactive, ref, watch } from 'vue';
import axios from 'axios';
import { Edit3, Plus, Power, Trash2, X } from 'lucide-vue-next';
import { confirmAction, showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { UnitCategoryRecord } from '@/types/units';

interface Props {
    open: boolean;
    nextCodePreview?: string;
}

const props = withDefaults(defineProps<Props>(), {
    nextCodePreview: 'UCAT-001',
});

const emit = defineEmits<{
    close: [];
    updated: [];
}>();

const categories = ref<UnitCategoryRecord[]>([]);
const isLoading = ref(false);
const isSaving = ref(false);
const editingId = ref<number | null>(null);
const errorText = ref<string | null>(null);
const closeButtonRef = ref<HTMLButtonElement | null>(null);
const previouslyFocused = ref<HTMLElement | null>(null);

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.open) {
        emit('close');
    }
}

const form = reactive({
    category_code: '',
    category_name: '',
    description: '',
    allows_standard_conversion: true,
    display_order: 0,
    status: 'active' as 'active' | 'inactive',
});

async function loadCategories(): Promise<void> {
    isLoading.value = true;
    try {
        const res = await axios.get<{ data: UnitCategoryRecord[] }>(routes.apiUnitCategories);
        categories.value = res.data.data;
    } catch {
        showErrorToast('Failed to load unit categories.');
    } finally {
        isLoading.value = false;
    }
}

watch(
    () => props.open,
    async (isOpen) => {
        if (isOpen) {
            previouslyFocused.value = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            document.body.style.overflow = 'hidden';
            window.addEventListener('keydown', handleKeydown);
            resetForm();
            void loadCategories();
            await nextTick();
            closeButtonRef.value?.focus();
        } else {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', handleKeydown);
            previouslyFocused.value?.focus();
            previouslyFocused.value = null;
        }
    }
);

onUnmounted(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', handleKeydown);
});

function resetForm(): void {
    editingId.value = null;
    errorText.value = null;
    form.category_code = '';
    form.category_name = '';
    form.description = '';
    form.allows_standard_conversion = true;
    form.display_order = 0;
    form.status = 'active';
}

function startEdit(cat: UnitCategoryRecord): void {
    editingId.value = cat.id;
    errorText.value = null;
    form.category_code = cat.category_code;
    form.category_name = cat.category_name;
    form.description = cat.description ?? '';
    form.allows_standard_conversion = cat.allows_standard_conversion;
    form.display_order = cat.display_order;
    form.status = cat.status;
}

async function saveCategory(): Promise<void> {
    isSaving.value = true;
    errorText.value = null;

    try {
        if (editingId.value === null) {
            await axios.post(routes.apiUnitCategories, {
                category_code: form.category_code || null,
                category_name: form.category_name,
                description: form.description || null,
                allows_standard_conversion: form.allows_standard_conversion,
                display_order: form.display_order,
                status: form.status,
            });
            showSuccessToast('Unit category created.');
        } else {
            await axios.put(routes.apiUnitCategoryUpdate(editingId.value), {
                category_name: form.category_name,
                description: form.description || null,
                allows_standard_conversion: form.allows_standard_conversion,
                display_order: form.display_order,
                status: form.status,
            });
            showSuccessToast('Unit category updated.');
        }
        resetForm();
        await loadCategories();
        emit('updated');
    } catch (err: unknown) {
        if (axios.isAxiosError(err)) {
            const firstError = Object.values(err.response?.data?.errors ?? {})[0];
            errorText.value = Array.isArray(firstError) ? String(firstError[0]) : (err.response?.data?.message ?? 'Save failed.');
        }
    } finally {
        isSaving.value = false;
    }
}

async function toggleStatus(cat: UnitCategoryRecord): Promise<void> {
    const nextStatus = cat.status === 'active' ? 'inactive' : 'active';
    try {
        await axios.patch(routes.apiUnitCategoryToggleStatus(cat.id), { status: nextStatus });
        showSuccessToast(`Category ${nextStatus === 'active' ? 'activated' : 'deactivated'}.`);
        await loadCategories();
        emit('updated');
    } catch (err: unknown) {
        if (axios.isAxiosError(err)) {
            const firstError = Object.values(err.response?.data?.errors ?? {})[0];
            showErrorToast(Array.isArray(firstError) ? String(firstError[0]) : (err.response?.data?.message ?? 'Failed to update status.'));
        }
    }
}

async function deleteCategory(cat: UnitCategoryRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: `Delete "${cat.category_name}"?`,
        text: 'Categories with assigned units cannot be deleted.',
        confirmButtonText: 'Delete',
        tone: 'danger',
    });

    if (!confirmed) {
        return;
    }

    try {
        await axios.delete(routes.apiUnitCategoryDelete(cat.id));
        showSuccessToast('Unit category deleted.');
        await loadCategories();
        emit('updated');
    } catch (err: unknown) {
        if (axios.isAxiosError(err)) {
            const firstError = Object.values(err.response?.data?.errors ?? {})[0];
            showErrorToast(Array.isArray(firstError) ? String(firstError[0]) : (err.response?.data?.message ?? 'Delete failed.'));
        }
    }
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            @click.self="emit('close')"
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-labelledby="unit-cat-modal-title"
                class="flex max-h-[90vh] w-full max-w-4xl flex-col rounded-xl bg-white shadow-2xl"
            >
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <div>
                        <h2 id="unit-cat-modal-title" class="text-lg font-bold text-slate-900">
                            Manage Unit Categories
                        </h2>
                        <p class="text-xs text-slate-500">
                            Create, edit, or toggle status for measurement categories.
                        </p>
                    </div>
                    <button
                        ref="closeButtonRef"
                        type="button"
                        aria-label="Close modal"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                        @click="emit('close')"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto p-6">
                    <!-- Inline Form -->
                    <form class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3" @submit.prevent="saveCategory">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold uppercase tracking-wide text-slate-700">
                                {{ editingId === null ? 'New Unit Category' : 'Edit Unit Category' }}
                            </h3>
                            <button
                                v-if="editingId !== null"
                                type="button"
                                class="text-xs font-semibold text-blue-700 hover:underline"
                                @click="resetForm"
                            >
                                Cancel Edit
                            </button>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label for="ucat_category_code" class="block text-[11px] font-semibold uppercase text-slate-600">Code</label>
                                <input
                                    id="ucat_category_code"
                                    v-model="form.category_code"
                                    type="text"
                                    :readonly="editingId !== null"
                                    :placeholder="`Auto (${nextCodePreview})`"
                                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-xs"
                                />
                            </div>
                            <div>
                                <label for="ucat_category_name" class="block text-[11px] font-semibold uppercase text-slate-600">Name *</label>
                                <input
                                    id="ucat_category_name"
                                    v-model="form.category_name"
                                    type="text"
                                    required
                                    placeholder="e.g., Temperature"
                                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                                />
                            </div>
                            <div>
                                <label for="ucat_display_order" class="block text-[11px] font-semibold uppercase text-slate-600">Display Order</label>
                                <input
                                    id="ucat_display_order"
                                    v-model.number="form.display_order"
                                    type="number"
                                    min="0"
                                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                                />
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                                <input
                                    v-model="form.allows_standard_conversion"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 text-blue-700"
                                />
                                Allows Standard Conversion
                            </label>

                            <button
                                type="submit"
                                :disabled="isSaving"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                            >
                                <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                                {{ isSaving ? 'Saving...' : editingId === null ? 'Add Category' : 'Update Category' }}
                            </button>
                        </div>

                        <p v-if="errorText" class="text-xs font-medium text-rose-600">{{ errorText }}</p>
                    </form>

                    <!-- Category List -->
                    <div class="overflow-x-auto rounded-lg border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                            <thead class="bg-slate-50 font-semibold text-slate-600">
                                <tr>
                                    <th class="px-3 py-2.5">Code</th>
                                    <th class="px-3 py-2.5">Name</th>
                                    <th class="px-3 py-2.5">Std. Conversion</th>
                                    <th class="px-3 py-2.5">Units</th>
                                    <th class="px-3 py-2.5">Status</th>
                                    <th class="px-3 py-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                <tr v-if="isLoading">
                                    <td colspan="6" class="px-3 py-6 text-center text-slate-500">Loading...</td>
                                </tr>
                                <tr v-for="cat in categories" :key="cat.id">
                                    <td class="px-3 py-2.5 font-mono font-semibold text-blue-700">{{ cat.category_code }}</td>
                                    <td class="px-3 py-2.5 font-semibold text-slate-900">{{ cat.category_name }}</td>
                                    <td class="px-3 py-2.5">{{ cat.allows_standard_conversion ? 'Yes' : 'No' }}</td>
                                    <td class="px-3 py-2.5">{{ cat.units_count }}</td>
                                    <td class="px-3 py-2.5">
                                        <span
                                            class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                            :class="cat.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'"
                                        >
                                            {{ cat.status === 'active' ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 text-right space-x-1">
                                        <button
                                            v-if="cat.can.update"
                                            type="button"
                                            title="Edit"
                                            :aria-label="`Edit ${cat.category_name}`"
                                            class="rounded p-1 text-slate-500 hover:bg-blue-50 hover:text-blue-700"
                                            @click="startEdit(cat)"
                                        >
                                            <Edit3 class="h-3.5 w-3.5" aria-hidden="true" />
                                        </button>
                                        <button
                                            v-if="cat.can.toggle_status"
                                            type="button"
                                            title="Toggle Status"
                                            :aria-label="`${cat.status === 'active' ? 'Deactivate' : 'Activate'} ${cat.category_name}`"
                                            class="rounded p-1 text-slate-500 hover:bg-amber-50 hover:text-amber-700"
                                            @click="toggleStatus(cat)"
                                        >
                                            <Power class="h-3.5 w-3.5" aria-hidden="true" />
                                        </button>
                                        <button
                                            v-if="cat.can.delete"
                                            type="button"
                                            title="Delete"
                                            :aria-label="`Delete ${cat.category_name}`"
                                            class="rounded p-1 text-slate-500 hover:bg-rose-50 hover:text-rose-700"
                                            @click="deleteCategory(cat)"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
