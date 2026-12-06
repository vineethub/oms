<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import api from '../services/api'
import BaseButton from '../components/ui/BaseButton.vue'
import ErrorState from '../components/ui/ErrorState.vue'

const router = useRouter()

const currentStep = ref(1)
const steps = [
  { number: 1, title: 'Customer' },
  { number: 2, title: 'Products' },
  { number: 3, title: 'Pricing' },
  { number: 4, title: 'Assignment & Priority' },
  { number: 5, title: 'Review & Submit' },
]

// Async searchable catalogs (avoids loading all records into browser memory)
const customerQuery = ref('')
const customers = ref([])
const customersLoading = ref(false)
const selectedCustomer = ref(null)

const productQuery = ref('')
const products = ref([])
const productsLoading = ref(false)
const productCache = ref({})

const employees = ref([])
const submitting = ref(false)
const errorMessage = ref('')
const validationErrors = ref({})

const customerId = ref('')
const orderDate = ref(new Date().toLocaleDateString('en-CA'))
const priority = ref('normal')
const initialStatus = ref('pending')
const assignedTo = ref('')
const discount = ref(0)
const initialNote = ref('')
const items = ref([{ product_id: '', quantity: 1 }])

async function searchCustomers(query = '') {
  customersLoading.value = true
  try {
    const response = await api.get('/organization/customers', {
      params: {
        search: query || undefined,
        status: 'active',
        per_page: 20,
      },
    })
    customers.value = response.data.data?.data ?? []
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load customers.'
  } finally {
    customersLoading.value = false
  }
}

async function searchProducts(query = '') {
  productsLoading.value = true
  try {
    const response = await api.get('/organization/products', {
      params: {
        search: query || undefined,
        status: 'active',
        per_page: 25,
      },
    })
    const list = response.data.data?.data ?? []
    products.value = list
    for (const p of list) {
      productCache.value[Number(p.id)] = p
    }
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load products.'
  } finally {
    productsLoading.value = false
  }
}

async function loadEmployees() {
  try {
    const response = await api.get('/organization/users', {
      params: { per_page: 50 },
    })
    const list = response.data.data?.data ?? []
    employees.value = list.filter((u) => u.is_active)
  } catch (error) {
    console.error('Unable to load employees:', error)
  }
}

function selectCustomer(customer) {
  selectedCustomer.value = customer
  customerId.value = customer.id
}

function addItem() {
  items.value.push({ product_id: '', quantity: 1 })
}

function removeItem(index) {
  if (items.value.length > 1) {
    items.value.splice(index, 1)
  }
}

function getProduct(id) {
  return productCache.value[Number(id)] || products.value.find((p) => Number(p.id) === Number(id))
}

function lineTotal(item) {
  const product = getProduct(item.product_id)
  if (!product) return 0
  return Number(product.price) * Number(item.quantity || 0)
}

const subtotal = computed(() =>
  items.value.reduce((sum, item) => sum + lineTotal(item), 0)
)

const discountAmount = computed(() =>
  Math.min(Math.max(Number(discount.value) || 0, 0), subtotal.value)
)

const taxableAmount = computed(() =>
  Math.max(subtotal.value - discountAmount.value, 0)
)

const tax = computed(() => taxableAmount.value * 0.1)
const total = computed(() => taxableAmount.value + tax.value)

function formatCurrency(value) {
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    maximumFractionDigits: 2,
  }).format(Number(value || 0))
}

function validateStep(step) {
  errorMessage.value = ''

  if (step === 1) {
    if (!customerId.value) {
      errorMessage.value = 'Please select an active customer before continuing.'
      return false
    }
    if (!orderDate.value) {
      errorMessage.value = 'Please select an order date.'
      return false
    }
  }

  if (step === 2) {
    const selectedIds = items.value.map((i) => Number(i.product_id)).filter(Boolean)
    if (items.value.some((i) => !i.product_id || Number(i.quantity) < 1)) {
      errorMessage.value = 'Every order item must have a selected product and quantity ≥ 1.'
      return false
    }
    if (new Set(selectedIds).size !== selectedIds.length) {
      errorMessage.value = 'Duplicate products are not allowed. Increase quantity instead.'
      return false
    }
  }

  if (step === 3) {
    if (Number(discount.value) < 0 || Number(discount.value) > subtotal.value) {
      errorMessage.value = 'Discount must be between 0 and the order subtotal.'
      return false
    }
  }

  return true
}

function nextStep() {
  if (validateStep(currentStep.value) && currentStep.value < 5) {
    currentStep.value++
  }
}

function prevStep() {
  errorMessage.value = ''
  if (currentStep.value > 1) {
    currentStep.value--
  }
}

async function submitOrder() {
  for (let s = 1; s <= 3; s++) {
    if (!validateStep(s)) {
      currentStep.value = s
      return
    }
  }

  submitting.value = true
  errorMessage.value = ''
  validationErrors.value = {}

  try {
    const response = await api.post('/organization/orders', {
      customer_id: Number(customerId.value),
      order_date: orderDate.value,
      status: initialStatus.value,
      priority: priority.value,
      assigned_to: assignedTo.value ? Number(assignedTo.value) : null,
      discount: Number(discount.value || 0),
      note: initialNote.value.trim() || null,
      items: items.value.map((i) => ({
        product_id: Number(i.product_id),
        quantity: Number(i.quantity),
      })),
    })

    const createdId = response.data.data?.id
    router.push(createdId ? `/orders/${createdId}` : '/orders')
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to create order.'
    validationErrors.value = error.response?.data?.errors || {}
  } finally {
    submitting.value = false
  }
}

let customerTimer
watch(customerQuery, (val) => {
  clearTimeout(customerTimer)
  customerTimer = setTimeout(() => searchCustomers(val), 300)
})

let productTimer
watch(productQuery, (val) => {
  clearTimeout(productTimer)
  productTimer = setTimeout(() => searchProducts(val), 300)
})

onMounted(() => {
  searchCustomers()
  searchProducts()
  loadEmployees()
})
</script>

<template>
  <div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Create Order</h1>
        <p class="mt-1 text-sm text-slate-500">
          Complete each step to create a validated order. Totals are verified on the server.
        </p>
      </div>
      <BaseButton variant="secondary" @click="router.push('/orders')">
        ← Back to Orders
      </BaseButton>
    </div>

    <!-- Stepper -->
    <nav class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
      <ol class="grid grid-cols-2 gap-3 sm:grid-cols-5">
        <li
          v-for="step in steps"
          :key="step.number"
          class="flex items-center gap-2"
        >
          <button
            type="button"
            :class="[
              'flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold transition',
              currentStep === step.number
                ? 'bg-blue-600 text-white'
                : currentStep > step.number
                  ? 'bg-emerald-600 text-white'
                  : 'bg-slate-100 text-slate-500',
            ]"
            @click="step.number < currentStep && (currentStep = step.number)"
          >
            {{ currentStep > step.number ? '✓' : step.number }}
          </button>
          <span
            :class="[
              'text-xs font-medium',
              currentStep === step.number ? 'text-slate-900' : 'text-slate-500',
            ]"
          >
            {{ step.title }}
          </span>
        </li>
      </ol>
    </nav>

    <ErrorState
      v-if="errorMessage"
      :message="errorMessage"
      :retryable="false"
    />

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
      <!-- Step 1: Customer Information -->
      <div v-if="currentStep === 1" class="space-y-5">
        <h2 class="text-lg font-semibold text-slate-900">Step 1: Customer Information</h2>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div>
            <label class="mb-1.5 block text-sm font-medium text-slate-700">
              Search Customer <span class="text-red-500">*</span>
            </label>
            <input
              v-model="customerQuery"
              type="text"
              placeholder="Search by name, email, or phone..."
              class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-500 focus:outline-none"
            />
          </div>

          <div>
            <label class="mb-1.5 block text-sm font-medium text-slate-700">
              Order Date <span class="text-red-500">*</span>
            </label>
            <input
              v-model="orderDate"
              type="date"
              class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-500 focus:outline-none"
            />
          </div>
        </div>

        <div v-if="customersLoading" class="text-sm text-slate-500">Searching customers...</div>
        <div v-else class="grid max-h-64 grid-cols-1 gap-2 overflow-y-auto sm:grid-cols-2">
          <button
            v-for="customer in customers"
            :key="customer.id"
            type="button"
            :class="[
              'rounded-lg border p-3 text-left transition',
              Number(customerId) === Number(customer.id)
                ? 'border-blue-600 bg-blue-50'
                : 'border-slate-200 hover:bg-slate-50',
            ]"
            @click="selectCustomer(customer)"
          >
            <p class="text-sm font-semibold text-slate-900">{{ customer.name }}</p>
            <p class="text-xs text-slate-500">{{ customer.email || customer.phone || 'No contact info' }}</p>
          </button>
        </div>
      </div>

      <!-- Step 2: Products -->
      <div v-else-if="currentStep === 2" class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h2 class="text-lg font-semibold text-slate-900">Step 2: Select Products</h2>
          <input
            v-model="productQuery"
            type="text"
            placeholder="Filter products by name or SKU..."
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm sm:w-64"
          />
        </div>

        <div class="space-y-3">
          <div
            v-for="(item, index) in items"
            :key="index"
            class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 p-4 md:grid-cols-12 md:items-end"
          >
            <div class="md:col-span-6">
              <label class="mb-1 block text-xs font-medium text-slate-600">Product</label>
              <select
                v-model="item.product_id"
                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
              >
                <option value="">Select a product</option>
                <option v-for="product in products" :key="product.id" :value="product.id">
                  {{ product.name }} ({{ product.sku }}) — {{ formatCurrency(product.price) }} [Stock: {{ product.stock_quantity }}]
                </option>
              </select>
            </div>

            <div class="md:col-span-2">
              <label class="mb-1 block text-xs font-medium text-slate-600">Quantity</label>
              <input
                v-model.number="item.quantity"
                type="number"
                min="1"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
            </div>

            <div class="md:col-span-3">
              <p class="text-xs text-slate-500">Line Total</p>
              <p class="text-sm font-semibold text-slate-900">{{ formatCurrency(lineTotal(item)) }}</p>
            </div>

            <div class="md:col-span-1 text-right">
              <button
                v-if="items.length > 1"
                type="button"
                class="text-xs font-semibold text-red-600 hover:text-red-700"
                @click="removeItem(index)"
              >
                Remove
              </button>
            </div>
          </div>
        </div>

        <BaseButton variant="secondary" size="sm" @click="addItem">
          + Add Another Product
        </BaseButton>
      </div>

      <!-- Step 3: Pricing -->
      <div v-else-if="currentStep === 3" class="space-y-5">
        <h2 class="text-lg font-semibold text-slate-900">Step 3: Pricing & Notes</h2>

        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
          <div class="space-y-4">
            <div>
              <label class="mb-1.5 block text-sm font-medium text-slate-700">Discount Amount</label>
              <input
                v-model.number="discount"
                type="number"
                min="0"
                step="0.01"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm"
              />
            </div>

            <div>
              <label class="mb-1.5 block text-sm font-medium text-slate-700">Initial Notes</label>
              <textarea
                v-model="initialNote"
                rows="3"
                placeholder="Add delivery instructions or internal notes..."
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm"
              />
            </div>
          </div>

          <div class="rounded-xl bg-slate-50 p-5 space-y-2.5 text-sm">
            <h3 class="font-semibold text-slate-800">Estimated Pricing</h3>
            <div class="flex justify-between text-slate-600">
              <span>Subtotal</span>
              <span>{{ formatCurrency(subtotal) }}</span>
            </div>
            <div class="flex justify-between text-slate-600">
              <span>Discount</span>
              <span>- {{ formatCurrency(discountAmount) }}</span>
            </div>
            <div class="flex justify-between text-slate-600">
              <span>Tax (10%)</span>
              <span>{{ formatCurrency(tax) }}</span>
            </div>
            <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-bold text-slate-900">
              <span>Grand Total</span>
              <span>{{ formatCurrency(total) }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Step 4: Assignment & Priority -->
      <div v-else-if="currentStep === 4" class="space-y-5">
        <h2 class="text-lg font-semibold text-slate-900">Step 4: Assignment & Priority</h2>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
          <div>
            <label class="mb-1.5 block text-sm font-medium text-slate-700">Priority</label>
            <select
              v-model="priority"
              class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm"
            >
              <option value="low">Low</option>
              <option value="normal">Normal</option>
              <option value="high">High</option>
              <option value="urgent">Urgent</option>
            </select>
          </div>

          <div>
            <label class="mb-1.5 block text-sm font-medium text-slate-700">Initial Status</label>
            <select
              v-model="initialStatus"
              class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm"
            >
              <option value="pending">Pending (Submit)</option>
              <option value="draft">Draft (Save for later)</option>
            </select>
          </div>

          <div>
            <label class="mb-1.5 block text-sm font-medium text-slate-700">Assign Employee</label>
            <select
              v-model="assignedTo"
              class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm"
            >
              <option value="">Unassigned</option>
              <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                {{ emp.name }} ({{ emp.roles?.[0]?.name || 'Staff' }})
              </option>
            </select>
          </div>
        </div>
      </div>

      <!-- Step 5: Review & Submit -->
      <div v-else class="space-y-5">
        <h2 class="text-lg font-semibold text-slate-900">Step 5: Review & Submit</h2>

        <div class="grid grid-cols-1 gap-4 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-2">
          <div>
            <p class="text-xs text-slate-500">Customer</p>
            <p class="font-semibold text-slate-900">{{ selectedCustomer?.name || `#${customerId}` }}</p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Order Date</p>
            <p class="font-semibold text-slate-900">{{ orderDate }}</p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Initial Status / Priority</p>
            <p class="font-semibold capitalize text-slate-900">{{ initialStatus }} · {{ priority }}</p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Grand Total</p>
            <p class="font-bold text-blue-700">{{ formatCurrency(total) }}</p>
          </div>
        </div>

        <div class="overflow-x-auto rounded-lg border border-slate-200">
          <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
              <tr>
                <th class="px-4 py-3">Product</th>
                <th class="px-4 py-3">Qty</th>
                <th class="px-4 py-3">Line Total</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="(item, idx) in items" :key="idx">
                <td class="px-4 py-3">{{ getProduct(item.product_id)?.name || `Product #${item.product_id}` }}</td>
                <td class="px-4 py-3">{{ item.quantity }}</td>
                <td class="px-4 py-3 font-medium">{{ formatCurrency(lineTotal(item)) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="mt-6 flex items-center justify-between border-t border-slate-200 pt-5">
        <BaseButton
          v-if="currentStep > 1"
          variant="secondary"
          @click="prevStep"
        >
          ← Previous
        </BaseButton>
        <div v-else />

        <BaseButton v-if="currentStep < 5" @click="nextStep">
          Next Step →
        </BaseButton>
        <BaseButton
          v-else
          :loading="submitting"
          @click="submitOrder"
        >
          {{ submitting ? 'Creating Order...' : 'Submit Order' }}
        </BaseButton>
      </div>
    </div>
  </div>
</template>
