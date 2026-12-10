<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import api from '../services/api'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue'])

const history = ref([])
const selectedRoundId = ref(null)
const loading = ref(false)

const close = () => emit('update:modelValue', false)

const fetchHistory = async () => {
  loading.value = true
  try {
    const { data } = await api.get('/lineup/history')
    history.value = data.history || []
    if (history.value.length > 0 && !selectedRoundId.value) {
      selectedRoundId.value = history.value[0].round.id
    }
  } finally {
    loading.value = false
  }
}

watch(
  () => props.modelValue,
  (isOpen) => {
    if (isOpen) {
      fetchHistory()
    }
  }
)

const handleKeydown = (e) => {
  if (e.key === 'Escape' && props.modelValue) {
    close()
  }
}

onMounted(() => window.addEventListener('keydown', handleKeydown))
onUnmounted(() => window.removeEventListener('keydown', handleKeydown))

const currentEntry = computed(
  () => history.value.find((h) => h.round.id === selectedRoundId.value) || null
)

const positionOrder = { GOL: 1, LAT: 2, ZAG: 3, MEI: 4, ATA: 5, TEC: 6 }

const sortedPlayers = computed(() => {
  if (!currentEntry.value) return []
  return [...currentEntry.value.players].sort(
    (a, b) => (positionOrder[a.position] || 9) - (positionOrder[b.position] || 9)
  )
})

const formatScouts = (scouts) => {
  if (!scouts || Object.keys(scouts).length === 0) return 'Sem scouts registrados'
  return Object.entries(scouts)
    .filter(([, qty]) => Number(qty) !== 0)
    .map(([code, qty]) => `${qty} ${code}`)
    .join(' · ')
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="modelValue"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm"
      @click.self="close"
    >
      <div
        class="bg-slate-900 border border-slate-700/80 rounded-2xl w-full max-w-3xl max-h-[88vh] flex flex-col shadow-2xl overflow-hidden"
      >
        <!-- Cabeçalho do Modal -->
        <div class="px-6 py-4 bg-slate-950/60 border-b border-slate-800 flex items-center justify-between gap-4">
          <div>
            <h2 class="text-lg font-bold text-white">Histórico de Escalações</h2>
            <p class="text-xs text-slate-400">Consulte seus times escalados e a pontuação em rodadas anteriores</p>
          </div>

          <button
            type="button"
            @click="close"
            class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white flex items-center justify-center transition"
            title="Fechar (ESC)"
          >
            ✕
          </button>
        </div>

        <!-- Barra de Seleção de Rodada -->
        <div v-if="!loading && history.length > 0" class="px-6 py-3 bg-slate-900 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3">
          <div class="flex items-center gap-2">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Rodada:</span>
            <select
              v-model="selectedRoundId"
              class="bg-slate-800 border border-slate-700 text-white text-sm rounded-xl px-3.5 py-2 focus:outline-none focus:border-emerald-500"
            >
              <option v-for="item in history" :key="item.round.id" :value="item.round.id">
                {{ item.round.name }} — {{ item.total_points.toFixed(2) }} pts ({{ item.round.status.replace('_', ' ') }})
              </option>
            </select>
          </div>

          <div v-if="currentEntry" class="flex items-center gap-4 text-sm">
            <span class="text-slate-400">
              Esquema: <strong class="text-white">{{ currentEntry.formation }}</strong>
            </span>
            <span class="text-slate-400">
              Custo: <strong class="text-emerald-400">C$ {{ currentEntry.total_cost.toFixed(2) }}</strong>
            </span>
            <span class="px-3 py-1 rounded-lg bg-amber-500/15 border border-amber-500/30 text-amber-300 font-bold">
              {{ currentEntry.total_points.toFixed(2) }} pts
            </span>
          </div>
        </div>

        <!-- Corpo Rolável -->
        <div class="p-6 overflow-y-auto flex-1">
          <div v-if="loading" class="py-12 text-center text-slate-400">
            Carregando histórico...
          </div>

          <div v-else-if="!currentEntry" class="py-12 text-center text-slate-400">
            Você ainda não possui escalações salvas em rodadas anteriores.
          </div>

          <div v-else class="divide-y divide-slate-800/80 border border-slate-800 rounded-xl overflow-hidden bg-slate-950/40">
            <div
              v-for="player in sortedPlayers"
              :key="player.id"
              class="px-4 py-3 flex items-center justify-between gap-3 hover:bg-slate-800/40 transition"
            >
              <div class="flex items-center gap-3 min-w-0">
                <span class="text-[11px] font-bold px-2 py-1 rounded bg-slate-800 text-slate-300 w-10 text-center shrink-0">
                  {{ player.position }}
                </span>

                <img
                  v-if="player.club?.badge_url"
                  :src="player.club.badge_url"
                  :alt="player.club.short_name"
                  class="w-6 h-6 object-contain shrink-0"
                />

                <div class="min-w-0">
                  <div class="flex items-center gap-2">
                    <span class="text-sm font-semibold text-white truncate">{{ player.name }}</span>
                    <span
                      v-if="player.is_captain"
                      class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-300 border border-amber-500/40 shrink-0"
                    >
                      Capitão 1.5x
                    </span>
                  </div>
                  <p class="text-xs text-slate-400 truncate">
                    {{ player.club?.short_name }} · {{ formatScouts(player.scouts) }}
                  </p>
                </div>
              </div>

              <div class="text-right shrink-0">
                <p
                  class="text-sm font-bold"
                  :class="player.points > 0 ? 'text-emerald-400' : player.points < 0 ? 'text-rose-400' : 'text-slate-400'"
                >
                  {{ player.points.toFixed(2) }} pts
                </p>
                <p v-if="player.is_captain" class="text-[10px] text-slate-400">
                  Base: {{ player.raw_points.toFixed(2) }}
                </p>
              </div>
            </div>
          </div>
        </div>

        <!-- Rodapé -->
        <div class="px-6 py-3 bg-slate-950/60 border-t border-slate-800 flex justify-end">
          <button
            type="button"
            @click="close"
            class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-sm font-semibold text-white transition"
          >
            Fechar
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>