<script setup lang="ts">
import { nextTick, onUnmounted, ref, watch } from 'vue';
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

interface RowError {
    column: string;
    message: string;
}

interface PreviewRow {
    row: number;
    valid: boolean;
    item_type_code: string;
    item_type_name: string;
    status: string;
    errors: RowError[];
}

interface InvalidRow {
    row: number;
    item_type_code: string;
    item_type_name: string;
    errors: RowError[];
    error_summary: string;
}

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'imported'): void;
}>();

const modalContainerRef = ref<HTMLElement | null>(null);
const closeButtonRef = ref<HTMLButtonElement | null>(null);
const previouslyFocused = ref<HTMLElement | null>(null);
const selectedFile = ref<File | null>(null);
const isPreviewing = ref(false);
const isConfirming = ref(false);
const previewToken = ref<string | null>(null);
const previewStats = ref<{ total: number; valid: number; invalid: number } | null>(null);
const previewRows = ref<PreviewRow[]>([]);
const invalidRows = ref<InvalidRow[]>([]);
const uploadError = ref<string | null>(null);

function resetState(): void {
    selectedFile.value = null;
    previewToken.value = null;
    previewStats.value = null;
    previewRows.value = [];
    invalidRows.value = [];
    uploadError.value = null;
}

function handleClose(): void {
    if (isPreviewing.value || isConfirming.value) {
        return;
    }
    resetState();
    emit('close');
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            previouslyFocused.value = document.activeElement as HTMLElement | null;
            nextTick(() => closeButtonRef.value?.focus());
        } else {
            previouslyFocused.value?.focus();
            previouslyFocused.value = null;
        }
    }
);

function onKeydown(e: KeyboardEvent): void {
    if (!props.open) return;

    if (e.key === 'Escape') {
        if (!isPreviewing.value && !isConfirming.value) {
            handleClose();
        }
        return;
    }

    if (e.key === 'Tab' && modalContainerRef.value) {
        const focusables = Array.from(
            modalContainerRef.value.querySelectorAll<HTMLElement>(
                'a[href], button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])'
            )
        );
        if (focusables.length === 0) return;

        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }
}

window.addEventListener('keydown', onKeydown);
onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown);
});

function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    selectedFile.value = input.files?.[0] ?? null;
    uploadError.value = null;
    previewToken.value = null;
    previewStats.value = null;
    previewRows.value = [];
    invalidRows.value = [];
}

async function handlePreview(): Promise<void> {
    if (!selectedFile.value) {
        uploadError.value = 'Please select a CSV or XLSX file to preview.';
        return;
    }

    isPreviewing.value = true;
    uploadError.value = null;

    try {
        const formData = new FormData();
        formData.append('file', selectedFile.value);
        const { data } = await axios.post(routes.itemTypesImportPreview, formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        previewToken.value = data.token;
        previewStats.value = {
            total: data.total_rows,
            valid: data.valid_count,
            invalid: data.invalid_count,
        };
        previewRows.value = data.preview_rows ?? [];
        invalidRows.value = data.invalid_rows ?? [];
    } catch (error: unknown) {
        if (axios.isAxiosError(error)) {
            uploadError.value =
                error.response?.data?.errors?.file?.[0] ??
                error.response?.data?.message ??
                'Failed to parse import file.';
        } else {
            uploadError.value = 'Failed to parse import file.';
        }
    } finally {
        isPreviewing.value = false;
    }
}

async function handleConfirm(): Promise<void> {
    if (!previewToken.value) return;

    isConfirming.value = true;
    try {
        const { data } = await axios.post(routes.itemTypesImportConfirm, {
            token: previewToken.value,
        });
        showSuccessToast(data.message ?? 'Item types imported successfully.');
        resetState();
        emit('imported');
        emit('close');
    } catch (error: unknown) {
        if (axios.isAxiosError(error)) {
            showErrorToast(
                error.response?.data?.errors?.token?.[0] ??
                    error.response?.data?.message ??
                    'Import confirmation failed.'
            );
        } else {
            showErrorToast('Import confirmation failed.');
        }
    } finally {
        isConfirming.value = false;
    }
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs"
        role="dialog"
        aria-modal="true"
        aria-labelledby="item-type-import-title"
        @click.self="handleClose"
    >
        <div
            ref="modalContainerRef"
            class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl"
        >
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                <div class="flex items-center gap-2.5">
                    <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                        <FileSpreadsheet class="h-5 w-5" />
                    </div>
                    <div>
                        <h2
                            id="item-type-import-title"
                            class="text-base font-semibold text-slate-900"
                        >
                            Import Item Types
                        </h2>
                        <p class="text-xs text-slate-500">
                            Upload a CSV or XLSX file to preview and import item types.
                        </p>
                    </div>
                </div>
                <button
                    ref="closeButtonRef"
                    type="button"
                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-50"
                    :disabled="isPreviewing || isConfirming"
                    aria-label="Close import modal"
                    @click="handleClose"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <div class="flex-1 space-y-5 overflow-y-auto p-6">
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <div class="text-xs text-slate-600">
                        Download the standard 20-column template before preparing your import file.
                    </div>
                    <div class="flex items-center gap-2">
                        <a
                            :href="`${routes.itemTypesImportTemplate}?format=xlsx`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" />
                            XLSX Template
                        </a>
                        <a
                            :href="`${routes.itemTypesImportTemplate}?format=csv`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" />
                            CSV Template
                        </a>
                    </div>
                </div>

                <div>
                    <label
                        for="item-type-import-file"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Select Import File (.xlsx, .csv)
                    </label>
                    <div class="mt-1.5 flex flex-wrap items-center gap-3">
                        <input
                            id="item-type-import-file"
                            type="file"
                            accept=".csv,.txt,.xlsx"
                            class="block w-full flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100"
                            @change="onFileChange"
                        />
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                            :disabled="!selectedFile || isPreviewing"
                            @click="handlePreview"
                        >
                            <Upload class="h-3.5 w-3.5" />
                            {{ isPreviewing ? 'Validating...' : 'Preview & Validate' }}
                        </button>
                    </div>
                    <p v-if="uploadError" class="mt-2 text-xs text-rose-600">
                        {{ uploadError }}
                    </p>
                </div>

                <div v-if="previewStats" class="space-y-4">
                    <div class="grid grid-cols-3 gap-3">
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                            <p class="text-[11px] font-medium text-slate-500 uppercase">
                                Total Rows
                            </p>
                            <p class="mt-1 text-lg font-bold text-slate-900">
                                {{ previewStats.total }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3">
                            <p class="text-[11px] font-medium text-emerald-700 uppercase">
                                Valid Rows
                            </p>
                            <p class="mt-1 text-lg font-bold text-emerald-800">
                                {{ previewStats.valid }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-rose-200 bg-rose-50 p-3">
                            <p class="text-[11px] font-medium text-rose-700 uppercase">
                                Invalid Rows
                            </p>
                            <p class="mt-1 text-lg font-bold text-rose-800">
                                {{ previewStats.invalid }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="invalidRows.length > 0"
                        class="rounded-xl border border-rose-200 bg-rose-50/70 p-4"
                    >
                        <h3 class="text-xs font-semibold text-rose-900">
                            Invalid Rows (Excluded from Import)
                        </h3>
                        <ul class="mt-2 max-h-40 space-y-1.5 overflow-y-auto text-xs text-rose-800">
                            <li v-for="err in invalidRows" :key="err.row">
                                <span class="font-semibold">Row {{ err.row }}</span>
                                ({{ err.item_type_name || err.item_type_code }}):
                                {{ err.error_summary }}
                            </li>
                        </ul>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th class="px-3 py-2 text-left font-semibold text-slate-600">
                                        Row
                                    </th>
                                    <th class="px-3 py-2 text-left font-semibold text-slate-600">
                                        Code
                                    </th>
                                    <th class="px-3 py-2 text-left font-semibold text-slate-600">
                                        Name
                                    </th>
                                    <th class="px-3 py-2 text-left font-semibold text-slate-600">
                                        Validation
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                <tr v-for="row in previewRows" :key="row.row">
                                    <td class="px-3 py-2 text-slate-500">
                                        {{ row.row }}
                                    </td>
                                    <td class="px-3 py-2 font-mono font-medium text-slate-800">
                                        {{ row.item_type_code }}
                                    </td>
                                    <td class="px-3 py-2 text-slate-900">
                                        {{ row.item_type_name }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <span
                                            v-if="row.valid"
                                            class="inline-flex items-center gap-1 font-medium text-emerald-700"
                                        >
                                            <CheckCircle2 class="h-3.5 w-3.5" />
                                            Valid
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 font-medium text-rose-700"
                                        >
                                            <AlertCircle class="h-3.5 w-3.5" />
                                            {{ row.errors[0]?.message ?? 'Invalid' }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-slate-200 px-6 py-4">
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="isPreviewing || isConfirming"
                    @click="handleClose"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-blue-700 disabled:opacity-50"
                    :disabled="!previewToken || (previewStats?.valid ?? 0) === 0 || isConfirming"
                    @click="handleConfirm"
                >
                    {{
                        isConfirming
                            ? 'Importing...'
                            : `Import ${previewStats?.valid ?? 0} Valid Row(s)`
                    }}
                </button>
            </div>
        </div>
    </div>
</template>
