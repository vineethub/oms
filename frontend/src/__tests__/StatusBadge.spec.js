import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import StatusBadge from '../components/ui/StatusBadge.vue'

describe('StatusBadge', () => {
  it('capitalizes order status values and applies color classes', () => {
    const wrapper = mount(StatusBadge, {
      props: { value: 'completed' },
    })

    expect(wrapper.text()).toBe('Completed')
    expect(wrapper.classes()).toContain('bg-emerald-100')
  })

  it('applies priority styles when kind is priority', () => {
    const wrapper = mount(StatusBadge, {
      props: { value: 'urgent', kind: 'priority' },
    })

    expect(wrapper.text()).toBe('Urgent')
    expect(wrapper.classes()).toContain('bg-red-100')
  })
})

