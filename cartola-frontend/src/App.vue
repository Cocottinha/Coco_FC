<script setup>
import { ref, onMounted } from 'vue'
import { useAuthStore } from '@/stores/auth'
import AppNavbar from '@/components/NavBar.vue'
import BadgeCustomizerModal from '@/components/BadgeCustomizerModal.vue'

const auth = useAuthStore()
const showBadgeModal = ref(false)

onMounted(() => {
  if (auth.isAuthenticated) {
    auth.fetchMe()
  }
})
</script>

<template>
  <div class="min-h-screen flex flex-col bg-slate-950 text-slate-100">
    <!-- Barra de Navegação Responsiva -->
    <AppNavbar @open-badge-modal="showBadgeModal = true" />

    <!-- Conteúdo Principal (com espaçamento inferior no mobile para a bottom bar) -->
    <main class="flex-1 pb-16 md:pb-0">
      <RouterView />
    </main>

    <!-- Modal de Personalização do Escudo -->
    <BadgeCustomizerModal v-model="showBadgeModal" />
  </div>
</template>