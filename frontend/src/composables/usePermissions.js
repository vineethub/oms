import { computed } from 'vue'
import { useAuthStore } from '../stores/auth'

export function usePermissions() {
  const authStore = useAuthStore()

  const roleNames = computed(() =>
    (authStore.user?.roles ?? []).map((role) =>
      typeof role === 'string' ? role : role.name
    )
  )

  const hasRole = (roles) => {
    const list = Array.isArray(roles) ? roles : [roles]
    return list.some((role) => roleNames.value.includes(role))
  }

  const isPlatformAdmin = computed(
    () =>
      authStore.user?.is_platform_admin === true ||
      authStore.user?.is_platform_admin === 1
  )

  const isAdmin = computed(() => hasRole('Admin'))
  const isManager = computed(() => hasRole('Manager'))
  const isStaffOnly = computed(() => hasRole('Staff') && !hasRole(['Admin', 'Manager']))
  const canManageOrders = computed(() => hasRole(['Admin', 'Manager']))
  const canManageCatalog = computed(() => hasRole(['Admin', 'Manager']))
  const canManageUsers = computed(() => hasRole(['Admin', 'Manager']))
  const canViewReports = computed(() => hasRole(['Admin', 'Manager']))
  const canViewAuditLogs = computed(() => isAdmin.value)

  return {
    roleNames,
    hasRole,
    isPlatformAdmin,
    isAdmin,
    isManager,
    isStaffOnly,
    canManageOrders,
    canManageCatalog,
    canManageUsers,
    canViewReports,
    canViewAuditLogs,
  }
}

