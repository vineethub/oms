<script setup>
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'

const route = useRoute()
const router = useRouter()

const authStore = useAuthStore()

const canAssignOrders = () => {
  const roles = authStore.user?.roles ?? []

  return roles.some((role) =>
    ['Admin', 'Manager'].includes(
      typeof role === 'string' ? role : role.name
    )
  )
}

const order = ref(null)
const activities = ref([])
const loading = ref(true)
const errorMessage = ref('')
const selectedStatus = ref('')
const statusLoading = ref(false)
const statusMessage = ref('')
const statusError = ref('')

const employees = ref([])
const selectedEmployee = ref('')
const assignLoading = ref(false)
const assignMessage = ref('')
const assignError = ref('')

const deleteLoading = ref(false)
const deleteError = ref('')
const showDeleteConfirmation = ref(false)

const statusTransitions = {
  draft: ['pending', 'cancelled'],
  pending: ['confirmed', 'cancelled'],
  confirmed: ['processing', 'cancelled'],
  processing: ['ready'],
  ready: ['completed'],
  completed: [],
  cancelled: [],
}

const availableStatuses = () => {
  return statusTransitions[order.value?.status] || []
}

async function loadOrder() {
  loading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get(`/organization/orders/${route.params.id}`)
    order.value = response.data.data
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load order details.'
  } finally {
    loading.value = false
  }
}

async function loadActivities() {
  try {
    const response = await api.get(
      `/organization/orders/${route.params.id}/activities`
    )

    activities.value = response.data.data.data ?? []
  } catch (error) {
    console.error('Unable to load order activities:', error)
  }
}

async function loadEmployees() {
  try {
    const response = await api.get('/organization/users')

    const paginator = response.data.data

    employees.value = (paginator.data ?? []).filter(
      (user) => user.is_active
    )
  } catch (error) {
    console.error('Unable to load employees:', error)
  }
}

async function updateOrderStatus() {
  if (!selectedStatus.value) return

  statusLoading.value = true
  statusMessage.value = ''
  statusError.value = ''

  try {
    await api.patch(`/organization/orders/${route.params.id}/status`, {
      status: selectedStatus.value,
      version: order.value.version,
    })

    statusMessage.value = 'Order status updated successfully.'
    selectedStatus.value = ''

    await loadOrder()
    await loadActivities()
  } catch (error) {
    statusError.value =
      error.response?.data?.message || 'Unable to update order status.'

    // Refresh in case another user updated the order.
    await loadOrder()
  } finally {
    statusLoading.value = false
  }
}

async function assignOrder() {
  if (!selectedEmployee.value) return

  assignLoading.value = true
  assignMessage.value = ''
  assignError.value = ''

  try {
    await api.patch(`/organization/orders/${route.params.id}/assign`, {
      assigned_to: selectedEmployee.value,
      version: order.value.version,
    })

    assignMessage.value = 'Order assigned successfully.'
    selectedEmployee.value = ''

    await loadOrder()
    await loadActivities()
  } catch (error) {
    assignError.value =
      error.response?.data?.message || 'Unable to assign order.'

    await loadOrder()
  } finally {
    assignLoading.value = false
  }
}

async function deleteOrder() {
  deleteLoading.value = true
  deleteError.value = ''

  try {
    await api.delete(`/organization/orders/${route.params.id}`)

    router.push('/orders')
  } catch (error) {
    deleteError.value =
      error.response?.data?.message || 'Unable to delete order.'

    showDeleteConfirmation.value = false
  } finally {
    deleteLoading.value = false
  }
}

function formatCurrency(value) {
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
  }).format(Number(value || 0))
}

function formatDate(value) {
  if (!value) return '—'

  return new Date(value).toLocaleDateString('en-IN', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  })
}

function formatDateTime(value) {
  if (!value) return '—'

  return new Date(value).toLocaleString('en-IN', {
    dateStyle: 'medium',
    timeStyle: 'short',
  })
}

function formatLabel(value) {
  if (!value) return '—'

  return value.charAt(0).toUpperCase() + value.slice(1)
}

onMounted(async () => {
  await loadOrder()

  if (order.value) {
    await Promise.all([
      loadActivities(),
      loadEmployees(),
    ])
  }
})
</script>

<template>
  <div class="space-y-6">

    <div class="flex items-center gap-3">
      <button
        @click="router.push('/orders')"
        class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50"
      >
        ← Back to Orders
      </button>
      <button
        v-if="['draft', 'pending'].includes(order?.status)"
        @click="router.push(`/orders/${order.id}/edit`)"
        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700"
        >
        Edit Order
        </button>

        <button
        v-if="['draft', 'cancelled'].includes(order?.status)"
        @click="showDeleteConfirmation = true"
        class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700"
        >
        Delete Order
        </button>
        

      <div>
        <h1 class="text-2xl font-bold text-gray-900">Order Details</h1>
        <p class="text-sm text-gray-500">
          View order information and activity.
        </p>
      </div>
    </div>

    <div
      v-if="loading"
      class="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-500"
    >
      Loading order details...
    </div>

    <div
      v-else-if="errorMessage"
      class="rounded-xl border border-red-200 bg-red-50 p-6 text-red-700"
    >
      {{ errorMessage }}
    </div>

    <template v-else-if="order">

        <div
            v-if="showDeleteConfirmation"
            class="rounded-xl border border-red-200 bg-red-50 p-5"
            >
            <h3 class="text-lg font-semibold text-red-800">
                Delete this order?
            </h3>

            <p class="mt-2 text-sm text-red-700">
                Are you sure you want to delete order
                <strong>{{ order.order_number }}</strong>?
                This action cannot be undone.
            </p>

            <p v-if="deleteError" class="mt-3 text-sm text-red-700">
                {{ deleteError }}
            </p>

            <div class="mt-4 flex gap-3">
                <button
                @click="deleteOrder"
                :disabled="deleteLoading"
                class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50"
                >
                {{ deleteLoading ? 'Deleting...' : 'Yes, Delete Order' }}
                </button>

                <button
                @click="showDeleteConfirmation = false"
                :disabled="deleteLoading"
                class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-white"
                >
                Cancel
                </button>
            </div>
            </div>

        <div class="rounded-xl border border-gray-200 bg-white p-6">
            <h3 class="text-lg font-semibold text-gray-900">
                Update Order Status
            </h3>

            <div class="mt-4 flex flex-wrap items-end gap-3">
                <div class="w-full sm:w-64">
                <label class="mb-2 block text-sm font-medium text-gray-700">
                    New Status
                </label>

                <select
                    v-model="selectedStatus"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                >
                    <option value="">Select status</option>

                    <option
                    v-for="status in availableStatuses()"
                    :key="status"
                    :value="status"
                    >
                    {{ formatLabel(status) }}
                    </option>
                </select>
                </div>

                <button
                @click="updateOrderStatus"
                :disabled="!selectedStatus || statusLoading"
                class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                >
                {{ statusLoading ? 'Updating...' : 'Update Status' }}
                </button>
            </div>

            <p v-if="statusMessage" class="mt-3 text-sm text-green-600">
                {{ statusMessage }}
            </p>

            <p v-if="statusError" class="mt-3 text-sm text-red-600">
                {{ statusError }}
            </p>
       </div>

      <div class="rounded-xl border border-gray-200 bg-white p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div>
            <p class="text-sm text-gray-500">Order Number</p>
            <h2 class="text-2xl font-bold text-gray-900">
              {{ order.order_number }}
            </h2>
          </div>

          <div class="flex gap-2">
            <span class="rounded-full bg-blue-50 px-3 py-1 text-sm font-medium text-blue-700">
              {{ formatLabel(order.status) }}
            </span>

            <span class="rounded-full bg-purple-50 px-3 py-1 text-sm font-medium text-purple-700">
              {{ formatLabel(order.priority) }}
            </span>
          </div>
        </div>

        <div class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <p class="text-sm text-gray-500">Order Date</p>
            <p class="mt-1 font-medium text-gray-900">
              {{ formatDate(order.order_date) }}
            </p>
          </div>

          <div>
            <p class="text-sm text-gray-500">Created By</p>
            <p class="mt-1 font-medium text-gray-900">
              {{ order.creator?.name || '—' }}
            </p>
          </div>

          <div>
            <p class="text-sm text-gray-500">Assigned To</p>
            <p class="mt-1 font-medium text-gray-900">
              {{ order.assignee?.name || 'Not assigned' }}
            </p>
          </div>

          <div>
            <p class="text-sm text-gray-500">Last Updated</p>
            <p class="mt-1 font-medium text-gray-900">
              {{ formatDateTime(order.updated_at) }}
            </p>
          </div>
        </div>
      </div>

      <div
       v-if="canAssignOrders() && !['completed', 'cancelled'].includes(order.status)"
        class="rounded-xl border border-gray-200 bg-white p-6"
                >
        <h3 class="text-lg font-semibold text-gray-900">
            Assign Order
        </h3>

        <div class="mt-4 flex flex-wrap items-end gap-3">
            <div class="w-full sm:w-64">
            <label class="mb-2 block text-sm font-medium text-gray-700">
                Select Employee
            </label>

            <select
                v-model="selectedEmployee"
                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
            >
                <option value="">Select employee</option>

                <option
                v-for="employee in employees"
                :key="employee.id"
                :value="employee.id"
                >
                {{ employee.name }} ({{ employee.email }})
                </option>
            </select>
            </div>

            <button
            @click="assignOrder"
            :disabled="!selectedEmployee || assignLoading"
            class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
            >
            {{ assignLoading ? 'Assigning...' : 'Assign Order' }}
            </button>
        </div>

        <p v-if="assignMessage" class="mt-3 text-sm text-green-600">
            {{ assignMessage }}
        </p>

        <p v-if="assignError" class="mt-3 text-sm text-red-600">
            {{ assignError }}
        </p>
        </div>

      <div class="rounded-xl border border-gray-200 bg-white p-6">
        <h3 class="text-lg font-semibold text-gray-900">Customer Information</h3>

        <div class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-3">
          <div>
            <p class="text-sm text-gray-500">Name</p>
            <p class="mt-1 font-medium">{{ order.customer?.name || '—' }}</p>
          </div>

          <div>
            <p class="text-sm text-gray-500">Email</p>
            <p class="mt-1 font-medium">{{ order.customer?.email || '—' }}</p>
          </div>

          <div>
            <p class="text-sm text-gray-500">Phone</p>
            <p class="mt-1 font-medium">{{ order.customer?.phone || '—' }}</p>
          </div>
        </div>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-6">
        <h3 class="text-lg font-semibold text-gray-900">Order Items</h3>

        <div class="mt-4 overflow-x-auto">
          <table class="w-full min-w-[600px] text-left text-sm">
            <thead class="border-b border-gray-200 text-gray-500">
              <tr>
                <th class="py-3 pr-4">Product</th>
                <th class="py-3 px-4">SKU</th>
                <th class="py-3 px-4 text-right">Unit Price</th>
                <th class="py-3 px-4 text-right">Quantity</th>
                <th class="py-3 pl-4 text-right">Total</th>
              </tr>
            </thead>

            <tbody class="divide-y divide-gray-100">
              <tr v-for="item in order.items" :key="item.id">
                <td class="py-3 pr-4 font-medium text-gray-900">
                  {{ item.product_name }}
                </td>
                <td class="py-3 px-4 text-gray-500">
                  {{ item.product_sku || '—' }}
                </td>
                <td class="py-3 px-4 text-right">
                  {{ formatCurrency(item.unit_price) }}
                </td>
                <td class="py-3 px-4 text-right">
                  {{ item.quantity }}
                </td>
                <td class="py-3 pl-4 text-right font-medium">
                  {{ formatCurrency(item.line_total) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="mt-6 ml-auto max-w-sm space-y-3 text-sm">
          <div class="flex justify-between">
            <span class="text-gray-500">Subtotal</span>
            <span>{{ formatCurrency(order.subtotal) }}</span>
          </div>

          <div class="flex justify-between">
            <span class="text-gray-500">Discount</span>
            <span>- {{ formatCurrency(order.discount) }}</span>
          </div>

          <div class="flex justify-between">
            <span class="text-gray-500">Tax ({{ order.tax_rate }}%)</span>
            <span>{{ formatCurrency(order.tax) }}</span>
          </div>

          <div class="flex justify-between border-t border-gray-200 pt-3 text-base font-bold">
            <span>Total</span>
            <span>{{ formatCurrency(order.total) }}</span>
          </div>
        </div>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-6">
        <h3 class="text-lg font-semibold text-gray-900">Activity History</h3>

        <div v-if="activities.length" class="mt-5 space-y-5">
          <div
            v-for="activity in activities"
            :key="activity.id"
            class="flex gap-4"
          >
            <div class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full bg-blue-500"></div>

            <div>
              <p class="font-medium text-gray-900">
                {{ activity.description }}
              </p>

              <p class="mt-1 text-sm text-gray-500">
                {{ activity.user?.name || 'System' }}
                ·
                {{ formatDateTime(activity.created_at) }}
              </p>
            </div>
          </div>
        </div>

        <p v-else class="mt-4 text-sm text-gray-500">
          No activity history available.
        </p>
      </div>

    </template>
  </div>
</template>
