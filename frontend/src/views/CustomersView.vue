<script setup>
import { ref, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import api from '../services/api'
import { usePermissions } from '../composables/usePermissions'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseInput from '../components/ui/BaseInput.vue'
import BaseSelect from '../components/ui/BaseSelect.vue'
import BaseModal from '../components/ui/BaseModal.vue'
import ConfirmDialog from '../components/ui/ConfirmDialog.vue'
import StatusBadge from '../components/ui/StatusBadge.vue'
import PaginationBar from '../components/ui/PaginationBar.vue'
import SkeletonLoader from '../components/ui/SkeletonLoader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import ErrorState from '../components/ui/ErrorState.vue'

const router = useRouter()
const { canManageCatalog } = usePermissions()

const customers = ref([])
const loading = ref(false)
const saving = ref(false)
const deleting = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const search = ref('')
const statusFilter = ref('')

const showForm = ref(false)
const editingCustomer = ref(null)
const selectedCustomer = ref(null)
const customerToDelete = ref(null)

const currentPage = ref(1)
const lastPage = ref(1)
const totalCustomers = ref(0)
const from = ref(0)
const to = ref(0)

const emptyForm = () => ({
  name: '',
  email: '',
  phone: '',
  address: '',
  status: 'active',
})

const form = ref(emptyForm())

async function loadCustomers(page = currentPage.value) {
  loading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get('/organization/customers', {
      params: {
        page,
        search: search.value || undefined,
        status: statusFilter.value || undefined,
      },
    })

    const paginator = response.data.data
    customers.value = paginator.data ?? []
    currentPage.value = paginator.current_page
    lastPage.value = paginator.last_page
    totalCustomers.value = paginator.total
    from.value = paginator.from ?? 0
    to.value = paginator.to ?? 0
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load customers.'
  } finally {
    loading.value = false
  }
}

function openCreateForm() {
  editingCustomer.value = null
  form.value = emptyForm()
  showForm.value = true
  errorMessage.value = ''
}

function openEditForm(customer) {
  editingCustomer.value = customer
  form.value = {
    name: customer.name ?? '',
    email: customer.email ?? '',
    phone: customer.phone ?? '',
    address: customer.address ?? '',
    status: customer.status ?? 'active',
  }
  showForm.value = true
  errorMessage.value = ''
}

async function saveCustomer() {
  errorMessage.value = ''
  if (!form.value.name.trim()) {
    errorMessage.value = 'Customer name is required.'
    return
  }

  saving.value = true
  try {
    const payload = {
      name: form.value.name.trim(),
      email: form.value.email || null,
      phone: form.value.phone || null,
      address: form.value.address || null,
      status: form.value.status,
    }

    if (editingCustomer.value) {
      await api.put(`/organization/customers/${editingCustomer.value.id}`, payload)
      successMessage.value = 'Customer updated successfully.'
    } else {
      await api.post('/organization/customers', payload)
      successMessage.value = 'Customer created successfully.'
      currentPage.value = 1
    }

    showForm.value = false
    await loadCustomers(currentPage.value)
  } catch (error) {
    const errors = error.response?.data?.errors
    errorMessage.value = errors
      ? Object.values(errors).flat().join(' ')
      : error.response?.data?.message || 'Unable to save customer.'
  } finally {
    saving.value = false
  }
}

async function viewCustomer(customer) {
  errorMessage.value = ''
  try {
    const response = await api.get(`/organization/customers/${customer.id}`)
    selectedCustomer.value = response.data.data
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load customer details.'
  }
}

async function deleteCustomer() {
  if (!customerToDelete.value) return
  deleting.value = true
  errorMessage.value = ''

  try {
    await api.delete(`/organization/customers/${customerToDelete.value.id}`)
    successMessage.value = 'Customer deleted successfully.'
    customerToDelete.value = null

    const page =
      customers.value.length === 1 && currentPage.value > 1
        ? currentPage.value - 1
        : currentPage.value
    await loadCustomers(page)
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to delete customer.'
    customerToDelete.value = null
  } finally {
    deleting.value = false
  }
}

function formatCurrency(value) {
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    maximumFractionDigits: 2,
  }).format(Number(value || 0))
}

let searchTimer
watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    currentPage.value = 1
    loadCustomers(1)
  }, 350)
})

watch(statusFilter, () => {
  currentPage.value = 1
  loadCustomers(1)
})

onMounted(() => loadCustomers())
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Customers</h1>
        <p class="mt-1 text-sm text-slate-500">
          Search, manage, and inspect customer order history.
        </p>
      </div>

      <BaseButton v-if="canManageCatalog" @click="openCreateForm">
        + Add Customer
      </BaseButton>
    </div>

    <div
      v-if="successMessage"
      class="flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700"
    >
      <span>{{ successMessage }}</span>
      <button type="button" class="font-semibold" @click="successMessage = ''">×</button>
    </div>

    <ErrorState v-if="errorMessage" :message="errorMessage" @retry="loadCustomers()" />

    <!-- Search & Filter -->
    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:flex-row">
      <input
        v-model="search"
        type="text"
        placeholder="Search by customer name, email, or phone..."
        class="flex-1 rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-blue-500 focus:outline-none"
      />
      <select
        v-model="statusFilter"
        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm sm:w-44"
      >
        <option value="">All Statuses</option>
        <option value="active">Active</option>
        <option value="inactive">Inactive</option>
      </select>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
      <SkeletonLoader v-if="loading" :rows="6" />

      <EmptyState
        v-else-if="customers.length === 0"
        title="No customers found."
        description="Try adjusting your search or add a new customer."
      />

      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr>
              <th class="px-5 py-3">Customer</th>
              <th class="px-5 py-3">Email</th>
              <th class="px-5 py-3">Phone</th>
              <th class="px-5 py-3">Status</th>
              <th class="px-5 py-3 text-right">Actions</th>
            </tr>
          </thead>

          <tbody class="divide-y divide-slate-100">
            <tr v-for="customer in customers" :key="customer.id" class="hover:bg-slate-50">
              <td class="px-5 py-4 font-medium text-slate-800">{{ customer.name }}</td>
              <td class="px-5 py-4 text-slate-600">{{ customer.email || '—' }}</td>
              <td class="px-5 py-4 text-slate-600">{{ customer.phone || '—' }}</td>
              <td class="px-5 py-4">
                <StatusBadge :value="customer.status || 'active'" />
              </td>
              <td class="px-5 py-4 text-right">
                <div class="flex justify-end gap-3">
                  <button
                    type="button"
                    class="font-medium text-blue-600 hover:text-blue-800"
                    @click="viewCustomer(customer)"
                  >
                    View
                  </button>
                  <button
                    v-if="canManageCatalog"
                    type="button"
                    class="font-medium text-indigo-600 hover:text-indigo-800"
                    @click="openEditForm(customer)"
                  >
                    Edit
                  </button>
                  <button
                    v-if="canManageCatalog"
                    type="button"
                    class="font-medium text-red-600 hover:text-red-800"
                    @click="customerToDelete = customer"
                  >
                    Delete
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <PaginationBar
        v-if="!loading"
        :from="from"
        :to="to"
        :total="totalCustomers"
        :current-page="currentPage"
        :last-page="lastPage"
        item-label="customers"
        @change="loadCustomers"
      />
    </div>

    <!-- Create / Edit Modal -->
    <BaseModal
      :open="showForm"
      :title="editingCustomer ? 'Edit Customer' : 'Add Customer'"
      @close="showForm = false"
    >
      <form id="customer-form" class="space-y-4" @submit.prevent="saveCustomer">
        <BaseInput v-model="form.name" label="Name" required placeholder="Customer full name" />
        <BaseInput v-model="form.email" label="Email" type="email" placeholder="customer@example.com" />
        <BaseInput v-model="form.phone" label="Phone" placeholder="Phone number" />
        <div>
          <label class="mb-1.5 block text-sm font-medium text-slate-700">Address</label>
          <textarea
            v-model="form.address"
            rows="2"
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm"
            placeholder="Billing / shipping address"
          />
        </div>
        <BaseSelect
          v-model="form.status"
          label="Status"
          :options="[
            { value: 'active', label: 'Active' },
            { value: 'inactive', label: 'Inactive' },
          ]"
        />
      </form>
      <template #footer>
        <BaseButton variant="secondary" @click="showForm = false">Cancel</BaseButton>
        <BaseButton type="submit" form="customer-form" :loading="saving">
          {{ editingCustomer ? 'Update Customer' : 'Create Customer' }}
        </BaseButton>
      </template>
    </BaseModal>

    <!-- Customer Detail Modal with Order Summary -->
    <BaseModal
      :open="!!selectedCustomer"
      :title="selectedCustomer?.name || 'Customer Details'"
      max-width="max-w-2xl"
      @close="selectedCustomer = null"
    >
      <div v-if="selectedCustomer" class="space-y-5">
        <div class="grid grid-cols-1 gap-3 rounded-lg bg-slate-50 p-4 text-sm sm:grid-cols-2">
          <div>
            <p class="text-xs text-slate-500">Email</p>
            <p class="font-medium text-slate-900">{{ selectedCustomer.email || '—' }}</p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Phone</p>
            <p class="font-medium text-slate-900">{{ selectedCustomer.phone || '—' }}</p>
          </div>
          <div class="sm:col-span-2">
            <p class="text-xs text-slate-500">Address</p>
            <p class="font-medium text-slate-900">{{ selectedCustomer.address || '—' }}</p>
          </div>
        </div>

        <div v-if="selectedCustomer.order_summary" class="grid grid-cols-2 gap-3 sm:grid-cols-5">
          <div class="rounded-lg border border-slate-200 p-3">
            <p class="text-xs text-slate-500">Total</p>
            <p class="mt-1 text-lg font-bold text-slate-900">{{ selectedCustomer.order_summary.total_orders }}</p>
          </div>
          <div class="rounded-lg border border-slate-200 p-3">
            <p class="text-xs text-slate-500">Pending</p>
            <p class="mt-1 text-lg font-bold text-amber-600">{{ selectedCustomer.order_summary.pending_orders }}</p>
          </div>
          <div class="rounded-lg border border-slate-200 p-3">
            <p class="text-xs text-slate-500">Completed</p>
            <p class="mt-1 text-lg font-bold text-emerald-600">{{ selectedCustomer.order_summary.completed_orders }}</p>
          </div>
          <div class="rounded-lg border border-slate-200 p-3">
            <p class="text-xs text-slate-500">Cancelled</p>
            <p class="mt-1 text-lg font-bold text-red-600">{{ selectedCustomer.order_summary.cancelled_orders }}</p>
          </div>
          <div class="col-span-2 rounded-lg border border-slate-200 p-3 sm:col-span-1">
            <p class="text-xs text-slate-500">Order Value</p>
            <p class="mt-1 text-sm font-bold text-blue-700">
              {{ formatCurrency(selectedCustomer.order_summary.total_order_value) }}
            </p>
          </div>
        </div>

        <div v-if="selectedCustomer.recent_orders?.length">
          <h4 class="mb-2 text-sm font-semibold text-slate-800">Recent Orders</h4>
          <div class="divide-y divide-slate-100 rounded-lg border border-slate-200">
            <button
              v-for="order in selectedCustomer.recent_orders"
              :key="order.id"
              type="button"
              class="flex w-full items-center justify-between px-4 py-2.5 text-left text-sm hover:bg-slate-50"
              @click="router.push(`/orders/${order.id}`)"
            >
              <span class="font-semibold text-blue-700">{{ order.order_number }}</span>
              <span class="text-slate-600">{{ formatCurrency(order.total) }}</span>
              <StatusBadge :value="order.status" />
            </button>
          </div>
        </div>
      </div>
    </BaseModal>

    <ConfirmDialog
      :open="!!customerToDelete"
      title="Delete Customer"
      :message="`Delete customer ${customerToDelete?.name}?`"
      confirm-text="Delete"
      :loading="deleting"
      @confirm="deleteCustomer"
      @cancel="customerToDelete = null"
    />
  </div>
</template>
