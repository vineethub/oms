<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import api from '../services/api'
import BaseButton from '../components/ui/BaseButton.vue'
import StatusBadge from '../components/ui/StatusBadge.vue'
import SkeletonLoader from '../components/ui/SkeletonLoader.vue'
import ErrorState from '../components/ui/ErrorState.vue'
import EmptyState from '../components/ui/EmptyState.vue'

const router = useRouter()

const loading = ref(true)
const errorMessage = ref('')
const dashboardData = ref(null)
const selectedPeriod = ref('month')

const periods = [
  { value: 'day', label: 'Daily' },
  { value: 'week', label: 'Weekly' },
  { value: 'month', label: 'Monthly' },
]

function formatCurrency(value) {
  return `₹${Number(value ?? 0).toLocaleString('en-IN', {
    maximumFractionDigits: 2,
  })}`
}

const stats = computed(() => {
  const data = dashboardData.value

  return [
    {
      title: 'Total Orders',
      value: data?.orders?.total ?? 0,
      change: 'All orders',
      color: 'text-blue-600',
    },
    {
      title: 'Total Revenue',
      value: formatCurrency(data?.revenue?.total ?? 0),
      change: 'Completed orders',
      color: 'text-emerald-600',
    },
    {
      title: 'Avg Order Value',
      value: formatCurrency(data?.revenue?.average_order_value ?? 0),
      change: 'Per completed order',
      color: 'text-indigo-600',
    },
    {
      title: 'Total Customers',
      value: data?.customers?.total ?? 0,
      change: 'Registered',
      color: 'text-emerald-600',
    },
    {
      title: 'Total Products',
      value: data?.products?.total ?? 0,
      change: 'Catalog items',
      color: 'text-purple-600',
    },
    {
      title: 'Low Stock Products',
      value: data?.products?.low_stock ?? 0,
      change: 'Stock ≤ 5',
      color: 'text-red-600',
    },
  ]
})

const orderStatuses = computed(() => {
  const orders = dashboardData.value?.orders ?? {}
  const total = Math.max(orders.total ?? 0, 1)

  const items = [
    { label: 'Draft', count: orders.draft ?? 0, color: 'bg-slate-400' },
    { label: 'Pending', count: orders.pending ?? 0, color: 'bg-amber-500' },
    { label: 'Confirmed', count: orders.confirmed ?? 0, color: 'bg-blue-500' },
    { label: 'Processing', count: orders.processing ?? 0, color: 'bg-indigo-500' },
    { label: 'Ready', count: orders.ready ?? 0, color: 'bg-purple-500' },
    { label: 'Completed', count: orders.completed ?? 0, color: 'bg-emerald-500' },
    { label: 'Cancelled', count: orders.cancelled ?? 0, color: 'bg-red-500' },
  ]

  return items.map((item) => ({
    ...item,
    percent: Math.round((item.count / total) * 100),
  }))
})

const trendPoints = computed(() => dashboardData.value?.revenue_trend?.points ?? [])

const maxTrendRevenue = computed(() => {
  const values = trendPoints.value.map((p) => Number(p.revenue || 0))
  return Math.max(...values, 1)
})

const recentOrders = computed(() => dashboardData.value?.recent_orders ?? [])

async function fetchDashboard(period = selectedPeriod.value) {
  loading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get('/organization/dashboard', {
      params: { period },
    })

    dashboardData.value = response.data.data ?? response.data
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load dashboard data.'
  } finally {
    loading.value = false
  }
}

function changePeriod(period) {
  if (selectedPeriod.value === period) return
  selectedPeriod.value = period
  fetchDashboard(period)
}

onMounted(() => fetchDashboard())
</script>

<template>
  <div class="space-y-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Dashboard</h1>
        <p class="mt-1 text-sm text-slate-500">
          Real-time overview of orders, revenue trends, and inventory health.
        </p>
      </div>

      <BaseButton @click="router.push('/orders/create')">
        + Create Order
      </BaseButton>
    </div>

    <SkeletonLoader v-if="loading" variant="cards" :rows="6" />

    <ErrorState
      v-else-if="errorMessage"
      :message="errorMessage"
      @retry="fetchDashboard()"
    />

    <template v-else>
      <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
        <div
          v-for="stat in stats"
          :key="stat.title"
          class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs"
        >
          <p class="text-sm font-medium text-slate-500">{{ stat.title }}</p>
          <div class="mt-3 flex items-end justify-between gap-2">
            <p class="text-3xl font-bold text-slate-900">{{ stat.value }}</p>
            <span :class="['text-xs font-semibold', stat.color]">
              {{ stat.change }}
            </span>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Revenue trend visualization -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
          <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 class="text-lg font-bold text-slate-900">Revenue Trend</h2>
              <p class="mt-1 text-sm text-slate-500">Completed order revenue over time</p>
            </div>
            <div class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-1">
              <button
                v-for="p in periods"
                :key="p.value"
                type="button"
                :class="[
                  'rounded-md px-3 py-1 text-xs font-medium transition',
                  selectedPeriod === p.value
                    ? 'bg-white text-blue-600 shadow-xs'
                    : 'text-slate-600 hover:text-slate-900',
                ]"
                @click="changePeriod(p.value)"
              >
                {{ p.label }}
              </button>
            </div>
          </div>

          <EmptyState
            v-if="trendPoints.length === 0"
            title="No completed revenue yet"
            description="Complete orders to see revenue trends here."
          />

          <div v-else class="space-y-3">
            <div class="flex h-48 items-end gap-2 border-b border-slate-200 pb-2">
              <div
                v-for="point in trendPoints"
                :key="point.label"
                class="group flex flex-1 flex-col items-center justify-end h-full"
              >
                <div class="mb-1 hidden rounded bg-slate-800 px-1.5 py-0.5 text-[10px] text-white group-hover:block">
                  {{ formatCurrency(point.revenue) }}
                </div>
                <div
                  class="w-full max-w-10 rounded-t-md bg-blue-500 transition-all group-hover:bg-blue-600"
                  :style="{
                    height: `${Math.max(4, Math.round((Number(point.revenue || 0) / maxTrendRevenue) * 100))}%`,
                  }"
                  :title="`${point.label}: ${formatCurrency(point.revenue)} (${point.orders} orders)`"
                />
              </div>
            </div>
            <div class="flex gap-2">
              <span
                v-for="point in trendPoints"
                :key="point.label"
                class="flex-1 truncate text-center text-[11px] text-slate-500"
              >
                {{ point.label }}
              </span>
            </div>
          </div>
        </section>

        <!-- Order Status Distribution -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
          <div class="mb-6">
            <h2 class="text-lg font-bold text-slate-900">Order Status Distribution</h2>
            <p class="mt-1 text-sm text-slate-500">Breakdown across order lifecycle stages</p>
          </div>

          <div class="space-y-3.5">
            <div v-for="status in orderStatuses" :key="status.label">
              <div class="mb-1 flex items-center justify-between text-xs">
                <span class="font-medium text-slate-700">{{ status.label }}</span>
                <span class="text-slate-500">{{ status.count }} ({{ status.percent }}%)</span>
              </div>
              <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                <div
                  :class="['h-full rounded-full transition-all', status.color]"
                  :style="{ width: `${status.percent}%` }"
                />
              </div>
            </div>
          </div>
        </section>
      </div>

      <!-- Recent orders -->
      <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-6">
          <div>
            <h2 class="text-lg font-bold text-slate-900">Recent Orders</h2>
            <p class="mt-1 text-sm text-slate-500">Latest orders from your organization</p>
          </div>

          <button
            type="button"
            class="text-sm font-semibold text-blue-600 hover:text-blue-700"
            @click="router.push('/orders')"
          >
            View all orders →
          </button>
        </div>

        <EmptyState
          v-if="recentOrders.length === 0"
          title="No recent orders available."
          description="Create your first order to see activity here."
        />

        <div v-else class="overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
              <tr>
                <th class="px-6 py-4 font-semibold">Order ID</th>
                <th class="px-6 py-4 font-semibold">Customer</th>
                <th class="px-6 py-4 font-semibold">Date</th>
                <th class="px-6 py-4 font-semibold">Amount</th>
                <th class="px-6 py-4 font-semibold">Status</th>
              </tr>
            </thead>

            <tbody class="divide-y divide-slate-100">
              <tr
                v-for="order in recentOrders"
                :key="order.number"
                class="cursor-pointer hover:bg-slate-50"
                @click="order.id && router.push(`/orders/${order.id}`)"
              >
                <td class="whitespace-nowrap px-6 py-4 font-semibold text-blue-700">
                  {{ order.number }}
                </td>
                <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                  {{ order.customer }}
                </td>
                <td class="whitespace-nowrap px-6 py-4 text-slate-500">
                  {{ order.date }}
                </td>
                <td class="whitespace-nowrap px-6 py-4 font-medium text-slate-800">
                  {{ formatCurrency(order.amount) }}
                </td>
                <td class="whitespace-nowrap px-6 py-4">
                  <StatusBadge :value="order.status" />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>
