<script setup>
import { computed } from 'vue'

const props = defineProps({
  value: {
    type: String,
    required: true,
  },
  kind: {
    type: String,
    default: 'status',
  },
})

const normalized = computed(() => String(props.value || '').toLowerCase())

const badgeClasses = computed(() => {
  if (props.kind === 'priority') {
    return {
      low: 'bg-slate-100 text-slate-600',
      normal: 'bg-blue-50 text-blue-700',
      high: 'bg-orange-100 text-orange-700',
      urgent: 'bg-red-100 text-red-700',
    }[normalized.value] || 'bg-slate-100 text-slate-600'
  }

  return {
    draft: 'bg-slate-100 text-slate-700',
    pending: 'bg-amber-100 text-amber-800',
    confirmed: 'bg-blue-100 text-blue-700',
    processing: 'bg-indigo-100 text-indigo-700',
    ready: 'bg-purple-100 text-purple-700',
    completed: 'bg-emerald-100 text-emerald-700',
    cancelled: 'bg-red-100 text-red-700',
    active: 'bg-emerald-100 text-emerald-700',
    inactive: 'bg-slate-100 text-slate-600',
  }[normalized.value] || 'bg-slate-100 text-slate-700'
})

const label = computed(() => {
  if (!props.value) return '—'
  return props.value.charAt(0).toUpperCase() + props.value.slice(1)
})
</script>

<template>
  <span :class="['inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold', badgeClasses]">
    {{ label }}
  </span>
</template>

