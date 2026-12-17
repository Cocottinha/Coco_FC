<script setup>
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { Shield, Users, Settings, LogOut, Coins, Pencil } from 'lucide-vue-next'
import TeamBadge from '@/components/TeamBadge.vue'
import CocoLogo from '@/components/CocoLogo.vue'
const emit = defineEmits(['open-badge-modal'])

const auth = useAuthStore()
const router = useRouter()

async function handleLogout() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <header
    v-if="auth.isAuthenticated"
    class="sticky top-0 z-30 border-b border-slate-800 bg-slate-900/95 backdrop-blur"
  >
    <div class="max-w-7xl mx-auto px-2.5 sm:px-4 h-14 sm:h-16 flex items-center justify-between gap-1.5 sm:gap-4">
      <!-- Logo e Links -->
      <div class="flex items-center gap-2 sm:gap-6 min-w-0">
        <RouterLink
          to="/"
          class="flex items-center gap-1.5 sm:gap-2 font-bold text-base sm:text-lg text-emerald-400 shrink-0"
        >
          <CocoLogo class="w-8 h-6 sm:w-9 sm:h-7" />
          <span class="hidden xs:inline sm:inline">CocoFC</span>
        </RouterLink>

        <nav class="flex items-center gap-1 sm:gap-2 text-xs sm:text-sm font-medium">
          <RouterLink
            to="/"
            title="Escalação"
            class="px-2 sm:px-3 py-1.5 sm:py-2 rounded-lg transition hover:bg-slate-800 flex items-center gap-1.5"
            active-class="bg-emerald-500/15 text-emerald-400"
          >
            <Shield class="w-4 h-4 shrink-0" />
            <span class="hidden sm:inline">Escalação</span>
          </RouterLink>

          <RouterLink
            to="/ligas"
            title="Ligas"
            class="px-2 sm:px-3 py-1.5 sm:py-2 rounded-lg transition hover:bg-slate-800 flex items-center gap-1.5"
            active-class="bg-emerald-500/15 text-emerald-400"
          >
            <Users class="w-4 h-4 shrink-0" />
            <span>Ligas</span>
          </RouterLink>

          <RouterLink
            v-if="auth.isAdmin"
            to="/admin"
            title="Admin"
            class="px-2 sm:px-3 py-1.5 sm:py-2 rounded-lg transition hover:bg-slate-800 flex items-center gap-1.5"
            active-class="bg-amber-500/15 text-amber-400"
          >
            <Settings class="w-4 h-4 shrink-0" />
            <span class="hidden sm:inline">Admin</span>
          </RouterLink>
        </nav>
      </div>

      <!-- Escudo do Time, Patrimônio e Sair -->
      <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
        <button
          v-if="auth.team"
          type="button"
          @click="emit('open-badge-modal')"
          title="Clique para personalizar escudo e nome do time"
          class="flex items-center gap-1.5 sm:gap-2.5 bg-slate-800/80 hover:bg-slate-800 border border-slate-700 hover:border-emerald-500/50 px-2 sm:px-3 py-1 sm:py-1.5 rounded-xl text-xs sm:text-sm transition cursor-pointer group"
        >
          <TeamBadge
            :config="auth.team.badge_config"
            :team-name="auth.team.name"
            :size="24"
            class="shrink-0"
          />
          <span class="hidden md:inline font-medium text-slate-200 group-hover:text-white truncate max-w-[140px]">
            {{ auth.team.name }}
          </span>
          <Pencil class="w-3.5 h-3.5 text-slate-400 group-hover:text-emerald-400 hidden md:inline shrink-0" />
          <span class="text-slate-600 hidden md:inline">|</span>
          <span class="flex items-center gap-1 font-semibold text-emerald-400 whitespace-nowrap">
            <Coins class="w-3.5 h-3.5 sm:w-4 sm:h-4 shrink-0" />
            <span>C$ {{ Number(auth.team.patrimony).toFixed(2) }}</span>
          </span>
        </button>

        <button
          @click="handleLogout"
          title="Sair"
          class="p-1.5 sm:p-2 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-slate-800 transition cursor-pointer"
        >
          <LogOut class="w-4 h-4 sm:w-5 sm:h-5" />
        </button>
      </div>
    </div>
  </header>
</template>