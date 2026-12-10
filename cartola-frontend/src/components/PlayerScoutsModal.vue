<script setup>
import { ref, watch, onMounted, onUnmounted } from 'vue'
import api from '../services/api'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  playerId: {
    type: [Number, null],
    default: null,
  },
  initialRoundId: {
    type: [Number, null],
    default: null,
  },
})

const emit = defineEmits(['update:modelValue'])

const loading = ref(false)
const details = ref(null)
const activeRoundId = ref(null)

const close = () => emit('update:modelValue', false)

const loadPlayerScouts = async (roundId = null) => {
  if (!props.playerId) return
  loading.value = true
  try {
    const params = roundId ? { round_id: roundId } : {}
    const { data } = await api.get(`/market/players/${props.playerId}/scouts`, { params })
    details.value = data
    activeRoundId.value = data.round?.id ?? roundId
  } finally {
    loading.value = false
  }
}

watch(
  () => [props.modelValue, props.playerId],
  ([isOpen, newPlayerId]) => {
    if (isOpen && newPlayerId) {
      details.value = null
      loadPlayerScouts(props.initialRoundId)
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

const formatSigned = (val) => {
  const num = Number(val)
  return num > 0 ? `+${num.toFixed(1)}` : num.toFixed(1)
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
        class="bg-slate-900 border border-slate-700/80 rounded-2xl w-full max-w-lg max-h-[88vh] flex flex-col shadow-2xl overflow-hidden"
      >
        <!-- Cabeçalho -->
        <div class="px-6 py-4 bg-slate-950/60 border-b border-slate-800 flex items-center justify-between gap-4">
          <div v-if="details?.player" class="flex items-center gap-3 min-w-0">
            <img
              v-if="details.player.club?.badge_url"
              :src="details.player.club.badge_url"
              :alt="details.player.club.short_name"
              class="w-10 h-10 object-contain shrink-0"
            />
            <div class="min-w-0">
              <div class="flex items-center gap-2">
                <span class="text-[11px] font-bold px-2 py-0.5 rounded bg-slate-800 text-emerald-400">
                  {{ details.player.position }}
                </span>
                <h3 class="text-lg font-bold text-white truncate">{{ details.player.name }}</h3>
              </div>
              <p class="text-xs text-slate-400">
                {{ details.player.club?.name }} · Preço: <strong class="text-slate-200">C$ {{ details.player.price.toFixed(2) }}</strong> · Média: <strong class="text-slate-200">{{ details.player.average_points.toFixed(2) }}</strong>
              </p>
            </div>
          </div>
          <div v-else class="text-sm font-semibold text-slate-300">Ficha do Atleta</div>

          <button
            type="button"
            @click="close"
            class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white flex items-center justify-center transition shrink-0"
          >
            ✕
          </button>
        </div>

        <!-- Conteúdo -->
        <div class="p-6 overflow-y-auto space-y-5 flex-1">
          <div v-if="loading" class="py-10 text-center text-slate-400">
            Carregando scouts do atleta...
          </div>

          <template v-else-if="details">
            <!-- Seletor rápido das últimas rodadas do atleta -->
            <div v-if="details.recent_stats?.length > 0" class="flex items-center gap-2 overflow-x-auto pb-1">
              <button
                v-for="r in details.recent_stats"
                :key="r.round_id"
                type="button"
                @click="loadPlayerScouts(r.round_id)"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition shrink-0"
                :class="
                  activeRoundId === r.round_id
                    ? 'bg-emerald-500/20 border-emerald-500 text-emerald-300'
                    : 'bg-slate-800/80 border-slate-700 text-slate-400 hover:text-white'
                "
              >
                {{ r.round_name }} ({{ r.points.toFixed(1) }})
              </button>
            </div>

            <!-- Card de Pontuação na Rodada -->
            <div class="bg-slate-950/60 border border-slate-800 rounded-xl p-4 flex items-center justify-between">
              <div>
                <span class="text-xs uppercase tracking-wider text-slate-400 font-semibold">
                  {{ details.round?.name || 'Última Rodada' }}
                </span>
                <p class="text-xs text-slate-500 mt-0.5">
                  {{ details.played ? 'Entrou em campo' : 'Não atuou nesta rodada' }}
                </p>
              </div>
              <div
                class="text-2xl font-extrabold"
                :class="
                  details.total_points > 0
                    ? 'text-emerald-400'
                    : details.total_points < 0
                      ? 'text-rose-400'
                      : 'text-slate-400'
                "
              >
                {{ details.total_points.toFixed(2) }} pts
              </div>
            </div>

            <!-- Tabela de Quebra dos Scouts -->
            <div>
              <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2.5">
                Detalhamento de Scouts
              </h4>

              <div
                v-if="!details.breakdown || details.breakdown.length === 0"
                class="bg-slate-950/40 border border-slate-800 rounded-xl p-6 text-center text-sm text-slate-400"
              >
                Nenhum scout registrado para este atleta nesta rodada.
              </div>

              <div v-else class="divide-y divide-slate-800/80 border border-slate-800 rounded-xl overflow-hidden bg-slate-950/40">
                <div
                  v-for="item in details.breakdown"
                  :key="item.code"
                  class="px-4 py-3 flex items-center justify-between text-sm"
                >
                  <div class="flex items-center gap-2.5">
                    <span class="text-[11px] font-bold px-2 py-0.5 rounded bg-slate-800 text-slate-300 w-9 text-center">
                      {{ item.code }}
                    </span>
                    <span class="text-slate-200 font-medium">
                      {{ item.quantity }} {{ item.label }}
                    </span>
                    <span class="text-xs text-slate-500">
                      ({{ formatSigned(item.unit_weight) }} cada)
                    </span>
                  </div>

                  <span
                    class="font-bold"
                    :class="item.points > 0 ? 'text-emerald-400' : 'text-rose-400'"
                  >
                    {{ formatSigned(item.points) }}
                  </span>
                </div>
              </div>
            </div>
          </template>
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