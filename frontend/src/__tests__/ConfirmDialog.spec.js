import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import ConfirmDialog from '../components/ui/ConfirmDialog.vue'

describe('ConfirmDialog', () => {
  it('renders message and emits confirm and cancel events', async () => {
    const wrapper = mount(ConfirmDialog, {
      props: {
        open: true,
        title: 'Delete Order',
        message: 'Are you sure?',
        confirmText: 'Delete',
      },
      global: {
        stubs: {
          Teleport: true,
        },
      },
    })

    expect(wrapper.text()).toContain('Delete Order')
    expect(wrapper.text()).toContain('Are you sure?')

    const buttons = wrapper.findAll('button')
    const cancelBtn = buttons.find((b) => b.text() === 'Cancel')
    const confirmBtn = buttons.find((b) => b.text() === 'Delete')

    await cancelBtn.trigger('click')
    await confirmBtn.trigger('click')

    expect(wrapper.emitted('cancel')).toHaveLength(1)
    expect(wrapper.emitted('confirm')).toHaveLength(1)
  })
})

