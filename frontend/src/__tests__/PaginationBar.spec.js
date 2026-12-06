import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import PaginationBar from '../components/ui/PaginationBar.vue'

describe('PaginationBar', () => {
  it('displays pagination summary and emits change on Next click', async () => {
    const wrapper = mount(PaginationBar, {
      props: {
        from: 1,
        to: 10,
        total: 25,
        currentPage: 1,
        lastPage: 3,
        itemLabel: 'orders',
      },
    })

    expect(wrapper.text()).toContain('Showing 1–10 of 25 orders')
    expect(wrapper.text()).toContain('Page 1 of 3')

    const buttons = wrapper.findAll('button')
    expect(buttons[0].attributes('disabled')).toBeDefined()
    expect(buttons[1].attributes('disabled')).toBeUndefined()

    await buttons[1].trigger('click')
    expect(wrapper.emitted('change')).toEqual([[2]])
  })
})

