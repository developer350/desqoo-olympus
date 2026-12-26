import { computed, onUnmounted, ref, watch, type Ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { confirmAction } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type {
    PaginatedUsers,
    SortDirection,
    UserBulkAction,
    UserFiltersState,
    UserRecord,
    UserSortableColumn,
} from '@/types/users';

export function useUsers(
    users: Ref<PaginatedUsers>,
    initialFilters: Ref<UserFiltersState>
) {
    const search = ref(initialFilters.value.search);
    const role = ref(initialFilters.value.role);
    const status = ref<UserFiltersState['status']>(initialFilters.value.status);
    const sort = ref<UserSortableColumn>(initialFilters.value.sort);
    const direction = ref<SortDirection>(initialFilters.value.direction);
    const perPage = ref<number>(initialFilters.value.per_page);

    const isLoading = ref(false);
    const processingUserId = ref<number | null>(null);
    const isBulkProcessing = ref(false);
    const activeBulkAction = ref<UserBulkAction | null>(null);
    const selectedIds = ref<number[]>([]);

    const isFormModalOpen = ref(false);
    const editingUser = ref<UserRecord | null>(null);

    let searchTimer: ReturnType<typeof setTimeout> | null = null;

    watch(
        initialFilters,
        (next) => {
            search.value = next.search;
            role.value = next.role;
            status.value = next.status;
            sort.value = next.sort;
            direction.value = next.direction;
            perPage.value = next.per_page;
        },
        { deep: true }
    );

    watch(
        () => users.value.data,
        (rows) => {
            const validIds = new Set(rows.map((row) => row.id));
            selectedIds.value = selectedIds.value.filter((id) =>
                validIds.has(id)
            );
        }
    );

    const allCurrentPageSelected = computed(() => {
        const rows = users.value.data;
        return (
            rows.length > 0 &&
            rows.every((row) => selectedIds.value.includes(row.id))
        );
    });

    const someCurrentPageSelected = computed(() => {
        const rows = users.value.data;
        return (
            rows.some((row) => selectedIds.value.includes(row.id)) &&
            !allCurrentPageSelected.value
        );
    });

    const hasActiveFilters = computed(
        () =>
            search.value.trim() !== '' ||
            role.value !== '' ||
            status.value !== 'all'
    );

    function buildQueryParams(page?: number): Record<string, string | number> {
        const params: Record<string, string | number> = {
            sort: sort.value,
            direction: direction.value,
            per_page: perPage.value,
        };

        const trimmedSearch = search.value.trim();
        if (trimmedSearch !== '') {
            params.search = trimmedSearch;
        }
        if (role.value !== '') {
            params.role = role.value;
        }
        if (status.value !== 'all') {
            params.status = status.value;
        }
        if (page && page > 1) {
            params.page = page;
        }

        return params;
    }

    function applyFilters(page?: number): void {
        router.get(routes.users, buildQueryParams(page), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                isLoading.value = true;
            },
            onFinish: () => {
                isLoading.value = false;
            },
        });
    }

    function onSearchInput(value: string): void {
        search.value = value;
        if (searchTimer) {
            clearTimeout(searchTimer);
        }
        searchTimer = setTimeout(() => {
            applyFilters(1);
        }, 300);
    }

    function onRoleChange(value: string): void {
        role.value = value;
        applyFilters(1);
    }

    function onStatusChange(value: UserFiltersState['status']): void {
        status.value = value;
        applyFilters(1);
    }

    function onPerPageChange(value: number): void {
        perPage.value = value;
        applyFilters(1);
    }

    function toggleSort(column: UserSortableColumn): void {
        if (sort.value === column) {
            direction.value = direction.value === 'asc' ? 'desc' : 'asc';
        } else {
            sort.value = column;
            direction.value = 'asc';
        }
        applyFilters(1);
    }

    function resetFilters(): void {
        if (searchTimer) {
            clearTimeout(searchTimer);
            searchTimer = null;
        }
        search.value = '';
        role.value = '';
        status.value = 'all';
        sort.value = 'created_at';
        direction.value = 'desc';
        applyFilters(1);
    }

    function goToPage(url: string | null): void {
        if (!url) {
            return;
        }
        router.get(
            url,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => {
                    isLoading.value = true;
                },
                onFinish: () => {
                    isLoading.value = false;
                },
            }
        );
    }

    function toggleSelectAll(): void {
        const rows = users.value.data;
        if (allCurrentPageSelected.value) {
            selectedIds.value = [];
        } else {
            selectedIds.value = rows.map((row) => row.id);
        }
    }

    function toggleRowSelection(id: number): void {
        if (selectedIds.value.includes(id)) {
            selectedIds.value = selectedIds.value.filter((item) => item !== id);
        } else {
            selectedIds.value = [...selectedIds.value, id];
        }
    }

    function clearSelection(): void {
        selectedIds.value = [];
    }

    function openCreateModal(): void {
        editingUser.value = null;
        isFormModalOpen.value = true;
    }

    function openEditModal(user: UserRecord): void {
        editingUser.value = user;
        isFormModalOpen.value = true;
    }

    function closeFormModal(): void {
        isFormModalOpen.value = false;
        editingUser.value = null;
    }

    async function handleToggleStatus(user: UserRecord): Promise<void> {
        const activating = !user.is_active;
        const confirmed = await confirmAction({
            title: activating ? 'Activate User Account' : 'Deactivate User Account',
            text: activating
                ? `Restore sign-in access for ${user.name} (${user.email})?`
                : `Deactivate ${user.name} (${user.email})? Their active sessions will be terminated immediately.`,
            confirmButtonText: activating ? 'Activate User' : 'Deactivate User',
            icon: 'warning',
            tone: activating ? 'primary' : 'warning',
        });

        if (!confirmed) {
            return;
        }

        processingUserId.value = user.id;
        router.patch(
            `${routes.users}/${user.id}`,
            { is_active: activating },
            {
                preserveScroll: true,
                onFinish: () => {
                    processingUserId.value = null;
                },
            }
        );
    }

    async function handleDeleteUser(user: UserRecord): Promise<void> {
        const confirmed = await confirmAction({
            title: 'Delete User Account',
            text: `Are you sure you want to delete ${user.name} (${user.email})? This will revoke their access immediately.`,
            confirmButtonText: 'Delete User',
            icon: 'warning',
            tone: 'danger',
        });

        if (!confirmed) {
            return;
        }

        processingUserId.value = user.id;
        router.delete(`${routes.users}/${user.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = selectedIds.value.filter(
                    (id) => id !== user.id
                );
            },
            onFinish: () => {
                processingUserId.value = null;
            },
        });
    }

    async function handleSendResetLink(user: UserRecord): Promise<void> {
        const confirmed = await confirmAction({
            title: 'Send Password Reset Link',
            text: `Send a password reset email to ${user.name} (${user.email})?`,
            confirmButtonText: 'Send Reset Link',
            icon: 'question',
            tone: 'primary',
        });

        if (!confirmed) {
            return;
        }

        processingUserId.value = user.id;
        router.post(
            `${routes.users}/${user.id}/send-reset-link`,
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    processingUserId.value = null;
                },
            }
        );
    }

    async function handleBulkAction(action: UserBulkAction): Promise<void> {
        if (selectedIds.value.length === 0 || isBulkProcessing.value) {
            return;
        }

        const count = selectedIds.value.length;
        const noun = count === 1 ? 'user' : 'users';

        const dialogConfig: Record<
            UserBulkAction,
            {
                title: string;
                text: string;
                confirmButtonText: string;
                icon: 'warning' | 'question';
                tone: 'primary' | 'warning' | 'danger';
            }
        > = {
            activate: {
                title: 'Activate Selected Users',
                text: `Restore sign-in access for ${count} selected ${noun}?`,
                confirmButtonText: `Activate ${count} ${noun}`,
                icon: 'warning',
                tone: 'primary',
            },
            deactivate: {
                title: 'Deactivate Selected Users',
                text: `Deactivate ${count} selected ${noun}? Their active sessions will be terminated immediately.`,
                confirmButtonText: `Deactivate ${count} ${noun}`,
                icon: 'warning',
                tone: 'warning',
            },
            send_reset_link: {
                title: 'Send Password Reset Links',
                text: `Send password reset emails to ${count} selected ${noun}? Only active eligible accounts will receive a link.`,
                confirmButtonText:
                    count === 1 ? 'Send Reset Link' : 'Send Reset Links',
                icon: 'question',
                tone: 'primary',
            },
            delete: {
                title: 'Delete Selected Users',
                text: `Are you sure you want to delete ${count} selected ${noun}? This will revoke their access immediately.`,
                confirmButtonText: `Delete ${count} ${noun}`,
                icon: 'warning',
                tone: 'danger',
            },
        };

        const confirmed = await confirmAction(dialogConfig[action]);
        if (!confirmed) {
            return;
        }

        isBulkProcessing.value = true;
        activeBulkAction.value = action;

        router.post(
            routes.usersBulk,
            {
                action,
                ids: [...selectedIds.value],
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    clearSelection();
                },
                onFinish: () => {
                    isBulkProcessing.value = false;
                    activeBulkAction.value = null;
                },
            }
        );
    }

    onUnmounted(() => {
        if (searchTimer) {
            clearTimeout(searchTimer);
        }
    });

    return {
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
    };
}
