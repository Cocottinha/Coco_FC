<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { Trophy } from 'lucide-vue-next'

const auth = useAuthStore()
const router = useRouter()

const mode = ref('login') // 'login' | 'register'
const loading = ref(false)
const errorMsg = ref('')

const form = ref({
  name: '',
  email: 'lucas@cocofc.com',
  password: 'password123',
  password_confirmation: '',
  team_name: '',
})

async function submit() {
  loading.value = true
  errorMsg.value = ''

  try {
    if (mode.value === 'login') {
      await auth.login({
        email: form.value.email,
        password: form.value.password,
      })
    } else {
      await auth.register(form.value)
    }
    router.push({ name: 'lineup' })
  } catch (err) {
    const errors = err.response?.data?.errors
    if (errors) {
      errorMsg.value = Object.values(errors).flat()[0]
    } else {
      errorMsg.value = err.response?.data?.message || 'Erro ao autenticar.'
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="min-h-screen flex items-center justify-center px-4">
    <div class="w-full max-w-md bg-slate-900 border border-slate-800 rounded-2xl p-8 shadow-xl">
      <div class="flex flex-col items-center mb-6">
        <div class="w-12 h-12 rounded-xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center mb-3">
          <Trophy class="w-7 h-7" />
        </div>
        <h1 class="text-2xl font-bold">CocoFC Fantasy</h1>
        <p class="text-sm text-slate-400">Escale seu time e dispute ligas da Série A</p>
      </div>

      <!-- Abas Login / Cadastro -->
      <div class="grid grid-cols-2 bg-slate-950 p-1 rounded-xl mb-6 border border-slate-800">
        <button
          type="button"
          @click="mode = 'login'; errorMsg = ''"
          :class="mode === 'login' ? 'bg-slate-800 text-white' : 'text-slate-400'"
          class="py-2 text-sm font-medium rounded-lg transition cursor-pointer"
        >
          Entrar
        </button>
        <button
          type="button"
          @click="mode = 'register'; errorMsg = ''; form.email = ''; form.password = ''"
          :class="mode === 'register' ? 'bg-slate-800 text-white' : 'text-slate-400'"
          class="py-2 text-sm font-medium rounded-lg transition cursor-pointer"
        >
          Criar Conta
        </button>
      </div>

      <div
        v-if="errorMsg"
        class="mb-4 p-3 rounded-lg bg-rose-500/15 border border-rose-500/30 text-rose-300 text-sm"
      >
        {{ errorMsg }}
      </div>

      <form @submit.prevent="submit" class="space-y-4">
        <template v-if="mode === 'register'">
          <div>
            <label class="block text-xs font-medium text-slate-400 mb-1">Seu Nome</label>
            <input
              v-model="form.name"
              type="text"
              required
              placeholder="Ex: Lucas Cotta"
              class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 focus:border-emerald-500 focus:outline-none text-sm"
            />
          </div>

          <div>
            <label class="block text-xs font-medium text-slate-400 mb-1">Nome do seu Time (inicia com C$ 100)</label>
            <input
              v-model="form.team_name"
              type="text"
              required
              placeholder="Ex: Coco FC"
              class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 focus:border-emerald-500 focus:outline-none text-sm"
            />
          </div>
        </template>

        <div>
          <label class="block text-xs font-medium text-slate-400 mb-1">E-mail</label>
          <input
            v-model="form.email"
            type="email"
            required
            class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 focus:border-emerald-500 focus:outline-none text-sm"
          />
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-400 mb-1">Senha</label>
          <input
            v-model="form.password"
            type="password"
            required
            class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 focus:border-emerald-500 focus:outline-none text-sm"
          />
        </div>

        <div v-if="mode === 'register'">
          <label class="block text-xs font-medium text-slate-400 mb-1">Confirmar Senha</label>
          <input
            v-model="form.password_confirmation"
            type="password"
            required
            class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 focus:border-emerald-500 focus:outline-none text-sm"
          />
        </div>

        <button
          type="submit"
          :disabled="loading"
          class="w-full py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-50 text-slate-950 font-semibold text-sm transition cursor-pointer"
        >
          {{ loading ? 'Aguarde...' : mode === 'login' ? 'Entrar no Jogo' : 'Criar Time e Jogar' }}
        </button>
      </form>
    </div>
  </div>
</template>