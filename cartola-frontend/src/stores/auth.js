import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/services/api'

export const useAuthStore = defineStore('auth', () => {
  const user = ref(JSON.parse(localStorage.getItem('cocofc_user') || 'null'))
  const token = ref(localStorage.getItem('cocofc_token') || null)

  const isAuthenticated = computed(() => !!token.value)
  const isAdmin = computed(() => !!user.value?.is_admin)
  const team = computed(() => user.value?.fantasy_team || null)

  function setSession(userData, authToken) {
    user.value = userData
    token.value = authToken
    localStorage.setItem('cocofc_user', JSON.stringify(userData))
    localStorage.setItem('cocofc_token', authToken)
  }

  async function login(credentials) {
    const { data } = await api.post('/auth/login', credentials)
    setSession(data.user, data.token)
    return data
  }

  async function register(payload) {
    const { data } = await api.post('/auth/register', payload)
    setSession(data.user, data.token)
    return data
  }

  async function fetchMe() {
    if (!token.value) return
    const { data } = await api.get('/auth/me')
    user.value = data.user
    localStorage.setItem('cocofc_user', JSON.stringify(data.user))
  }

  async function logout() {
    try {
      await api.post('/auth/logout')
    } finally {
      user.value = null
      token.value = null
      localStorage.removeItem('cocofc_user')
      localStorage.removeItem('cocofc_token')
    }
  }

  return {
    user,
    token,
    isAuthenticated,
    isAdmin,
    team,
    login,
    register,
    fetchMe,
    logout,
  }
})