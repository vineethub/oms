import { describe, it, expect, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useAuthStore } from '../stores/auth'
import { usePermissions } from '../composables/usePermissions'

describe('usePermissions', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('grants full permissions to Admin', () => {
    const auth = useAuthStore()
    auth.user = { id: 1, roles: [{ name: 'Admin' }], is_platform_admin: false }

    const perms = usePermissions()
    expect(perms.isAdmin.value).toBe(true)
    expect(perms.canManageOrders.value).toBe(true)
    expect(perms.canViewAuditLogs.value).toBe(true)
    expect(perms.isStaffOnly.value).toBe(false)
  })

  it('restricts Staff-only users from management and audit logs', () => {
    const auth = useAuthStore()
    auth.user = { id: 2, roles: [{ name: 'Staff' }], is_platform_admin: false }

    const perms = usePermissions()
    expect(perms.isStaffOnly.value).toBe(true)
    expect(perms.canManageOrders.value).toBe(false)
    expect(perms.canManageCatalog.value).toBe(false)
    expect(perms.canViewAuditLogs.value).toBe(false)
  })
})

