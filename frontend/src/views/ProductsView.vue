<script setup>
import { ref, watch, onMounted } from 'vue'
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

const { canManageCatalog } = usePermissions()

const products = ref([])
const loading = ref(false)
const saving = ref(false)
const deleting = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const search = ref('')
const statusFilter = ref('')
const lowStockOnly = ref(false)

const showForm = ref(false)
const editingProduct = ref(null)
const selectedProduct = ref(null)
const productToDelete = ref(null)

const currentPage = ref(1)
const lastPage = ref(1)
const totalProducts = ref(0)
const from = ref(0)
const to = ref(0)

const emptyForm = () => ({
  name: '',
  sku: '',
  description: '',
  price: '',
  stock_quantity: 0,
  status: 'active',
})

const form = ref(emptyForm())

async function loadProducts(page = currentPage.value) {
  loading.value = true
  errorMessage.value = ''

  try {
    const response = await api.get('/organization/products', {
      params: {
        page,
        search: search.value || undefined,
        status: statusFilter.value || undefined,
        low_stock: lowStockOnly.value ? 1 : undefined,
      },
    })

    const paginator = response.data.data
    products.value = paginator.data ?? []
    currentPage.value = paginator.current_page
    lastPage.value = paginator.last_page
    totalProducts.value = paginator.total
    from.value = paginator.from ?? 0
    to.value = paginator.to ?? 0
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load products.'
  } finally {
    loading.value = false
  }
}

function openCreateForm() {
  editingProduct.value = null
  form.value = emptyForm()
  showForm.value = true
  errorMessage.value = ''
}

function openEditForm(product) {
  editingProduct.value = product
  form.value = {
    name: product.name ?? '',
    sku: product.sku ?? '',
    description: product.description ?? '',
    price: product.price ?? '',
    stock_quantity: product.stock_quantity ?? 0,
    status: product.status ?? 'active',
  }
  showForm.value = true
  errorMessage.value = ''
}

async function saveProduct() {
  errorMessage.value = ''

  if (!form.value.name.trim() || !form.value.sku.trim()) {
    errorMessage.value = 'Product name and SKU are required.'
    return
  }

  if (
    form.value.price === '' ||
    Number(form.value.price) < 0 ||
    !Number.isFinite(Number(form.value.price))
  ) {
    errorMessage.value = 'Please enter a valid price greater than or equal to zero.'
    return
  }

  saving.value = true
  try {
    const payload = {
      name: form.value.name.trim(),
      sku: form.value.sku.trim(),
      description: form.value.description || null,
      price: Number(form.value.price),
      status: form.value.status,
    }

    if (!editingProduct.value) {
      payload.stock_quantity = Number(form.value.stock_quantity || 0)
      await api.post('/organization/products', payload)
      successMessage.value = 'Product created successfully.'
      currentPage.value = 1
    } else {
      await api.put(`/organization/products/${editingProduct.value.id}`, payload)
      successMessage.value = 'Product updated successfully.'
    }

    showForm.value = false
    await loadProducts(currentPage.value)
  } catch (error) {
    const errors = error.response?.data?.errors
    errorMessage.value = errors
      ? Object.values(errors).flat().join(' ')
      : error.response?.data?.message || 'Unable to save product.'
  } finally {
    saving.value = false
  }
}

async function viewProduct(product) {
  errorMessage.value = ''
  try {
    const response = await api.get(`/organization/products/${product.id}`)
    selectedProduct.value = response.data.data
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to load product details.'
  }
}

async function deleteProduct() {
  if (!productToDelete.value) return
  deleting.value = true
  errorMessage.value = ''

  try {
    await api.delete(`/organization/products/${productToDelete.value.id}`)
    successMessage.value = 'Product deleted successfully.'
    productToDelete.value = null

    const page =
      products.value.length === 1 && currentPage.value > 1
        ? currentPage.value - 1
        : currentPage.value
    await loadProducts(page)
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Unable to delete product.'
    productToDelete.value = null
  } finally {
    deleting.value = false
  }
}

function formatPrice(price) {
  return Number(price || 0).toLocaleString('en-IN', {
    style: 'currency',
    currency: 'INR',
    maximumFractionDigits: 2,
  })
}

let searchTimer
watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    currentPage.value = 1
    loadProducts(1)
  }, 350)
})

watch([statusFilter, lowStockOnly], () => {
  currentPage.value = 1
  loadProducts(1)
})

onMounted(() => loadProducts())
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Products</h1>
        <p class="mt-1 text-sm text-slate-500">
          Search, filter, and manage product catalog & stock visibility.
        </p>
      </div>

      <BaseButton v-if="canManageCatalog" @click="openCreateForm">
        + Add Product
      </BaseButton>
    </div>

    <div
      v-if="successMessage"
      class="flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700"
    >
      <span>{{ successMessage }}</span>
      <button type="button" class="font-semibold" @click="successMessage = ''">×</button>
    </div>

    <ErrorState v-if="errorMessage" :message="errorMessage" @retry="loadProducts()" />

    <!-- Search & Filters -->
    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:flex-row sm:items-center">
      <input
        v-model="search"
        type="text"
        placeholder="Search by product name, SKU, or description..."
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
      <label class="flex items-center gap-2 text-sm text-slate-700">
        <input v-model="lowStockOnly" type="checkbox" class="rounded border-slate-300" />
        Low stock only (≤ 5)
      </label>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
      <SkeletonLoader v-if="loading" :rows="6" />

      <EmptyState
        v-else-if="products.length === 0"
        title="No products found."
        description="Try adjusting your filters or add a new product."
      />

      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr>
              <th class="px-5 py-3">Product</th>
              <th class="px-5 py-3">SKU</th>
              <th class="px-5 py-3">Price</th>
              <th class="px-5 py-3">Stock</th>
              <th class="px-5 py-3">Status</th>
              <th class="px-5 py-3 text-right">Actions</th>
            </tr>
          </thead>

          <tbody class="divide-y divide-slate-100">
            <tr v-for="product in products" :key="product.id" class="hover:bg-slate-50">
              <td class="px-5 py-4 font-medium text-slate-800">{{ product.name }}</td>
              <td class="px-5 py-4 text-slate-600">{{ product.sku }}</td>
              <td class="px-5 py-4 text-slate-700">{{ formatPrice(product.price) }}</td>
              <td class="px-5 py-4">
                <span
                  :class="[
                    'font-semibold',
                    Number(product.stock_quantity) <= 5 ? 'text-red-600' : 'text-slate-700',
                  ]"
                >
                  {{ product.stock_quantity ?? 0 }}
                </span>
              </td>
              <td class="px-5 py-4">
                <StatusBadge :value="product.status || 'active'" />
              </td>
              <td class="px-5 py-4 text-right">
                <div class="flex justify-end gap-3">
                  <button
                    type="button"
                    class="font-medium text-blue-600 hover:text-blue-800"
                    @click="viewProduct(product)"
                  >
                    View
                  </button>
                  <button
                    v-if="canManageCatalog"
                    type="button"
                    class="font-medium text-indigo-600 hover:text-indigo-800"
                    @click="openEditForm(product)"
                  >
                    Edit
                  </button>
                  <button
                    v-if="canManageCatalog"
                    type="button"
                    class="font-medium text-red-600 hover:text-red-800"
                    @click="productToDelete = product"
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
        :total="totalProducts"
        :current-page="currentPage"
        :last-page="lastPage"
        item-label="products"
        @change="loadProducts"
      />
    </div>

    <!-- Create / Edit Modal -->
    <BaseModal
      :open="showForm"
      :title="editingProduct ? 'Edit Product' : 'Add Product'"
      @close="showForm = false"
    >
      <form id="product-form" class="space-y-4" @submit.prevent="saveProduct">
        <BaseInput v-model="form.name" label="Name" required placeholder="Product name" />
        <BaseInput v-model="form.sku" label="SKU" required placeholder="SKU-001" />
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <BaseInput
            v-model="form.price"
            label="Price"
            type="number"
            min="0"
            step="0.01"
            required
          />
          <BaseInput
            v-if="!editingProduct"
            v-model="form.stock_quantity"
            label="Initial Stock"
            type="number"
            min="0"
          />
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-medium text-slate-700">Description</label>
          <textarea
            v-model="form.description"
            rows="2"
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm"
            placeholder="Product description"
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
        <BaseButton type="submit" form="product-form" :loading="saving">
          {{ editingProduct ? 'Update Product' : 'Create Product' }}
        </BaseButton>
      </template>
    </BaseModal>

    <!-- View Modal -->
    <BaseModal
      :open="!!selectedProduct"
      :title="selectedProduct?.name || 'Product Details'"
      @close="selectedProduct = null"
    >
      <div v-if="selectedProduct" class="space-y-3 text-sm">
        <div class="flex justify-between">
          <span class="text-slate-500">SKU</span>
          <span class="font-medium text-slate-900">{{ selectedProduct.sku }}</span>
        </div>
        <div class="flex justify-between">
          <span class="text-slate-500">Price</span>
          <span class="font-medium text-slate-900">{{ formatPrice(selectedProduct.price) }}</span>
        </div>
        <div class="flex justify-between">
          <span class="text-slate-500">Available Stock</span>
          <span class="font-medium text-slate-900">{{ selectedProduct.stock_quantity }}</span>
        </div>
        <div class="flex justify-between">
          <span class="text-slate-500">Status</span>
          <StatusBadge :value="selectedProduct.status" />
        </div>
        <div v-if="selectedProduct.description" class="border-t border-slate-100 pt-3">
          <p class="text-xs text-slate-500">Description</p>
          <p class="mt-1 text-slate-700">{{ selectedProduct.description }}</p>
        </div>
      </div>
    </BaseModal>

    <ConfirmDialog
      :open="!!productToDelete"
      title="Delete Product"
      :message="`Delete product ${productToDelete?.name}?`"
      confirm-text="Delete"
      :loading="deleting"
      @confirm="deleteProduct"
      @cancel="productToDelete = null"
    />
  </div>
</template>
