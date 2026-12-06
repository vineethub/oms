
import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '../services/api'

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null)
  const token = ref(localStorage.getItem('oms_token'))

  const isAuthenticated = computed(() => !!token.value)

  async function login(credentials) {
    const response = await api.post('/login', credentials)

    const data = response.data.data

    token.value = data.token
    user.value = data.user

    localStorage.setItem('oms_token', data.token)

    return data
  }

  async function logout() {
    try {
      if (token.value) {
        await api.post('/logout')
      }
    } finally {
      clearAuth()
    }
  }

  async function fetchUser() {
    if (!token.value) return null

    const response = await api.get('/user')

    user.value = response.data

    return user.value
  }

  function clearAuth() {
    localStorage.removeItem('oms_token')
    token.value = null
    user.value = null
  }

  return {
    user,
    token,
    isAuthenticated,
    login,
    logout,
    fetchUser,
    clearAuth,
  }
})
