<script setup>
defineProps({
  title: {
    type: String,
    default: 'No records found.',
  },
  description: {
    type: String,
    default: 'Try adjusting your search or filters.',
  },
})
</script>

<template>
  <div class="px-6 py-12 text-center">
    <p class="text-base font-semibold text-slate-700">{{ title }}</p>
    <p v-if="description" class="mt-1 text-sm text-slate-500">{{ description }}</p>
    <div v-if="$slots.action" class="mt-4">
      <slot name="action" />
    </div>
  </div>
</template>

