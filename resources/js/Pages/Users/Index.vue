<script setup lang="ts">
import { computed, toRef, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    Plus,
    ShieldCheck,
    UserCheck,
    UserMinus,
    Users,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import PageHeader from '@/Components/PageHeader.vue';
import UserFilters from '@/Components/Users/UserFilters.vue';
import UserFormModal from '@/Components/Users/UserFormModal.vue';
import UserTable from '@/Components/Users/UserTable.vue';
import { useUsers } from '@/Composables/useUsers';
import AppLayout from '@/Layouts/AppLayout.vue';
import { showErrorToast, showSuccessToast, showWarningToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    PaginatedUsers,
    RoleOption,
    UserFiltersState,
    UserSummary,
} from '@/types/users';

interface Props {
    users: PaginatedUsers;
    filters: UserFiltersState;
    summary: UserSummary;
    roles: RoleOption[];
    assignableRoles: RoleOption[];
}

const props = defineProps<Props>();

const page = usePage();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Dashboard', href: routes.dashboard },
    { label: 'User Management' },
];

const canCreate = computed(
    () => page.props.auth.can?.manage_users ?? false
);

const {
    search,
    role,
    status,
    sort,
    direction,
    perPage,
    isLoading,
    processingUserId,
    isBulkProcessing,
    activeBulkAction,
    selectedIds,
    allCurrentPageSelected,
    someCurrentPageSelected,
    hasActiveFilters,
    isFormModalOpen,
    editingUser,
    onSearchInput,
    onRoleChange,
    onStatusChange,
    onPerPageChange,
    toggleSort,
    resetFilters,
    goToPage,
    toggleSelectAll,
    toggleRowSelection,
    clearSelection,
    openCreateModal,
    openEditModal,
    closeFormModal,
    handleToggleStatus,
    handleDeleteUser,
    handleSendResetLink,
    handleBulkAction,
} = useUsers(toRef(props, 'users'), toRef(props, 'filters'));

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) {
            showSuccessToast(flash.success);
        } else if (flash?.warning) {
            showWarningToast(flash.warning);
        } else if (flash?.error) {
            showErrorToast(flash.error);
        }
    },
    { deep: true, immediate: true }
);
</script>

<template>
    <AppLayout title="User Management" :breadcrumbs="breadcrumbs">
        <PageHeader
            title="User Management"
            subtitle="Manage Desqoo Olympus user accounts, role permissions, and access status."
            badge="Configuration"
        >
            <template #actions>
                <button
                    v-if="canCreate"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-blue-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1"
                    @click="openCreateModal"
                >
                    <Plus class="h-4 w-4" aria-hidden="true" />
                    <span>Add User</span>
                </button>
            </template>
        </PageHeader>

        <div class="space-y-6">
            <!-- Summary Cards -->
            <section
                aria-label="User summary metrics"
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
            >
                <DashboardStatCard
                    label="Total Users"
                    :value="summary.total"
                    accent="blue"
                >
                    <template #icon>
                        <Users class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>

                <DashboardStatCard
                    label="Active Accounts"
                    :value="summary.active"
                    accent="emerald"
                >
                    <template #icon>
                        <UserCheck class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>

                <DashboardStatCard
                    label="Inactive Accounts"
                    :value="summary.inactive"
                    accent="rose"
                >
                    <template #icon>
                        <UserMinus class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>

                <DashboardStatCard
                    label="Administrators"
                    :value="summary.admins"
                    accent="indigo"
                >
                    <template #icon>
                        <ShieldCheck class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
            </section>

            <!-- Filters -->
            <UserFilters
                :search="search"
                :role="role"
                :status="status"
                :per-page="perPage"
                :roles="roles"
                :has-active-filters="hasActiveFilters"
                @update:search="onSearchInput"
                @update:role="onRoleChange"
                @update:status="onStatusChange"
                @update:per-page="onPerPageChange"
                @reset="resetFilters"
            />

            <!-- Users Table -->
            <UserTable
                :users="users"
                :sort="sort"
                :direction="direction"
                :is-loading="isLoading"
                :processing-user-id="processingUserId"
                :is-bulk-processing="isBulkProcessing"
                :active-bulk-action="activeBulkAction"
                :selected-ids="selectedIds"
                :all-selected="allCurrentPageSelected"
                :some-selected="someCurrentPageSelected"
                :has-active-filters="hasActiveFilters"
                @toggle-sort="toggleSort"
                @toggle-select-all="toggleSelectAll"
                @toggle-select-row="toggleRowSelection"
                @clear-selection="clearSelection"
                @bulk-action="handleBulkAction"
                @go-to-page="goToPage"
                @reset-filters="resetFilters"
                @edit="openEditModal"
                @toggle-status="handleToggleStatus"
                @send-reset-link="handleSendResetLink"
                @delete="handleDeleteUser"
            />
        </div>

        <!-- Add / Edit Modal -->
        <UserFormModal
            :open="isFormModalOpen"
            :user="editingUser"
            :assignable-roles="assignableRoles"
            @close="closeFormModal"
        />
    </AppLayout>
</template>
