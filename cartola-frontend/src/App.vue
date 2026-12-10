<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { Shield, Trophy, Users, Settings, LogOut, Coins, Pencil } from 'lucide-vue-next'
import TeamBadge from '@/components/TeamBadge.vue'
import BadgeCustomizerModal from '@/components/BadgeCustomizerModal.vue'

const auth = useAuthStore()
const router = useRouter()
const showBadgeModal = ref(false)

onMounted(() => {
  if (auth.isAuthenticated) {
    auth.fetchMe()
  }
})

async function handleLogout() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="min-h-screen flex flex-col bg-slate-950 text-slate-100">
    <!-- Barra de Navegação -->
    <header
      v-if="auth.isAuthenticated"
      class="sticky top-0 z-30 border-b border-slate-800 bg-slate-900/90 backdrop-blur"
    >
      <div class="max-w-7xl mx-auto px-4 h-16 flex items-center justify-between">
        <!-- Logo e Links -->
        <div class="flex items-center gap-6">
          <RouterLink to="/" class="flex items-center gap-2 font-bold text-lg text-emerald-400">
            <Trophy class="w-6 h-6" />
            <span>CocoFC</span>
          </RouterLink>

          <nav class="flex items-center gap-1 sm:gap-2 text-sm font-medium">
            <RouterLink
              to="/"
              class="px-3 py-2 rounded-lg transition hover:bg-slate-800 flex items-center gap-1.5"
              active-class="bg-emerald-500/15 text-emerald-400"
            >
              <Shield class="w-4 h-4" />
              <span>Escalação</span>
            </RouterLink>

            <RouterLink
              to="/ligas"
              class="px-3 py-2 rounded-lg transition hover:bg-slate-800 flex items-center gap-1.5"
              active-class="bg-emerald-500/15 text-emerald-400"
            >
              <Users class="w-4 h-4" />
              <span>Ligas</span>
            </RouterLink>

            <RouterLink
              v-if="auth.isAdmin"
              to="/admin"
              class="px-3 py-2 rounded-lg transition hover:bg-slate-800 flex items-center gap-1.5"
              active-class="bg-amber-500/15 text-amber-400"
            >
              <Settings class="w-4 h-4" />
              <span>Admin</span>
            </RouterLink>
          </nav>
        </div>

        <!-- Escudo do Time, Patrimônio e Perfil -->
        <div class="flex items-center gap-3">
          <button
            v-if="auth.team"
            type="button"
            @click="showBadgeModal = true"
            title="Clique para personalizar escudo e nome do time"
            class="flex items-center gap-2.5 bg-slate-800/80 hover:bg-slate-800 border border-slate-700 hover:border-emerald-500/50 px-3 py-1.5 rounded-xl text-sm transition cursor-pointer group"
          >
            <TeamBadge
              :config="auth.team.badge_config"
              :team-name="auth.team.name"
              :size="28"
            />
            <span class="hidden sm:inline font-medium text-slate-200 group-hover:text-white">
              {{ auth.team.name }}
            </span>
            <Pencil class="w-3.5 h-3.5 text-slate-400 group-hover:text-emerald-400 hidden sm:inline" />
            <span class="text-slate-600 hidden sm:inline">|</span>
            <span class="flex items-center gap-1 font-semibold text-emerald-400">
              <Coins class="w-4 h-4" />
              C$ {{ Number(auth.team.patrimony).toFixed(2) }}
            </span>
          </button>

          <button
            @click="handleLogout"
            title="Sair"
            class="p-2 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-slate-800 transition cursor-pointer"
          >
            <LogOut class="w-5 h-5" />
          </button>
        </div>
      </div>
    </header>

    <!-- Conteúdo Principal -->
    <main class="flex-1">
      <RouterView />
    </main>

    <!-- Modal de Personalização do Escudo -->
    <BadgeCustomizerModal v-model="showBadgeModal" />
  </div>
</template>