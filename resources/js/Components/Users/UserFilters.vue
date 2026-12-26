<script setup lang="ts">
import { RotateCcw, Search } from 'lucide-vue-next';
import type { RoleOption, UserFiltersState } from '@/types/users';

interface Props {
    search: string;
    role: string;
    status: UserFiltersState['status'];
    perPage: number;
    roles: RoleOption[];
    hasActiveFilters: boolean;
}

defineProps<Props>();

const emit = defineEmits<{
    (e: 'update:search', value: string): void;
    (e: 'update:role', value: string): void;
    (e: 'update:status', value: UserFiltersState['status']): void;
    (e: 'update:perPage', value: number): void;
    (e: 'reset'): void;
}>();

const perPageOptions = [10, 15, 25, 50, 100];
</script>

<template>
    <div
        class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs"
    >
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
            <!-- Search -->
            <div class="lg:col-span-5">
                <label for="users-search" class="sr-only">
                    Search users by name or email
                </label>
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        aria-hidden="true"
                    />
                    <input
                        id="users-search"
                        type="search"
                        :value="search"
                        placeholder="Search by name or email..."
                        class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                        @input="
                            emit(
                                'update:search',
                                ($event.target as HTMLInputElement).value
                            )
                        "
                    />
                </div>
            </div>

            <!-- Role Filter -->
            <div class="lg:col-span-3">
                <label for="users-role-filter" class="sr-only">
                    Filter by role
                </label>
                <select
                    id="users-role-filter"
                    :value="role"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                    @change="
                        emit(
                            'update:role',
                            ($event.target as HTMLSelectElement).value
                        )
                    "
                >
                    <option value="">All Roles</option>
                    <option
                        v-for="option in roles"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </div>

            <!-- Status Filter -->
            <div class="lg:col-span-2">
                <label for="users-status-filter" class="sr-only">
                    Filter by status
                </label>
                <select
                    id="users-status-filter"
                    :value="status"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                    @change="
                        emit(
                            'update:status',
                            ($event.target as HTMLSelectElement)
                                .value as UserFiltersState['status']
                        )
                    "
                >
                    <option value="all">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>

            <!-- Per Page & Reset -->
            <div class="flex items-center gap-2 lg:col-span-2">
                <label for="users-per-page" class="sr-only">
                    Records per page
                </label>
                <select
                    id="users-per-page"
                    :value="perPage"
                    aria-label="Records per page"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20"
                    @change="
                        emit(
                            'update:perPage',
                            Number(($event.target as HTMLSelectElement).value)
                        )
                    "
                >
                    <option
                        v-for="size in perPageOptions"
                        :key="size"
                        :value="size"
                    >
                        {{ size }} / page
                    </option>
                </select>

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    title="Reset filters"
                    aria-label="Reset filters"
                    class="inline-flex shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white p-2 text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                    @click="emit('reset')"
                >
                    <RotateCcw class="h-4 w-4" aria-hidden="true" />
                </button>
            </div>
        </div>
    </div>
</template>
