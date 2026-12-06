<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '../services/api'
import { usePermissions } from '../composables/usePermissions'
import BaseButton from '../components/ui/BaseButton.vue'
import StatusBadge from '../components/ui/StatusBadge.vue'
import ConfirmDialog from '../components/ui/ConfirmDialog.vue'
import SkeletonLoader from '../components/ui/SkeletonLoader.vue'
import ErrorState from '../components/ui/ErrorState.vue'

const route = useRoute()
const router = useRouter()
const { canManageOrders, isStaffOnly } = usePermissions()

const order = ref(null)
const activities = ref([])
const notes = ref([])
const newNote = ref('')
const notesLoading = ref(false)
const noteSubmitting = ref(false)
const noteMessage = ref('')
const noteError = ref('')

const loading = ref(true)
const errorMessage = ref('')

const selectedStatus = ref('')
const statusRemarks = ref('')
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

const lifecycleSteps = ['draft', 'pending', 'confirmed', 'processing', 'ready', 'completed']

const statusTransitions = {
  draft: ['pending', 'cancelled'],
  pending: ['confirmed', 'cancelled'],
  confirmed: ['processing', 'cancelled'],
  processing: ['ready'],
  ready: ['completed'],
  completed: [],
  cancelled: [],
}

const availableStatuses = computed(() => {
  const allowed = statusTransitions[order.value?.status] || []
  if (isStaffOnly.value) {
    return allowed.filter((s) => ['processing', 'ready'].includes(s))
  }
  return allowed
})

const currentLifecycleIndex = computed(() =>
  lifecycleSteps.indexOf(order.value?.status)
)

const statusHistories = computed(() => order.value?.status_histories ?? [])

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
    activities.value = response.data.data?.data ?? []
  } catch (error) {
    console.error('Unable to load order activities:', error)
  }
}

async function loadNotes() {
  notesLoading.value = true
  try {
    const response = await api.get(
      `/organization/orders/${route.params.id}/notes`
    )
    notes.value = response.data.data?.data ?? []
  } catch (error) {
    noteError.value =
      error.response?.data?.message || 'Unable to load order notes.'
  } finally {
    notesLoading.value = false
  }
}

async function addNote() {
  const note = newNote.value.trim()
  if (!note) {
    noteError.value = 'Please enter a note.'
    return
  }

  noteSubmitting.value = true
  noteMessage.value = ''
  noteError.value = ''

  try {
    await api.post(`/organization/orders/${route.params.id}/notes`, { note })
    newNote.value = ''
    noteMessage.value = 'Note added successfully.'
    await Promise.all([loadNotes(), loadActivities()])
  } catch (error) {
    noteError.value = error.response?.data?.message || 'Unable to add note.'
  } finally {
    noteSubmitting.value = false
  }
}

async function loadEmployees() {
  if (!canManageOrders.value) return
  try {
    const response = await api.get('/organization/users', {
      params: { per_page: 50 },
    })
    const paginator = response.data.data
    employees.value = (paginator?.data ?? []).filter((user) => user.is_active)
  } catch (error) {
    console.error('Unable to load employees:', error)
  }
}

async function updateOrderStatus(targetStatus = selectedStatus.value) {
  if (!targetStatus) return

  statusLoading.value = true
  statusMessage.value = ''
  statusError.value = ''

  try {
    await api.patch(`/organization/orders/${route.params.id}/status`, {
      status: targetStatus,
      version: order.value.version,
      remarks: statusRemarks.value.trim() || null,
    })

    statusMessage.value = 'Order status updated successfully.'
    selectedStatus.value = ''
    statusRemarks.value = ''

    await Promise.all([loadOrder(), loadActivities()])
  } catch (error) {
    statusError.value =
      error.response?.data?.message || 'Unable to update order status.'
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

    await Promise.all([loadOrder(), loadActivities()])
  } catch (error) {
    assignError.value = error.response?.data?.message || 'Unable to assign order.'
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
    deleteError.value = error.response?.data?.message || 'Unable to delete order.'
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
    await Promise.all([loadActivities(), loadEmployees(), loadNotes()])
  }
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Order Details</h1>
        <p class="text-sm text-slate-500">
          Complete order summary, lifecycle timeline, status history, notes, and activity.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <BaseButton variant="secondary" @click="router.push('/orders')">
          ← Back to Orders
        </BaseButton>
        <BaseButton
          v-if="canManageOrders && ['draft', 'pending'].includes(order?.status)"
          @click="router.push(`/orders/${order.id}/edit`)"
        >
          Edit Order
        </BaseButton>
        <BaseButton
          v-if="canManageOrders && availableStatuses.includes('cancelled')"
          variant="secondary"
          :disabled="statusLoading"
          @click="updateOrderStatus('cancelled')"
        >
          Cancel Order
        </BaseButton>
        <BaseButton
          v-if="canManageOrders && ['draft', 'cancelled'].includes(order?.status)"
          variant="danger"
          @click="showDeleteConfirmation = true"
        >
          Delete Order
        </BaseButton>
      </div>
    </div>

    <SkeletonLoader v-if="loading" variant="detail" />

    <ErrorState
      v-else-if="errorMessage"
      :message="errorMessage"
      @retry="loadOrder"
    />

    <template v-else-if="order">
      <p v-if="deleteError" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">
        {{ deleteError }}
      </p>

      <!-- Order Summary -->
      <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div>
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">
              Order Number
            </p>
            <h2 class="mt-1 text-2xl font-bold text-slate-900">
              {{ order.order_number }}
            </h2>
          </div>

          <div class="flex items-center gap-2">
            <StatusBadge :value="order.status" />
            <StatusBadge :value="order.priority" kind="priority" />
          </div>
        </div>

        <div class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <p class="text-xs text-slate-500">Order Date</p>
            <p class="mt-1 font-medium text-slate-900">{{ formatDate(order.order_date) }}</p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Created By</p>
            <p class="mt-1 font-medium text-slate-900">{{ order.creator?.name || '—' }}</p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Assigned Employee</p>
            <p class="mt-1 font-medium text-slate-900">{{ order.assignee?.name || 'Unassigned' }}</p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Grand Total</p>
            <p class="mt-1 font-bold text-blue-700">{{ formatCurrency(order.total) }}</p>
          </div>
        </div>
      </section>

      <!-- Visual Lifecycle Timeline -->
      <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
        <h3 class="text-lg font-semibold text-slate-900">Order Lifecycle</h3>

        <div v-if="order.status === 'cancelled'" class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
          This order was cancelled.
        </div>

        <ol class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-6">
          <li
            v-for="(step, idx) in lifecycleSteps"
            :key="step"
            class="flex flex-col items-center text-center"
          >
            <div
              :class="[
                'flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold',
                order.status === 'cancelled'
                  ? 'bg-slate-100 text-slate-400'
                  : idx < currentLifecycleIndex
                    ? 'bg-emerald-600 text-white'
                    : idx === currentLifecycleIndex
                      ? 'bg-blue-600 text-white ring-4 ring-blue-100'
                      : 'bg-slate-100 text-slate-500',
              ]"
            >
              {{ idx < currentLifecycleIndex && order.status !== 'cancelled' ? '✓' : idx + 1 }}
            </div>
            <span
              :class="[
                'mt-2 text-xs font-medium',
                idx === currentLifecycleIndex ? 'text-slate-900' : 'text-slate-500',
              ]"
            >
              {{ formatLabel(step) }}
            </span>
          </li>
        </ol>
      </section>

      <!-- Actions: Change Status & Assign Order -->
      <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section
          v-if="availableStatuses.length > 0"
          class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs"
        >
          <h3 class="text-lg font-semibold text-slate-900">Change Order Status</h3>

          <div class="mt-4 space-y-3">
            <div>
              <label class="mb-1.5 block text-sm font-medium text-slate-700">Next Status</label>
              <select
                v-model="selectedStatus"
                class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm"
              >
                <option value="">Select next status</option>
                <option v-for="status in availableStatuses" :key="status" :value="status">
                  {{ formatLabel(status) }}
                </option>
              </select>
            </div>

            <div>
              <label class="mb-1.5 block text-sm font-medium text-slate-700">
                Remarks (optional)
              </label>
              <input
                v-model="statusRemarks"
                type="text"
                maxlength="1000"
                placeholder="Reason or note for status change..."
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm"
              />
            </div>

            <BaseButton
              :disabled="!selectedStatus"
              :loading="statusLoading"
              @click="updateOrderStatus()"
            >
              Update Status
            </BaseButton>
          </div>

          <p v-if="statusMessage" class="mt-3 text-sm text-emerald-600">{{ statusMessage }}</p>
          <p v-if="statusError" class="mt-3 text-sm text-red-600">{{ statusError }}</p>
        </section>

        <section
          v-if="canManageOrders && !['completed', 'cancelled'].includes(order.status)"
          class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs"
        >
          <h3 class="text-lg font-semibold text-slate-900">Assign Order</h3>

          <div class="mt-4 space-y-3">
            <div>
              <label class="mb-1.5 block text-sm font-medium text-slate-700">Select Employee</label>
              <select
                v-model="selectedEmployee"
                class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm"
              >
                <option value="">Select employee</option>
                <option v-for="employee in employees" :key="employee.id" :value="employee.id">
                  {{ employee.name }} ({{ employee.email }})
                </option>
              </select>
            </div>

            <BaseButton
              :disabled="!selectedEmployee"
              :loading="assignLoading"
              @click="assignOrder"
            >
              Assign Order
            </BaseButton>
          </div>

          <p v-if="assignMessage" class="mt-3 text-sm text-emerald-600">{{ assignMessage }}</p>
          <p v-if="assignError" class="mt-3 text-sm text-red-600">{{ assignError }}</p>
        </section>
      </div>

      <!-- Customer Information -->
      <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
        <h3 class="text-lg font-semibold text-slate-900">Customer Information</h3>

        <div class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <p class="text-xs text-slate-500">Name</p>
            <p class="mt-1 font-medium text-slate-900">{{ order.customer?.name || '—' }}</p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Email</p>
            <p class="mt-1 font-medium text-slate-900">{{ order.customer?.email || '—' }}</p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Phone</p>
            <p class="mt-1 font-medium text-slate-900">{{ order.customer?.phone || '—' }}</p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Address</p>
            <p class="mt-1 font-medium text-slate-900">{{ order.customer?.address || '—' }}</p>
          </div>
        </div>
      </section>

      <!-- Order Items -->
      <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
        <h3 class="text-lg font-semibold text-slate-900">Order Items</h3>

        <div class="mt-4 overflow-x-auto">
          <table class="w-full min-w-[600px] text-left text-sm">
            <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr>
                <th class="py-3 pr-4">Product</th>
                <th class="py-3 px-4">SKU</th>
                <th class="py-3 px-4 text-right">Unit Price</th>
                <th class="py-3 px-4 text-right">Quantity</th>
                <th class="py-3 pl-4 text-right">Total</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="item in order.items" :key="item.id">
                <td class="py-3 pr-4 font-medium text-slate-900">{{ item.product_name }}</td>
                <td class="py-3 px-4 text-slate-500">{{ item.product_sku || '—' }}</td>
                <td class="py-3 px-4 text-right">{{ formatCurrency(item.unit_price) }}</td>
                <td class="py-3 px-4 text-right">{{ item.quantity }}</td>
                <td class="py-3 pl-4 text-right font-medium">{{ formatCurrency(item.line_total) }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="mt-6 ml-auto max-w-sm space-y-2.5 text-sm">
          <div class="flex justify-between">
            <span class="text-slate-500">Subtotal</span>
            <span>{{ formatCurrency(order.subtotal) }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Discount</span>
            <span>- {{ formatCurrency(order.discount) }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Tax ({{ order.tax_rate }}%)</span>
            <span>{{ formatCurrency(order.tax) }}</span>
          </div>
          <div class="flex justify-between border-t border-slate-200 pt-3 text-base font-bold text-slate-900">
            <span>Total</span>
            <span>{{ formatCurrency(order.total) }}</span>
          </div>
        </div>
      </section>

      <!-- Status History + Notes + Activity -->
      <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Status History -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
          <h3 class="text-lg font-semibold text-slate-900">Status History</h3>

          <div v-if="statusHistories.length" class="mt-4 space-y-4">
            <div
              v-for="entry in statusHistories"
              :key="entry.id"
              class="rounded-lg border border-slate-100 bg-slate-50 p-4"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-xs font-semibold">
                  <span v-if="entry.previous_status" class="text-slate-500">
                    {{ formatLabel(entry.previous_status) }} →
                  </span>
                  <StatusBadge :value="entry.new_status" />
                </div>
                <span class="text-xs text-slate-400">{{ formatDateTime(entry.created_at) }}</span>
              </div>
              <p class="mt-2 text-xs text-slate-600">
                By {{ entry.user?.name || 'System' }}
              </p>
              <p v-if="entry.remarks" class="mt-1 text-sm text-slate-700">
                “{{ entry.remarks }}”
              </p>
            </div>
          </div>

          <p v-else class="mt-4 text-sm text-slate-500">No status transitions recorded yet.</p>
        </section>

        <!-- Order Notes -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
          <h3 class="text-lg font-semibold text-slate-900">Order Notes</h3>

          <form class="mt-4" @submit.prevent="addNote">
            <textarea
              v-model="newNote"
              rows="3"
              maxlength="5000"
              placeholder="Write an update or note about this order..."
              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
            />
            <div class="mt-2 flex items-center justify-between">
              <span class="text-xs text-slate-500">{{ newNote.length }}/5000</span>
              <BaseButton
                type="submit"
                size="sm"
                :disabled="!newNote.trim()"
                :loading="noteSubmitting"
              >
                Add Note
              </BaseButton>
            </div>
          </form>

          <p v-if="noteMessage" class="mt-2 text-sm text-emerald-600">{{ noteMessage }}</p>
          <p v-if="noteError" class="mt-2 text-sm text-red-600">{{ noteError }}</p>

          <div class="mt-5 space-y-3 border-t border-slate-100 pt-4">
            <p v-if="notesLoading" class="text-sm text-slate-500">Loading notes...</p>
            <div v-else-if="notes.length" class="space-y-3">
              <div v-for="note in notes" :key="note.id" class="rounded-lg bg-slate-50 p-3.5">
                <p class="whitespace-pre-wrap text-sm text-slate-800">{{ note.note }}</p>
                <p class="mt-1.5 text-xs text-slate-500">
                  {{ note.user?.name || 'Former user' }} · {{ formatDateTime(note.created_at) }}
                </p>
              </div>
            </div>
            <p v-else class="text-sm text-slate-500">No notes added yet.</p>
          </div>
        </section>
      </div>

      <!-- Full Activity Log -->
      <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
        <h3 class="text-lg font-semibold text-slate-900">Activity History</h3>

        <div v-if="activities.length" class="mt-5 space-y-4">
          <div v-for="activity in activities" :key="activity.id" class="flex gap-3">
            <div class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full bg-blue-500" />
            <div>
              <p class="text-sm font-medium text-slate-900">{{ activity.description }}</p>
              <p class="mt-0.5 text-xs text-slate-500">
                {{ activity.user?.name || 'System' }} · {{ formatDateTime(activity.created_at) }}
              </p>
            </div>
          </div>
        </div>
        <p v-else class="mt-4 text-sm text-slate-500">No activity history available.</p>
      </section>
    </template>

    <ConfirmDialog
      :open="showDeleteConfirmation"
      title="Delete Order"
      :message="`Are you sure you want to delete order ${order?.order_number}? This action cannot be undone.`"
      confirm-text="Delete Order"
      :loading="deleteLoading"
      @confirm="deleteOrder"
      @cancel="showDeleteConfirmation = false"
    />
  </div>
</template>
