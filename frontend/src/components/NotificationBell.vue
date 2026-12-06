<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { Bell } from '@lucide/vue'
import api from '../services/api'

const router = useRouter()

const open = ref(false)
const loading = ref(false)
const notifications = ref([])
const unreadCount = ref(0)
const dropdownRef = ref(null)

async function fetchNotifications() {
  loading.value = true
  try {
    const response = await api.get('/organization/notifications', {
      params: { per_page: 10 },
    })
    const payload = response.data.data
    unreadCount.value = payload.unread_count ?? 0
    notifications.value = payload.notifications?.data ?? []
  } catch (error) {
    console.error('Failed to load notifications:', error)
  } finally {
    loading.value = false
  }
}

async function markAsRead(notification) {
  if (!notification.is_read) {
    try {
      await api.patch(`/organization/notifications/${notification.id}/read`)
      notification.is_read = true
      unreadCount.value = Math.max(0, unreadCount.value - 1)
    } catch (error) {
      console.error('Failed to mark notification read:', error)
    }
  }

  if (notification.order_id) {
    open.value = false
    router.push(`/orders/${notification.order_id}`)
  }
}

async function markAllRead() {
  try {
    await api.patch('/organization/notifications/read-all')
    notifications.value = notifications.value.map((n) => ({ ...n, is_read: true }))
    unreadCount.value = 0
  } catch (error) {
    console.error('Failed to mark all notifications read:', error)
  }
}

function toggleDropdown() {
  open.value = !open.value
  if (open.value) {
    fetchNotifications()
  }
}

function handleClickOutside(event) {
  if (dropdownRef.value && !dropdownRef.value.contains(event.target)) {
    open.value = false
  }
}

function formatTime(value) {
  if (!value) return ''
  return new Date(value).toLocaleString('en-IN', {
    dateStyle: 'short',
    timeStyle: 'short',
  })
}

let pollInterval
onMounted(() => {
  fetchNotifications()
  pollInterval = setInterval(fetchNotifications, 60000)
  document.addEventListener('click', handleClickOutside)
})

onUnmounted(() => {
  clearInterval(pollInterval)
  document.removeEventListener('click', handleClickOutside)
})
</script>

<template>
  <div ref="dropdownRef" class="relative">
    <button
      type="button"
      class="relative rounded-lg p-2 text-slate-600 hover:bg-slate-100"
      aria-label="Notifications"
      @click="toggleDropdown"
    >
      <Bell class="h-5 w-5" />
      <span
        v-if="unreadCount > 0"
        class="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white"
      >
        {{ unreadCount > 9 ? '9+' : unreadCount }}
      </span>
    </button>

    <div
      v-if="open"
      class="absolute right-0 z-40 mt-2 w-80 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg sm:w-96"
    >
      <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
        <span class="text-sm font-semibold text-slate-900">
          Notifications ({{ unreadCount }} unread)
        </span>
        <button
          v-if="unreadCount > 0"
          type="button"
          class="text-xs font-medium text-blue-600 hover:text-blue-700"
          @click="markAllRead"
        >
          Mark all as read
        </button>
      </div>

      <div class="max-h-80 overflow-y-auto divide-y divide-slate-100">
        <div v-if="loading && notifications.length === 0" class="p-4 text-center text-xs text-slate-500">
          Loading notifications...
        </div>
        <div v-else-if="notifications.length === 0" class="p-6 text-center text-sm text-slate-500">
          You're all caught up!
        </div>
        <button
          v-for="item in notifications"
          :key="item.id"
          type="button"
          :class="[
            'block w-full px-4 py-3 text-left transition hover:bg-slate-50',
            item.is_read ? 'bg-white' : 'bg-blue-50/50',
          ]"
          @click="markAsRead(item)"
        >
          <div class="flex items-start justify-between gap-2">
            <p class="text-xs font-semibold text-slate-800">{{ item.title }}</p>
            <span v-if="!item.is_read" class="mt-1 h-2 w-2 shrink-0 rounded-full bg-blue-600" />
          </div>
          <p class="mt-1 text-xs text-slate-600">{{ item.message }}</p>
          <p class="mt-1 text-[11px] text-slate-400">{{ formatTime(item.created_at) }}</p>
        </button>
      </div>
    </div>
  </div>
</template>

