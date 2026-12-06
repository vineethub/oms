import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const routes = [
  {
    path: '/login',
    name: 'Login',
    component: () => import('../views/LoginView.vue'),
  },
  {
    path: '/',
    component: () => import('../layouts/AppLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        redirect: '/dashboard',
      },
      {
        path: 'dashboard',
        name: 'Dashboard',
        component: () => import('../views/DashboardView.vue'),
      },
      {
        path: 'orders/create',
        name: 'CreateOrder',
        component: () => import('../views/OrderCreateView.vue'),
      },
      {
        path: 'orders',
        name: 'Orders',
        component: () => import('../views/OrdersView.vue'),
      },
      {
        path: 'orders/:id',
        name: 'OrderDetails',
        component: () => import('../views/OrderDetailsView.vue'),
      },
      {
        path: 'orders/:id/edit',
        name: 'EditOrder',
        component: () => import('../views/EditOrderView.vue'),
      },
      {
        path: 'customers',
        name: 'Customers',
        component: () => import('../views/CustomersView.vue'),
      },
      {
        path: 'products',
        name: 'Products',
        component: () => import('../views/ProductsView.vue'),
      },
      {
        path: 'inventory',
        name: 'Inventory',
        component: () => import('../views/InventoryView.vue'),
      },
      {
        path: 'users',
        name: 'Users',
        component: () => import('../views/UsersView.vue'),
      },
      {
        path: 'reports',
        name: 'Reports',
        component: () => import('../views/ReportsView.vue'),
      },
      {
        path: 'audit-logs',
        name: 'AuditLogs',
        component: () => import('../views/AuditLogsView.vue'),
      },
      {
        path: 'platform/organizations',
        name: 'PlatformOrganizations',
        component: () => import('../views/PlatformOrganizationsView.vue'),
        meta: { requiresPlatformAdmin: true },
      },
    ],
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

router.beforeEach(async (to) => {
  const authStore = useAuthStore()

  if (authStore.token && !authStore.user) {
    try {
      await authStore.fetchUser()
    } catch {
      authStore.clearAuth()
    }
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return '/login'
  }

  if (!authStore.isAuthenticated) {
    return
  }

  const isPlatformAdmin = authStore.user?.is_platform_admin === true ||
    authStore.user?.is_platform_admin === 1

  if (to.meta.requiresPlatformAdmin && !isPlatformAdmin) {
    return '/dashboard'
  }

  if (isPlatformAdmin && to.path !== '/platform/organizations') {
    return '/platform/organizations'
  }

  if (to.path === '/login') {
    return isPlatformAdmin ? '/platform/organizations' : '/dashboard'
  }
})

export default router

