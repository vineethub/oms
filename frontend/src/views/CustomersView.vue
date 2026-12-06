<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'

const customers = ref([])
const loading = ref(false)
const saving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const showForm = ref(false)
const editingCustomer = ref(null)
const selectedCustomer = ref(null)
const customerToDelete = ref(null)

const currentPage = ref(1)
const lastPage = ref(1)
const totalCustomers = ref(0)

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
      params: { page },
    })

    const paginator = response.data.data

    customers.value = paginator.data ?? []
    currentPage.value = paginator.current_page
    lastPage.value = paginator.last_page
    totalCustomers.value = paginator.total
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
      await api.put(
        `/organization/customers/${editingCustomer.value.id}`,
        payload,
      )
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
    const response = await api.get(
      `/organization/customers/${customer.id}`,
    )
    selectedCustomer.value = response.data.data
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load customer details.'
  }
}

async function deleteCustomer() {
  if (!customerToDelete.value) return

  errorMessage.value = ''

  try {
    await api.delete(
      `/organization/customers/${customerToDelete.value.id}`,
    )

    successMessage.value = 'Customer deleted successfully.'
    customerToDelete.value = null

    const page = customers.value.length === 1 && currentPage.value > 1
      ? currentPage.value - 1
      : currentPage.value

    await loadCustomers(page)
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to delete customer.'
    customerToDelete.value = null
  }
}

function changePage(page) {
  if (page >= 1 && page <= lastPage.value) {
    loadCustomers(page)
  }
}

function closeForm() {
  showForm.value = false
  editingCustomer.value = null
  form.value = emptyForm()
}

onMounted(() => loadCustomers())
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div>
        <h1 class="text-2xl font-bold text-slate-800">Customers</h1>
        <p class="mt-1 text-sm text-slate-500">
          Manage your organization's customers.
        </p>
      </div>

      <button
        @click="openCreateForm"
        class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700"
      >
        + Add Customer
      </button>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <div class="rounded-xl border border-slate-200 bg-white p-5">
        <p class="text-sm text-slate-500">Total Customers</p>
        <p class="mt-2 text-2xl font-bold text-slate-800">
          {{ totalCustomers }}
        </p>
      </div>

      <div class="rounded-xl border border-slate-200 bg-white p-5">
        <p class="text-sm text-slate-500">Customers on This Page</p>
        <p class="mt-2 text-2xl font-bold text-slate-800">
          {{ customers.length }}
        </p>
      </div>
    </div>

    <div
      v-if="successMessage"
      class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700"
    >
      {{ successMessage }}
      <button
        @click="successMessage = ''"
        class="ml-2 font-semibold"
      >
        ×
      </button>
    </div>

    <div
      v-if="errorMessage"
      class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"
    >
      {{ errorMessage }}
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <div class="border-b border-slate-200 px-5 py-4">
        <h2 class="font-semibold text-slate-800">Customer List</h2>
      </div>

      <div v-if="loading" class="p-10 text-center text-sm text-slate-500">
        Loading customers...
      </div>

      <div v-else-if="customers.length === 0" class="p-10 text-center text-sm text-slate-500">
        No customers found.
      </div>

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
            <tr
              v-for="customer in customers"
              :key="customer.id"
              class="hover:bg-slate-50"
            >
              <td class="px-5 py-4 font-medium text-slate-800">
                {{ customer.name }}
              </td>
              <td class="px-5 py-4 text-slate-600">
                {{ customer.email || '—' }}
              </td>
              <td class="px-5 py-4 text-slate-600">
                {{ customer.phone || '—' }}
              </td>
              <td class="px-5 py-4">
                <span
                  :class="customer.status === 'active'
                    ? 'bg-green-100 text-green-700'
                    : 'bg-slate-100 text-slate-600'"
                  class="rounded-full px-2.5 py-1 text-xs font-medium"
                >
                  {{ customer.status || 'active' }}
                </span>
              </td>
              <td class="px-5 py-4">
                <div class="flex justify-end gap-3">
                  <button
                    @click="viewCustomer(customer)"
                    class="font-medium text-blue-600 hover:text-blue-800"
                  >
                    View
                  </button>
                  <button
                    @click="openEditForm(customer)"
                    class="font-medium text-indigo-600 hover:text-indigo-800"
                  >
                    Edit
                  </button>
                  <button
                    @click="customerToDelete = customer"
                    class="font-medium text-red-600 hover:text-red-800"
                  >
                    Delete
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div
        v-if="!loading && totalCustomers > 0"
        class="flex items-center justify-between border-t border-slate-200 px-5 py-4"
      >
        <p class="text-sm text-slate-500">
          Page {{ currentPage }} of {{ lastPage }} · {{ totalCustomers }} customers
        </p>

        <div class="flex gap-2">
          <button
            @click="changePage(currentPage - 1)"
            :disabled="currentPage === 1"
            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm disabled:cursor-not-allowed disabled:opacity-40"
          >
            Previous
          </button>
          <button
            @click="changePage(currentPage + 1)"
            :disabled="currentPage === lastPage"
            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm disabled:cursor-not-allowed disabled:opacity-40"
          >
            Next
          </button>
        </div>
      </div>
    </div>

    <!-- Create / Edit Form -->
    <div
      v-if="showForm"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
    >
      <div class="w-full max-w-xl rounded-xl bg-white p-6 shadow-xl">
        <div class="mb-5 flex items-center justify-between">
          <h2 class="text-lg font-bold text-slate-800">
            {{ editingCustomer ? 'Edit Customer' : 'Add Customer' }}
          </h2>
          <button @click="closeForm" class="text-xl text-slate-400 hover:text-slate-700">
            ×
          </button>
        </div>

        <form @submit.prevent="saveCustomer" class="space-y-4">
          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">
              Name *
            </label>
            <input
              v-model="form.name"
              required
              maxlength="255"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
              placeholder="Customer name"
            />
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-sm font-medium text-slate-700">
                Email
              </label>
              <input
                v-model="form.email"
                type="email"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
                placeholder="customer@example.com"
              />
            </div>

            <div>
              <label class="mb-1 block text-sm font-medium text-slate-700">
                Phone
              </label>
              <input
                v-model="form.phone"
                maxlength="20"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
                placeholder="Phone number"
              />
            </div>
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">
              Address
            </label>
            <textarea
              v-model="form.address"
              rows="3"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
              placeholder="Customer address"
            ></textarea>
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">
              Status
            </label>
            <select
              v-model="form.status"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500"
            >
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
            </select>
          </div>

          <div class="flex justify-end gap-3 pt-3">
            <button
              type="button"
              @click="closeForm"
              class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="saving"
              class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
            >
              {{ saving ? 'Saving...' : editingCustomer ? 'Update Customer' : 'Create Customer' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Customer Details -->
    <div
      v-if="selectedCustomer"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
    >
      <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl">
        <div class="mb-5 flex items-center justify-between">
          <h2 class="text-lg font-bold text-slate-800">Customer Details</h2>
          <button
            @click="selectedCustomer = null"
            class="text-xl text-slate-400 hover:text-slate-700"
          >
            ×
          </button>
        </div>

        <dl class="space-y-4 text-sm">
          <div>
            <dt class="text-slate-500">Name</dt>
            <dd class="mt-1 font-medium text-slate-800">{{ selectedCustomer.name }}</dd>
          </div>
          <div>
            <dt class="text-slate-500">Email</dt>
            <dd class="mt-1 text-slate-800">{{ selectedCustomer.email || '—' }}</dd>
          </div>
          <div>
            <dt class="text-slate-500">Phone</dt>
            <dd class="mt-1 text-slate-800">{{ selectedCustomer.phone || '—' }}</dd>
          </div>
          <div>
            <dt class="text-slate-500">Address</dt>
            <dd class="mt-1 text-slate-800">{{ selectedCustomer.address || '—' }}</dd>
          </div>
          <div>
            <dt class="text-slate-500">Status</dt>
            <dd class="mt-1 font-medium text-slate-800">{{ selectedCustomer.status }}</dd>
          </div>
        </dl>

        <div class="mt-6 flex justify-end">
          <button
            @click="selectedCustomer = null"
            class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-medium text-white"
          >
            Close
          </button>
        </div>
      </div>
    </div>

    <!-- Delete Confirmation -->
    <div
      v-if="customerToDelete"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
    >
      <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
        <h2 class="text-lg font-bold text-slate-800">Delete Customer?</h2>
        <p class="mt-2 text-sm text-slate-600">
          Are you sure you want to delete
          <strong>{{ customerToDelete.name }}</strong>?
        </p>

        <div class="mt-6 flex justify-end gap-3">
          <button
            @click="customerToDelete = null"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
          >
            Cancel
          </button>
          <button
            @click="deleteCustomer"
            class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700"
          >
            Yes, Delete
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
