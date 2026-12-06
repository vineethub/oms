<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '../services/api'

const loading = ref(true)
const errorMessage = ref('')
const dashboardData = ref(null)

const stats = computed(() => {
  const data = dashboardData.value

  return [
    {
      title: 'Total Orders',
      value: data?.orders?.total ?? 0,
      change: 'All orders',
      color: 'blue',
    },
    {
      title: 'Total Customers',
      value: data?.customers?.total ?? 0,
      change: 'Registered',
      color: 'green',
    },
    {
      title: 'Total Products',
      value: data?.products?.total ?? 0,
      change: 'Available',
      color: 'purple',
    },
    {
      title: 'Low Stock Products',
      value: data?.products?.low_stock ?? 0,
      change: 'Needs attention',
      color: 'red',
    },
    {
      title: 'Total Revenue',
      value: `₹${Number(data?.revenue?.total ?? 0).toLocaleString('en-IN', {
        maximumFractionDigits: 0,
      })}`,
      change: 'Completed orders',
      color: 'green', 
    },
  ]
})

const orderStatuses = computed(() => {
  const orders = dashboardData.value?.orders ?? {}

  return [
    { label: 'Pending', count: orders.pending ?? 0, color: 'bg-yellow-500' },
    { label: 'Confirmed', count: orders.confirmed ?? 0, color: 'bg-blue-500' },
    { label: 'Processing', count: orders.processing ?? 0, color: 'bg-purple-500' },
    { label: 'Ready', count: orders.ready ?? 0, color: 'bg-indigo-500' },
    { label: 'Completed', count: orders.completed ?? 0, color: 'bg-green-500' },
    { label: 'Cancelled', count: orders.cancelled ?? 0, color: 'bg-red-500' },
  ]
})

const recentOrders = computed(() => {
  return dashboardData.value?.recent_orders ?? []
})

const statusClasses = {
  Pending: 'bg-yellow-100 text-yellow-700',
  Confirmed: 'bg-blue-100 text-blue-700',
  Processing: 'bg-purple-100 text-purple-700',
  Ready: 'bg-indigo-100 text-indigo-700',
  Completed: 'bg-green-100 text-green-700',
  Cancelled: 'bg-red-100 text-red-700',
}

async function fetchDashboard() {
  loading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get('/organization/dashboard')

    dashboardData.value = response.data.data ?? response.data
  } catch (error) {
    console.error('Dashboard API error:', error)

    errorMessage.value =
      error.response?.data?.message ||
      'Unable to load dashboard data.'
  } finally {
    loading.value = false
  }
}

onMounted(fetchDashboard)
</script>

<template>
    <div class="space-y-8">
      <!-- Page heading -->
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-slate-900">Dashboard</h1>
          <p class="mt-1 text-sm text-slate-500">
            Here's what's happening with your business today.
          </p>
        </div>
  
        <button
        @click="$router.push('/orders/create')"
        class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-blue-700"
        >
        + Create Order
        </button>
      </div>
  
      <!-- Loading state -->
      <div
        v-if="loading"
        class="rounded-xl border border-slate-200 bg-white p-8 text-center shadow-sm"
      >
        <p class="text-sm text-slate-500">Loading dashboard data...</p>
      </div>
  
      <!-- Error state -->
      <div
        v-else-if="errorMessage"
        class="rounded-xl border border-red-200 bg-red-50 p-5"
      >
        <p class="text-sm font-medium text-red-700">
          {{ errorMessage }}
        </p>
  
        <button
          @click="fetchDashboard"
          class="mt-3 text-sm font-semibold text-red-700 underline"
        >
          Try again
        </button>
      </div>
  
      <template v-else>
        <!-- Statistics -->
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-5">
          <div
            v-for="stat in stats"
            :key="stat.title"
            class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
          >
            <p class="text-sm font-medium text-slate-500">
              {{ stat.title }}
            </p>
  
            <div class="mt-3 flex items-end justify-between gap-2">
              <p class="text-3xl font-bold text-slate-900">
                {{ stat.value }}
              </p>
  
              <span
                :class="{
                  'text-green-600': stat.color === 'green',
                  'text-red-600': stat.color === 'red',
                  'text-blue-600': stat.color === 'blue',
                  'text-purple-600': stat.color === 'purple',
                }"
                class="text-xs font-semibold"
              >
                {{ stat.change }}
              </span>
            </div>
          </div>
        </div>
  
        <!-- Order overview -->
        <section
          class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
        >
          <div class="mb-6">
            <h2 class="text-lg font-bold text-slate-900">
              Order Overview
            </h2>
            <p class="mt-1 text-sm text-slate-500">
              Current order status breakdown
            </p>
          </div>
  
          <div class="grid grid-cols-2 gap-5 sm:grid-cols-3 lg:grid-cols-6">
            <div
              v-for="status in orderStatuses"
              :key="status.label"
              class="rounded-lg bg-slate-50 p-4"
            >
              <div class="flex items-center gap-2">
                <span
                  :class="status.color"
                  class="h-2.5 w-2.5 rounded-full"
                ></span>
  
                <span class="text-xs text-slate-500">
                  {{ status.label }}
                </span>
              </div>
  
              <p class="mt-3 text-2xl font-bold text-slate-900">
                {{ status.count }}
              </p>
            </div>
          </div>
        </section>
  
        <!-- Recent orders -->
        <section
          class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
        >
          <div
            class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-6"
          >
            <div>
              <h2 class="text-lg font-bold text-slate-900">
                Recent Orders
              </h2>
              <p class="mt-1 text-sm text-slate-500">
                Latest orders from your organization
              </p>
            </div>
  
            <button
              class="text-sm font-semibold text-blue-600 hover:text-blue-700"
            >
              View all orders →
            </button>
          </div>
  
          <div class="overflow-x-auto">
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
                  class="hover:bg-slate-50"
                >
                  <td
                    class="whitespace-nowrap px-6 py-4 font-semibold text-slate-800"
                  >
                    {{ order.number }}
                  </td>
  
                  <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                    {{ order.customer }}
                  </td>
  
                  <td class="whitespace-nowrap px-6 py-4 text-slate-500">
                    {{ order.date }}
                  </td>
  
                  <td
                    class="whitespace-nowrap px-6 py-4 font-medium text-slate-800"
                  >
                    {{ order.amount }}
                  </td>
  
                  <td class="whitespace-nowrap px-6 py-4">
                    <span
                      :class="statusClasses[order.status] || 'bg-slate-100 text-slate-700'"
                      class="rounded-full px-3 py-1 text-xs font-semibold"
                    >
                      {{ order.status }}
                    </span>
                  </td>
                </tr>
  
                <!-- Empty state -->
                <tr v-if="recentOrders.length === 0">
                  <td
                    colspan="5"
                    class="px-6 py-10 text-center text-slate-500"
                  >
                    No recent orders available.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </template>
    </div>
  </template>
  
