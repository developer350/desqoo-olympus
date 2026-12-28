<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import axios from 'axios';
import {
    AlertCircle,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    Upload,
    X,
} from 'lucide-vue-next';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { ImportPreviewResponse } from '@/types/item-categories';

interface Props {
    open: boolean;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    close: [];
    imported: [];
}>();

const closeButtonRef = ref<HTMLButtonElement | null>(null);
let previouslyFocused: HTMLElement | null = null;
let previousOverflow = '';

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.open) {
        handleClose();
    }
}

watch(
    () => props.open,
    async (isOpen, wasOpen) => {
        if (isOpen && !wasOpen) {
            previouslyFocused = document.activeElement as HTMLElement | null;
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            window.addEventListener('keydown', onKeydown);
            await nextTick();
            closeButtonRef.value?.focus();
        } else if (!isOpen && wasOpen) {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', onKeydown);
            previouslyFocused?.focus();
            previouslyFocused = null;
        }
    }
);

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    if (props.open) {
        document.body.style.overflow = previousOverflow;
    }
});

const selectedFile = ref<File | null>(null);
const isUploading = ref(false);
const isConfirming = ref(false);
const preview = ref<ImportPreviewResponse | null>(null);
const errorMessage = ref<string | null>(null);

function resetState(): void {
    selectedFile.value = null;
    preview.value = null;
    errorMessage.value = null;
}

function handleClose(): void {
    resetState();
    emit('close');
}

function onFileChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    selectedFile.value = target.files?.[0] ?? null;
    preview.value = null;
    errorMessage.value = null;
}

async function uploadPreview(): Promise<void> {
    if (!selectedFile.value) {
        return;
    }

    isUploading.value = true;
    errorMessage.value = null;

    try {
        const formData = new FormData();
        formData.append('file', selectedFile.value);

        const response = await axios.post<ImportPreviewResponse>(
            routes.itemCategoriesImportPreview,
            formData,
            { headers: { 'Content-Type': 'multipart/form-data' } }
        );
        preview.value = response.data;
    } catch (error: unknown) {
        const err = error as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } };
        const firstFieldError = err.response?.data?.errors
            ? Object.values(err.response.data.errors)[0]?.[0]
            : undefined;
        errorMessage.value = firstFieldError ?? err.response?.data?.message ?? 'Failed to parse import file.';
    } finally {
        isUploading.value = false;
    }
}

async function confirmImport(): Promise<void> {
    if (!preview.value || preview.value.valid_count === 0) {
        return;
    }

    isConfirming.value = true;
    errorMessage.value = null;

    try {
        const response = await axios.post<{ message: string; imported_count: number }>(
            routes.itemCategoriesImportConfirm,
            { import_token: preview.value.import_token }
        );
        showSuccessToast(response.data.message);
        resetState();
        emit('imported');
        emit('close');
    } catch (error: unknown) {
        const err = error as { response?: { data?: { message?: string } } };
        const msg = err.response?.data?.message ?? 'Failed to import categories.';
        errorMessage.value = msg;
        showErrorToast(msg);
    } finally {
        isConfirming.value = false;
    }
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            @click.self="handleClose"
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-labelledby="import-modal-title"
                class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
            >
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <div class="flex items-center gap-2.5">
                        <FileSpreadsheet class="h-5 w-5 text-blue-700" aria-hidden="true" />
                        <h2 id="import-modal-title" class="text-base font-bold text-slate-900">
                            Import Item Categories
                        </h2>
                    </div>
                    <button
                        ref="closeButtonRef"
                        type="button"
                        aria-label="Close modal"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                        @click="handleClose"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto p-6">
                    <!-- Step 1: Download Template -->
                    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900">
                                1. Download Template
                            </h3>
                            <p class="text-xs text-slate-500">
                                Use our standard Excel or CSV template for accurate column mapping.
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <a
                                :href="`${routes.itemCategoriesImportTemplate}?format=xlsx`"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                <Download class="h-3.5 w-3.5" aria-hidden="true" />
                                Excel (.xlsx)
                            </a>
                            <a
                                :href="`${routes.itemCategoriesImportTemplate}?format=csv`"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                <Download class="h-3.5 w-3.5" aria-hidden="true" />
                                CSV
                            </a>
                        </div>
                    </div>

                    <!-- Step 2: Upload File -->
                    <div class="space-y-3">
                        <h3 class="text-sm font-semibold text-slate-900">
                            2. Upload &amp; Validate File
                        </h3>
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <input
                                type="file"
                                accept=".xlsx,.csv"
                                aria-label="Select XLSX or CSV file to import"
                                class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3.5 file:py-2 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                @change="onFileChange"
                            />
                            <button
                                type="button"
                                :disabled="!selectedFile || isUploading"
                                class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                                @click="uploadPreview"
                            >
                                <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                                {{ isUploading ? 'Validating...' : 'Preview Import' }}
                            </button>
                        </div>

                        <div
                            v-if="errorMessage"
                            class="flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700"
                        >
                            <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>{{ errorMessage }}</span>
                        </div>
                    </div>

                    <!-- Step 3: Preview Table -->
                    <div v-if="preview" class="space-y-3">
                        <div class="flex flex-wrap items-center gap-3 text-xs">
                            <span class="rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-700">
                                Total: {{ preview.total_rows }}
                            </span>
                            <span class="rounded-full bg-emerald-50 px-3 py-1 font-semibold text-emerald-700 border border-emerald-200">
                                Valid: {{ preview.valid_count }}
                            </span>
                            <span
                                v-if="preview.invalid_count > 0"
                                class="rounded-full bg-rose-50 px-3 py-1 font-semibold text-rose-700 border border-rose-200"
                            >
                                Invalid: {{ preview.invalid_count }}
                            </span>
                        </div>

                        <div class="max-h-64 overflow-auto rounded-xl border border-slate-200">
                            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                                <thead class="bg-slate-50 font-semibold text-slate-600 uppercase">
                                    <tr>
                                        <th scope="col" class="px-3 py-2">Row</th>
                                        <th scope="col" class="px-3 py-2">Code</th>
                                        <th scope="col" class="px-3 py-2">Name</th>
                                        <th scope="col" class="px-3 py-2">Validation</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr
                                        v-for="row in preview.rows"
                                        :key="row.row_number"
                                        :class="row.valid ? 'bg-white' : 'bg-rose-50/40'"
                                    >
                                        <td class="px-3 py-2 font-mono text-slate-500">
                                            #{{ row.row_number }}
                                        </td>
                                        <td class="px-3 py-2 font-mono text-slate-700">
                                            {{ row.data.category_code ?? 'Auto' }}
                                        </td>
                                        <td class="px-3 py-2 font-medium text-slate-900">
                                            {{ row.data.category_name || '—' }}
                                        </td>
                                        <td class="px-3 py-2">
                                            <span
                                                v-if="row.valid"
                                                class="inline-flex items-center gap-1 font-semibold text-emerald-700"
                                            >
                                                <CheckCircle2 class="h-3.5 w-3.5" aria-hidden="true" />
                                                Ready
                                            </span>
                                            <ul v-else class="list-disc pl-4 text-rose-700">
                                                <li v-for="(err, idx) in row.errors" :key="idx">
                                                    {{ err }}
                                                </li>
                                            </ul>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2.5 border-t border-slate-200 bg-slate-50 px-6 py-3">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        @click="handleClose"
                    >
                        Cancel
                    </button>
                    <button
                        v-if="preview && preview.valid_count > 0"
                        type="button"
                        :disabled="isConfirming"
                        class="rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                        @click="confirmImport"
                    >
                        {{ isConfirming ? 'Importing...' : `Import ${preview.valid_count} Valid Row(s)` }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
