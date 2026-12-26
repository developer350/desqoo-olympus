<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronLeft,
    ChevronRight,
    Loader2,
    Mail,
    Shield,
    Trash2,
    UserCheck,
    UserMinus,
    Users,
    X,
} from 'lucide-vue-next';
import UserActions from '@/Components/Users/UserActions.vue';
import UserStatusBadge from '@/Components/Users/UserStatusBadge.vue';
import type {
    PaginatedUsers,
    SortDirection,
    UserBulkAction,
    UserRecord,
    UserSortableColumn,
} from '@/types/users';

interface Props {
    users: PaginatedUsers;
    sort: UserSortableColumn;
    direction: SortDirection;
    isLoading: boolean;
    processingUserId: number | null;
    isBulkProcessing: boolean;
    activeBulkAction: UserBulkAction | null;
    selectedIds: number[];
    allSelected: boolean;
    someSelected: boolean;
    hasActiveFilters: boolean;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'toggle-sort', column: UserSortableColumn): void;
    (e: 'toggle-select-all'): void;
    (e: 'toggle-select-row', id: number): void;
    (e: 'clear-selection'): void;
    (e: 'bulk-action', action: UserBulkAction): void;
    (e: 'go-to-page', url: string | null): void;
    (e: 'reset-filters'): void;
    (e: 'edit', user: UserRecord): void;
    (e: 'toggle-status', user: UserRecord): void;
    (e: 'send-reset-link', user: UserRecord): void;
    (e: 'delete', user: UserRecord): void;
}>();

const columns: Array<{ key: UserSortableColumn; label: string }> = [
    { key: 'name', label: 'User' },
    { key: 'role', label: 'Role' },
    { key: 'is_active', label: 'Status' },
    { key: 'last_login_at', label: 'Last Login' },
    { key: 'created_at', label: 'Created' },
];

function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/);
    return parts
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
}

function isRowSelected(id: number): boolean {
    return props.selectedIds.includes(id);
}

function cleanPaginationLabel(label: string): string {
    return label
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/<[^>]*>/g, '')
        .trim();
}
</script>

<template>
    <div
        class="relative overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs"
        :aria-busy="isLoading || isBulkProcessing"
    >
        <!-- Loading Bar -->
        <div
            v-if="isLoading || isBulkProcessing"
            class="absolute inset-x-0 top-0 z-10 h-0.5 animate-pulse bg-blue-600"
            aria-hidden="true"
        />

        <!-- Bulk Action Toolbar -->
        <div
            v-if="selectedIds.length > 0"
            role="toolbar"
            aria-label="Bulk user actions"
            class="flex flex-col gap-3 border-b border-blue-100 bg-blue-50/80 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-center gap-3">
                <span
                    aria-live="polite"
                    class="text-xs font-semibold text-blue-900"
                >
                    {{ selectedIds.length }}
                    {{ selectedIds.length === 1 ? 'user' : 'users' }} selected
                    on this page
                </span>
                <button
                    type="button"
                    :disabled="isBulkProcessing"
                    class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-blue-700 transition-colors hover:bg-blue-100 hover:text-blue-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('clear-selection')"
                >
                    <X class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Clear</span>
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    :disabled="isBulkProcessing"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-700 shadow-xs transition-colors hover:bg-emerald-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('bulk-action', 'activate')"
                >
                    <Loader2
                        v-if="
                            isBulkProcessing &&
                            activeBulkAction === 'activate'
                        "
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    <UserCheck
                        v-else
                        class="h-3.5 w-3.5"
                        aria-hidden="true"
                    />
                    <span>Activate</span>
                </button>

                <button
                    type="button"
                    :disabled="isBulkProcessing"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-amber-200 bg-white px-3 py-1.5 text-xs font-semibold text-amber-700 shadow-xs transition-colors hover:bg-amber-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-600 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('bulk-action', 'deactivate')"
                >
                    <Loader2
                        v-if="
                            isBulkProcessing &&
                            activeBulkAction === 'deactivate'
                        "
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    <UserMinus
                        v-else
                        class="h-3.5 w-3.5"
                        aria-hidden="true"
                    />
                    <span>Deactivate</span>
                </button>

                <button
                    type="button"
                    :disabled="isBulkProcessing"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-white px-3 py-1.5 text-xs font-semibold text-blue-700 shadow-xs transition-colors hover:bg-blue-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('bulk-action', 'send_reset_link')"
                >
                    <Loader2
                        v-if="
                            isBulkProcessing &&
                            activeBulkAction === 'send_reset_link'
                        "
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    <Mail v-else class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Send Reset Link</span>
                </button>

                <button
                    type="button"
                    :disabled="isBulkProcessing"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 shadow-xs transition-colors hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('bulk-action', 'delete')"
                >
                    <Loader2
                        v-if="
                            isBulkProcessing && activeBulkAction === 'delete'
                        "
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    <Trash2 v-else class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Delete</span>
                </button>
            </div>
        </div>

        <!-- Empty State -->
        <div
            v-if="users.data.length === 0"
            class="flex flex-col items-center justify-center px-6 py-16 text-center"
        >
            <div
                class="flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-500"
            >
                <Users class="h-6 w-6" aria-hidden="true" />
            </div>
            <h3 class="mt-4 text-sm font-semibold text-slate-900">
                {{
                    hasActiveFilters
                        ? 'No matching users found'
                        : 'No users found'
                }}
            </h3>
            <p class="mt-1 max-w-sm text-sm text-slate-500">
                {{
                    hasActiveFilters
                        ? 'Try adjusting your search query, role, or status filter.'
                        : 'Get started by adding a new user account.'
                }}
            </p>
            <button
                v-if="hasActiveFilters"
                type="button"
                class="mt-4 inline-flex items-center rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition-colors hover:bg-slate-50"
                @click="emit('reset-filters')"
            >
                Reset filters
            </button>
        </div>

        <!-- Desktop Table -->
        <div v-else class="hidden overflow-x-auto md:block">
            <table class="min-w-full divide-y divide-slate-200 text-left">
                <thead class="bg-slate-50">
                    <tr>
                        <th scope="col" class="w-11 px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="allSelected"
                                :indeterminate.prop="someSelected"
                                :disabled="isBulkProcessing"
                                aria-label="Select all users on current page"
                                class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600 disabled:cursor-not-allowed disabled:opacity-50"
                                @change="emit('toggle-select-all')"
                            />
                        </th>
                        <th
                            v-for="column in columns"
                            :key="column.key"
                            scope="col"
                            :aria-sort="
                                sort === column.key
                                    ? direction === 'asc'
                                        ? 'ascending'
                                        : 'descending'
                                    : 'none'
                            "
                            class="px-4 py-3 text-xs font-semibold tracking-wider text-slate-600 uppercase"
                        >
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                @click="emit('toggle-sort', column.key)"
                            >
                                <span>{{ column.label }}</span>
                                <ArrowUp
                                    v-if="
                                        sort === column.key &&
                                        direction === 'asc'
                                    "
                                    class="h-3.5 w-3.5 text-blue-700"
                                    aria-hidden="true"
                                />
                                <ArrowDown
                                    v-else-if="
                                        sort === column.key &&
                                        direction === 'desc'
                                    "
                                    class="h-3.5 w-3.5 text-blue-700"
                                    aria-hidden="true"
                                />
                                <ArrowUpDown
                                    v-else
                                    class="h-3.5 w-3.5 text-slate-400"
                                    aria-hidden="true"
                                />
                            </button>
                        </th>
                        <th
                            scope="col"
                            class="px-4 py-3 text-right text-xs font-semibold tracking-wider text-slate-600 uppercase"
                        >
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody
                    class="divide-y divide-slate-200 bg-white"
                    :class="isLoading ? 'opacity-60 transition-opacity' : ''"
                >
                    <tr
                        v-for="user in users.data"
                        :key="user.id"
                        class="transition-colors hover:bg-slate-50/80"
                        :class="isRowSelected(user.id) ? 'bg-blue-50/40' : ''"
                    >
                        <td class="px-4 py-3.5">
                            <input
                                type="checkbox"
                                :checked="isRowSelected(user.id)"
                                :disabled="isBulkProcessing"
                                :aria-label="`Select ${user.name}`"
                                class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600 disabled:cursor-not-allowed disabled:opacity-50"
                                @change="emit('toggle-select-row', user.id)"
                            />
                        </td>
                        <td class="px-4 py-3.5">
                            <div class="flex items-center gap-3">
                                <div
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-xs font-bold text-slate-700"
                                    aria-hidden="true"
                                >
                                    {{ getInitials(user.name) }}
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span
                                            class="truncate text-sm font-semibold text-slate-900"
                                        >
                                            {{ user.name }}
                                        </span>
                                        <span
                                            v-if="user.is_system"
                                            class="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-700"
                                        >
                                            <Shield
                                                class="h-2.5 w-2.5"
                                                aria-hidden="true"
                                            />
                                            System
                                        </span>
                                        <span
                                            v-if="user.is_self"
                                            class="inline-flex items-center rounded-md border border-blue-200 bg-blue-50 px-1.5 py-0.5 text-[10px] font-semibold text-blue-700"
                                        >
                                            You
                                        </span>
                                    </div>
                                    <p class="truncate text-xs text-slate-500">
                                        {{ user.email }}
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3.5">
                            <span
                                class="inline-flex items-center rounded-md border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-xs font-medium text-slate-700"
                            >
                                {{ user.role_label }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3.5">
                            <UserStatusBadge :is-active="user.is_active" />
                        </td>
                        <td
                            class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-600 tabular-nums"
                        >
                            {{ user.last_login_formatted ?? 'Never' }}
                        </td>
                        <td
                            class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-600 tabular-nums"
                        >
                            {{ user.created_at_formatted ?? '—' }}
                        </td>
                        <td class="whitespace-nowrap px-4 py-3.5 text-right">
                            <UserActions
                                :user="user"
                                :disabled="processingUserId === user.id"
                                @edit="emit('edit', $event)"
                                @toggle-status="emit('toggle-status', $event)"
                                @send-reset-link="
                                    emit('send-reset-link', $event)
                                "
                                @delete="emit('delete', $event)"
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Mobile Card View -->
        <div
            v-if="users.data.length > 0"
            class="divide-y divide-slate-200 md:hidden"
            :class="isLoading ? 'opacity-60 transition-opacity' : ''"
        >
            <div
                v-for="user in users.data"
                :key="user.id"
                class="space-y-3 p-4"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3 min-w-0">
                        <input
                            type="checkbox"
                            :checked="isRowSelected(user.id)"
                            :disabled="isBulkProcessing"
                            :aria-label="`Select ${user.name}`"
                            class="mt-1 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600 disabled:cursor-not-allowed disabled:opacity-50"
                            @change="emit('toggle-select-row', user.id)"
                        />
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <p class="truncate text-sm font-semibold text-slate-900">
                                    {{ user.name }}
                                </p>
                                <span
                                    v-if="user.is_system"
                                    class="inline-flex items-center rounded border border-slate-200 bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-700"
                                >
                                    System
                                </span>
                            </div>
                            <p class="truncate text-xs text-slate-500">
                                {{ user.email }}
                            </p>
                        </div>
                    </div>
                    <UserStatusBadge :is-active="user.is_active" />
                </div>

                <div class="grid grid-cols-2 gap-2 text-xs text-slate-600">
                    <div>
                        <span class="text-slate-500">Role:</span>
                        <span class="ml-1 font-medium text-slate-700">
                            {{ user.role_label }}
                        </span>
                    </div>
                    <div>
                        <span class="text-slate-500">Last login:</span>
                        <span class="ml-1 font-medium text-slate-700">
                            {{ user.last_login_formatted ?? 'Never' }}
                        </span>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-slate-100 pt-2.5">
                    <span class="text-[11px] text-slate-500">
                        Created {{ user.created_at_formatted ?? '—' }}
                    </span>
                    <UserActions
                        :user="user"
                        :disabled="processingUserId === user.id"
                        @edit="emit('edit', $event)"
                        @toggle-status="emit('toggle-status', $event)"
                        @send-reset-link="emit('send-reset-link', $event)"
                        @delete="emit('delete', $event)"
                    />
                </div>
            </div>
        </div>

        <!-- Pagination -->
        <div
            v-if="users.meta.total > 0"
            class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:flex-row"
        >
            <p class="text-xs text-slate-600 tabular-nums">
                Showing
                <span class="font-semibold text-slate-900">
                    {{ users.meta.from ?? 0 }}
                </span>
                to
                <span class="font-semibold text-slate-900">
                    {{ users.meta.to ?? 0 }}
                </span>
                of
                <span class="font-semibold text-slate-900">
                    {{ users.meta.total }}
                </span>
                results
            </p>

            <nav
                v-if="users.meta.last_page > 1"
                aria-label="Pagination"
                class="flex flex-wrap items-center gap-1"
            >
                <button
                    type="button"
                    :disabled="!users.links.prev || isLoading || isBulkProcessing"
                    aria-label="Previous page"
                    class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-medium text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('go-to-page', users.links.prev)"
                >
                    <ChevronLeft class="h-3.5 w-3.5" aria-hidden="true" />
                    <span class="hidden sm:inline">Previous</span>
                </button>

                <template
                    v-for="(link, index) in users.meta.links.slice(1, -1)"
                    :key="index"
                >
                    <button
                        v-if="link.url"
                        type="button"
                        :disabled="isLoading || isBulkProcessing"
                        :aria-current="link.active ? 'page' : undefined"
                        class="inline-flex h-8 min-w-[32px] items-center justify-center rounded-lg border px-2.5 text-xs font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-50"
                        :class="
                            link.active
                                ? 'border-blue-700 bg-blue-700 text-white'
                                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                        "
                        @click="emit('go-to-page', link.url)"
                    >
                        {{ cleanPaginationLabel(link.label) }}
                    </button>
                    <span
                        v-else
                        class="inline-flex h-8 items-center px-1.5 text-xs text-slate-500"
                    >
                        {{ cleanPaginationLabel(link.label) }}
                    </span>
                </template>

                <button
                    type="button"
                    :disabled="!users.links.next || isLoading || isBulkProcessing"
                    aria-label="Next page"
                    class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-medium text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('go-to-page', users.links.next)"
                >
                    <span class="hidden sm:inline">Next</span>
                    <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
                </button>
            </nav>
        </div>
    </div>
</template>
