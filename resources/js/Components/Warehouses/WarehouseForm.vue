<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { City, Country, State } from 'country-state-city';
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import { INDIA_STATES_DISTRICTS } from '@/data/indiaStatesDistricts';
import { routes } from '@/lib/routes';
import type { WarehouseRecord, WarehouseTypeOption } from '@/types/warehouses';

interface Props {
    mode: 'create' | 'edit';
    warehouse?: WarehouseRecord;
    nextCodePreview?: string;
    warehouseTypes: WarehouseTypeOption[];
    isModal?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    warehouse: undefined,
    nextCodePreview: 'WH-001',
    isModal: false,
});

const emit = defineEmits<{
    close: [];
    saved: [];
}>();

const form = useForm({
    warehouse_code: props.mode === 'edit' ? (props.warehouse?.warehouse_code ?? '') : '',
    warehouse_name: props.warehouse?.warehouse_name ?? '',
    warehouse_type: props.warehouse?.warehouse_type ?? 'general',
    description: props.warehouse?.description ?? '',
    address_line_1: props.warehouse?.address_line_1 ?? '',
    address_line_2: props.warehouse?.address_line_2 ?? '',
    country: props.warehouse?.country ?? 'India',
    state: props.warehouse?.state ?? '',
    district: props.warehouse?.district ?? '',
    city: props.warehouse?.city ?? '',
    pin_code: props.warehouse?.pin_code ?? '',
    contact_person: props.warehouse?.contact_person ?? '',
    contact_number: props.warehouse?.contact_number ?? '',
    email: props.warehouse?.email ?? '',
    allow_stock_receipt: props.warehouse?.allow_stock_receipt ?? true,
    allow_stock_issue: props.warehouse?.allow_stock_issue ?? true,
    allow_stock_transfer: props.warehouse?.allow_stock_transfer ?? true,
    allow_production_issue: props.warehouse?.allow_production_issue ?? false,
    allow_finished_goods_storage: props.warehouse?.allow_finished_goods_storage ?? false,
    allow_negative_stock: props.warehouse?.allow_negative_stock ?? false,
    is_default: props.warehouse?.is_default ?? false,
    track_storage_locations: props.warehouse?.track_storage_locations ?? false,
    track_rack_shelf_bin: props.warehouse?.track_rack_shelf_bin ?? false,
    display_order: props.warehouse?.display_order ?? 0,
    remarks: props.warehouse?.remarks ?? '',
    status: props.warehouse?.status ?? 'active',
    save_and_another: false,
    from_modal: props.isModal,
});

const duplicateCodeError = ref<string | null>(null);
const duplicateNameError = ref<string | null>(null);
let codeCheckTimer: ReturnType<typeof setTimeout> | null = null;
let nameCheckTimer: ReturnType<typeof setTimeout> | null = null;

const codeError = computed(() => duplicateCodeError.value || form.errors.warehouse_code || null);
const nameError = computed(() => duplicateNameError.value || form.errors.warehouse_name || null);

const allCountries = Country.getAllCountries();

const countryOptions = computed(() => {
    const names = allCountries.map((c) => c.name);
    const current = form.country.trim();
    if (current && !names.includes(current)) {
        return [current, ...names];
    }
    return names;
});

const selectedCountryObj = computed(() =>
    allCountries.find(
        (c) => c.name.toLowerCase() === form.country.trim().toLowerCase()
    ) ?? null
);

const isIndia = computed(
    () => selectedCountryObj.value?.isoCode === 'IN'
);

const stateOptions = computed(() => {
    if (!selectedCountryObj.value) {
        return [];
    }
    const list = State.getStatesOfCountry(selectedCountryObj.value.isoCode).map((s) => s.name);
    const current = form.state.trim();
    if (current && list.length > 0 && !list.includes(current)) {
        return [current, ...list];
    }
    return list;
});

const selectedStateObj = computed(() => {
    if (!selectedCountryObj.value || !form.state.trim()) {
        return null;
    }
    return (
        State.getStatesOfCountry(selectedCountryObj.value.isoCode).find(
            (s) => s.name.toLowerCase() === form.state.trim().toLowerCase()
        ) ?? null
    );
});

const districtOptions = computed(() => {
    let list: string[] = [];
    if (isIndia.value && INDIA_STATES_DISTRICTS[form.state]) {
        list = INDIA_STATES_DISTRICTS[form.state];
    } else if (selectedCountryObj.value && selectedStateObj.value) {
        list = City.getCitiesOfState(
            selectedCountryObj.value.isoCode,
            selectedStateObj.value.isoCode
        ).map((city) => city.name);
    }

    const current = form.district.trim();
    if (current && list.length > 0 && !list.includes(current)) {
        return [current, ...list];
    }
    return list;
});

watch(
    () => form.country,
    (newCountry, oldCountry) => {
        if (newCountry === oldCountry) {
            return;
        }
        if (!stateOptions.value.includes(form.state)) {
            form.state = '';
            form.district = '';
        }
    }
);

watch(
    () => form.state,
    (newState, oldState) => {
        if (newState === oldState) {
            return;
        }
        if (districtOptions.value.length > 0 && !districtOptions.value.includes(form.district)) {
            form.district = '';
        } else if (districtOptions.value.length === 0) {
            form.district = '';
        }
    }
);

async function checkDuplicateCode(): Promise<void> {
    const trimmed = form.warehouse_code.trim();
    if (!trimmed) {
        duplicateCodeError.value = null;
        return;
    }

    try {
        const response = await axios.get<{ exists: boolean; message: string | null }>(
            routes.warehousesCheckCode,
            {
                params: {
                    code: trimmed,
                    ignore_id: props.warehouse?.id,
                },
            }
        );
        duplicateCodeError.value = response.data.exists ? response.data.message : null;
    } catch {
        // Ignore network errors on background check
    }
}

async function checkDuplicateName(): Promise<void> {
    const trimmed = form.warehouse_name.trim();
    if (!trimmed) {
        duplicateNameError.value = null;
        return;
    }

    try {
        const response = await axios.get<{ exists: boolean; message: string | null }>(
            routes.warehousesCheckName,
            {
                params: {
                    name: trimmed,
                    ignore_id: props.warehouse?.id,
                },
            }
        );
        duplicateNameError.value = response.data.exists ? response.data.message : null;
    } catch {
        // Ignore network errors on background check
    }
}

function onCodeInput(): void {
    duplicateCodeError.value = null;
    if (codeCheckTimer) clearTimeout(codeCheckTimer);
    codeCheckTimer = setTimeout(() => {
        checkDuplicateCode();
    }, 300);
}

function onNameInput(): void {
    duplicateNameError.value = null;
    if (nameCheckTimer) clearTimeout(nameCheckTimer);
    nameCheckTimer = setTimeout(() => {
        checkDuplicateName();
    }, 300);
}

function submit(saveAndAnother = false): void {
    if (duplicateCodeError.value || duplicateNameError.value) {
        return;
    }

    form.save_and_another = saveAndAnother;
    form.from_modal = props.isModal;

    if (props.mode === 'create') {
        form.post(routes.warehouses, {
            preserveScroll: true,
            onSuccess: () => {
                if (saveAndAnother) {
                    form.reset();
                    form.status = 'active';
                    form.warehouse_type = 'general';
                    form.country = 'India';
                    form.allow_stock_receipt = true;
                    form.allow_stock_issue = true;
                    form.allow_stock_transfer = true;
                    duplicateCodeError.value = null;
                    duplicateNameError.value = null;
                }
                emit('saved');
            },
        });
    } else if (props.warehouse) {
        form.put(routes.warehouseUpdate(props.warehouse.id), {
            preserveScroll: true,
            onSuccess: () => {
                emit('saved');
            },
        });
    }
}
</script>

<template>
    <form class="space-y-6" @submit.prevent="submit(false)">
        <!-- Basic Information -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-sm font-bold text-slate-900">Basic Information</h2>
                <p class="text-xs text-slate-500">Core identification, classification, and operational status.</p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label for="warehouse_code" class="block text-xs font-semibold text-slate-700">
                        Warehouse Code
                    </label>
                    <input
                        id="warehouse_code"
                        :value="mode === 'edit' ? form.warehouse_code : nextCodePreview"
                        type="text"
                        readonly
                        aria-readonly="true"
                        class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 font-mono text-sm font-semibold text-slate-700 uppercase cursor-not-allowed focus:outline-none"
                    />
                    <p v-if="form.errors.warehouse_code" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.warehouse_code }}
                    </p>
                    <p v-else-if="mode === 'create'" class="mt-1 text-[11px] text-slate-500">
                        Auto-generated unique warehouse code.
                    </p>
                </div>

                <div class="sm:col-span-2 lg:col-span-1">
                    <label for="warehouse_name" class="block text-xs font-semibold text-slate-700">
                        Warehouse Name <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="warehouse_name"
                        v-model="form.warehouse_name"
                        type="text"
                        required
                        maxlength="150"
                        placeholder="e.g. Main Raw Material Store"
                        class="mt-1 w-full rounded-lg border px-3 py-2 text-sm text-slate-900 focus:outline-none focus:ring-2"
                        :class="
                            nameError
                                ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20'
                                : 'border-slate-300 focus:border-blue-600 focus:ring-blue-600/20'
                        "
                        @input="onNameInput"
                    />
                    <p v-if="nameError" class="mt-1 text-xs text-rose-600">{{ nameError }}</p>
                </div>

                <div>
                    <label for="warehouse_type" class="block text-xs font-semibold text-slate-700">
                        Warehouse Type <span class="text-rose-600">*</span>
                    </label>
                    <select
                        id="warehouse_type"
                        v-model="form.warehouse_type"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    >
                        <option
                            v-for="opt in warehouseTypes"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </option>
                    </select>
                    <p v-if="form.errors.warehouse_type" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.warehouse_type }}
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <label for="warehouse_description" class="block text-xs font-semibold text-slate-700">
                        Description
                    </label>
                    <textarea
                        id="warehouse_description"
                        v-model="form.description"
                        rows="2"
                        maxlength="2000"
                        placeholder="Purpose, storage scope, or operational notes..."
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                    <p v-if="form.errors.description" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.description }}
                    </p>
                </div>

                <div>
                    <label for="warehouse_status" class="block text-xs font-semibold text-slate-700">
                        Warehouse Status <span class="text-rose-600">*</span>
                    </label>
                    <select
                        id="warehouse_status"
                        v-model="form.status"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <p v-if="form.errors.status" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.status }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Address -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-sm font-bold text-slate-900">Address</h2>
                <p class="text-xs text-slate-500">Physical facility location details.</p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="address_line_1" class="block text-xs font-semibold text-slate-700">
                        Address Line 1
                    </label>
                    <input
                        id="address_line_1"
                        v-model="form.address_line_1"
                        type="text"
                        maxlength="255"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
                <div>
                    <label for="address_line_2" class="block text-xs font-semibold text-slate-700">
                        Address Line 2
                    </label>
                    <input
                        id="address_line_2"
                        v-model="form.address_line_2"
                        type="text"
                        maxlength="255"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label for="country" class="block text-xs font-semibold text-slate-700">Country</label>
                    <select
                        id="country"
                        v-model="form.country"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    >
                        <option value="">Select Country</option>
                        <option v-for="c in countryOptions" :key="c" :value="c">
                            {{ c }}
                        </option>
                    </select>
                </div>
                <div>
                    <label for="state" class="block text-xs font-semibold text-slate-700">State</label>
                    <select
                        v-if="stateOptions.length > 0"
                        id="state"
                        v-model="form.state"
                        :disabled="!form.country"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    >
                        <option value="">Select State</option>
                        <option v-for="st in stateOptions" :key="st" :value="st">
                            {{ st }}
                        </option>
                    </select>
                    <input
                        v-else
                        id="state"
                        v-model="form.state"
                        type="text"
                        maxlength="100"
                        placeholder="Enter state / province"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
                <div>
                    <label for="district" class="block text-xs font-semibold text-slate-700">District</label>
                    <select
                        v-if="stateOptions.length > 0 && (!form.state || districtOptions.length > 0)"
                        id="district"
                        v-model="form.district"
                        :disabled="!form.state"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        :class="!form.state ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : 'bg-white text-slate-900'"
                    >
                        <option value="">{{ form.state ? 'Select District' : 'Select state first' }}</option>
                        <option v-for="dist in districtOptions" :key="dist" :value="dist">
                            {{ dist }}
                        </option>
                    </select>
                    <input
                        v-else
                        id="district"
                        v-model="form.district"
                        type="text"
                        maxlength="100"
                        placeholder="Enter district"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
                <div>
                    <label for="city" class="block text-xs font-semibold text-slate-700">City</label>
                    <input
                        id="city"
                        v-model="form.city"
                        type="text"
                        maxlength="100"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
                <div>
                    <label for="pin_code" class="block text-xs font-semibold text-slate-700">PIN Code</label>
                    <input
                        id="pin_code"
                        v-model="form.pin_code"
                        type="text"
                        maxlength="20"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
            </div>
        </section>

        <!-- Contact -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-sm font-bold text-slate-900">Contact</h2>
                <p class="text-xs text-slate-500">Primary storekeeper or facility contact person.</p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                    <label for="contact_person" class="block text-xs font-semibold text-slate-700">
                        Contact Person
                    </label>
                    <input
                        id="contact_person"
                        v-model="form.contact_person"
                        type="text"
                        maxlength="150"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
                <div>
                    <label for="contact_number" class="block text-xs font-semibold text-slate-700">
                        Contact Number
                    </label>
                    <input
                        id="contact_number"
                        v-model="form.contact_number"
                        type="text"
                        maxlength="30"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
                <div>
                    <label for="contact_email" class="block text-xs font-semibold text-slate-700">
                        Email Address
                    </label>
                    <input
                        id="contact_email"
                        v-model="form.email"
                        type="email"
                        maxlength="150"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                    <p v-if="form.errors.email" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.email }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Configuration -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-sm font-bold text-slate-900">Configuration</h2>
                <p class="text-xs text-slate-500">Inventory movement rules, tracking granularity, and default behavior.</p>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.allow_stock_receipt"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-xs font-semibold text-slate-900">Allow Stock Receipt</span>
                        <span class="block text-[11px] text-slate-500">Accept inbound GRN / purchases</span>
                    </div>
                </label>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.allow_stock_issue"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-xs font-semibold text-slate-900">Allow Stock Issue</span>
                        <span class="block text-[11px] text-slate-500">Permit outbound stock issues</span>
                    </div>
                </label>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.allow_stock_transfer"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-xs font-semibold text-slate-900">Allow Stock Transfer</span>
                        <span class="block text-[11px] text-slate-500">Inter-warehouse transfers</span>
                    </div>
                </label>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.allow_production_issue"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-xs font-semibold text-slate-900">Allow Production Issue</span>
                        <span class="block text-[11px] text-slate-500">Issue materials to shop floor</span>
                    </div>
                </label>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.allow_finished_goods_storage"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-xs font-semibold text-slate-900">Allow Finished Goods Storage</span>
                        <span class="block text-[11px] text-slate-500">Store completed production output</span>
                    </div>
                </label>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.allow_negative_stock"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-xs font-semibold text-slate-900">Allow Negative Stock</span>
                        <span class="block text-[11px] text-slate-500">Disabled by default for safety</span>
                    </div>
                </label>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.is_default"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-xs font-semibold text-slate-900">Default Warehouse</span>
                        <span class="block text-[11px] text-slate-500">Only one active warehouse can be default</span>
                    </div>
                </label>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.track_storage_locations"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-xs font-semibold text-slate-900">Track Storage Locations</span>
                        <span class="block text-[11px] text-slate-500">Enable zones, bays, or floors</span>
                    </div>
                </label>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.track_rack_shelf_bin"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-xs font-semibold text-slate-900">Track Rack / Shelf / Bin</span>
                        <span class="block text-[11px] text-slate-500">Enable rack &amp; bin level tracking</span>
                    </div>
                </label>
            </div>
            <p v-if="form.errors.is_default" class="text-xs text-rose-600">
                {{ form.errors.is_default }}
            </p>
        </section>

        <!-- Additional -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-sm font-bold text-slate-900">Additional Information</h2>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                    <label for="display_order" class="block text-xs font-semibold text-slate-700">
                        Display Order
                    </label>
                    <input
                        id="display_order"
                        v-model.number="form.display_order"
                        type="number"
                        min="0"
                        max="100000"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                    <p v-if="form.errors.display_order" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.display_order }}
                    </p>
                </div>

                <div>
                    <label for="additional_status" class="block text-xs font-semibold text-slate-700">
                        Status
                    </label>
                    <select
                        id="additional_status"
                        v-model="form.status"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>

                <div class="sm:col-span-3">
                    <label for="remarks" class="block text-xs font-semibold text-slate-700">
                        Remarks
                    </label>
                    <textarea
                        id="remarks"
                        v-model="form.remarks"
                        rows="2"
                        maxlength="2000"
                        placeholder="Internal remarks or audit notes..."
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
            </div>
        </section>

        <!-- Actions -->
        <div class="flex flex-wrap items-center justify-end gap-3">
            <button
                v-if="isModal"
                type="button"
                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                @click="emit('close')"
            >
                Cancel
            </button>
            <Link
                v-else
                :href="routes.warehouses"
                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
                Cancel
            </Link>

            <button
                v-if="mode === 'create'"
                type="button"
                :disabled="form.processing || Boolean(duplicateCodeError) || Boolean(duplicateNameError)"
                class="rounded-lg border border-blue-700 bg-white px-4 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50 disabled:opacity-50"
                @click="submit(true)"
            >
                Save &amp; Add Another
            </button>

            <button
                type="submit"
                :disabled="form.processing || Boolean(duplicateCodeError) || Boolean(duplicateNameError)"
                class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-5 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
            >
                <Save class="h-3.5 w-3.5" aria-hidden="true" />
                {{ form.processing ? 'Saving...' : mode === 'create' ? 'Create Warehouse' : 'Save Changes' }}
            </button>
        </div>
    </form>
</template>
