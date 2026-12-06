<script setup>
import BaseButton from './BaseButton.vue'

defineProps({
  message: {
    type: String,
    default: 'Unable to load data.',
  },
  retryable: {
    type: Boolean,
    default: true,
  },
})

defineEmits(['retry'])
</script>

<template>
  <div class="rounded-xl border border-red-200 bg-red-50 p-5 text-red-700">
    <p class="text-sm font-medium">{{ message }}</p>
    <BaseButton
      v-if="retryable"
      variant="secondary"
      size="sm"
      class="mt-3"
      @click="$emit('retry')"
    >
      Try again
    </BaseButton>
  </div>
</template>

