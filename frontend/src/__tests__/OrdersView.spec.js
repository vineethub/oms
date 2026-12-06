import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import OrdersView from '../views/OrdersView.vue'
import { useAuthStore } from '../stores/auth'
import api from '../services/api'

vi.mock('../services/api', () => ({
  default: {
    get: vi.fn(),
  },
}))

vi.mock('vue-router', () => ({
  useRouter: () => ({
    push: vi.fn(),
  }),
}))

describe('OrdersView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.clearAllMocks()
  })

  it('renders orders returned by backend API for Admin', async () => {
    const auth = useAuthStore()
    auth.user = { id: 1, roles: [{ name: 'Admin' }] }

    api.get.mockResolvedValueOnce({
      data: {
        data: {
          data: [
            {
              id: 10,
              order_number: 'ORD-000010',
              customer: { name: 'Acme Client', email: 'acme@test.com' },
              assignee: { name: 'Staff Member' },
              order_date: '2026-12-06',
              total: '1100.00',
              priority: 'high',
              status: 'confirmed',
            },
          ],
          current_page: 1,
          last_page: 1,
          total: 1,
          from: 1,
          to: 1,
        },
      },
    })

    const wrapper = mount(OrdersView)
    await flushPromises()

    expect(wrapper.text()).toContain('ORD-000010')
    expect(wrapper.text()).toContain('Acme Client')
    expect(wrapper.text()).toContain('+ Create Order')
  })

  it('hides Create Order button for Staff and renders empty state', async () => {
    const auth = useAuthStore()
    auth.user = { id: 2, roles: [{ name: 'Staff' }] }

    api.get.mockResolvedValueOnce({
      data: {
        data: {
          data: [],
          current_page: 1,
          last_page: 1,
          total: 0,
          from: 0,
          to: 0,
        },
      },
    })

    const wrapper = mount(OrdersView)
    await flushPromises()

    expect(wrapper.text()).toContain('No orders found.')
    expect(wrapper.text()).not.toContain('+ Create Order')
  })
})

