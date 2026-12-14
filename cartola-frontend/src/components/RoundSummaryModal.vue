<script setup>
import { ref, watch } from 'vue'
import api from '@/services/api'

const props = defineProps({
  open: { type: Boolean, default: false },
  roundId: { type: Number, default: null }, // Se vier null, busca automaticamente a última rodada jogada
  fantasyTeamId: { type: Number, default: null },
})

const emit = defineEmits(['close'])

const loading = ref(false)
const error = ref(null)
const summary = ref(null)

async function fetchSummary() {
  if (!props.open) return

  loading.value = true
  error.value = null

  try {
    const endpoint = props.roundId
      ? `/rounds/${props.roundId}/summary`
      : '/rounds/latest-played/summary'

    const { data } = await api.get(endpoint, {
      params: props.fantasyTeamId ? { fantasy_team_id: props.fantasyTeamId } : {},
    })
    summary.value = data
  } catch (err) {
    error.value = err.response?.data?.message || 'Não foi possível carregar o resumo da rodada.'
    summary.value = null
  } finally {
    loading.value = false
  }
}

watch(() => [props.open, props.roundId, props.fantasyTeamId], fetchSummary, { immediate: true })

function formatScouts(scouts) {
  const entries = Object.entries(scouts || {})
  if (!entries.length) return 'Sem scouts registrados'
  return entries.map(([code, qty]) => `${qty}${code}`).join(' · ')
}

function pointsClass(pts) {
  if (pts > 0) return 'text-emerald-400'
  if (pts < 0) return 'text-rose-400'
  return 'text-slate-400'
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
      @click.self="emit('close')"
    >
      <div class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-slate-800 bg-slate-900 shadow-2xl">
        <!-- Cabeçalho -->
        <div class="flex items-center justify-between border-b border-slate-800 px-6 py-4">
          <div>
            <h2 class="text-lg font-bold text-white">
              {{ summary?.round?.name || 'Resumo da Rodada' }}
            </h2>
            <p v-if="summary" class="text-xs text-slate-400">
              {{ summary.team?.name }} · Esquema {{ summary.formation }}
            </p>
          </div>

          <div class="flex items-center gap-4">
            <div v-if="summary" class="text-right">
              <span class="block text-[11px] uppercase tracking-wider text-slate-400">Total</span>
              <span class="text-2xl font-extrabold text-amber-400">
                {{ Number(summary.total_points).toFixed(2) }} pts
              </span>
            </div>

            <button
              @click="emit('close')"
              class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-800 hover:text-white"
            >
              ✕
            </button>
          </div>
        </div>

        <!-- Conteúdo -->
        <div class="overflow-y-auto p-6">
          <div v-if="loading" class="py-12 text-center text-sm text-slate-400">
            Carregando scouts da rodada...
          </div>

          <div v-else-if="error" class="rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-center text-sm text-rose-300">
            {{ error }}
          </div>

          <div v-else-if="summary" class="space-y-6">
            <!-- Titulares -->
            <div>
              <h3 class="mb-3 text-xs font-bold uppercase tracking-wider text-slate-400">
                Titulares ({{ summary.starters.length }})
              </h3>

              <div class="divide-y divide-slate-800/80 rounded-xl border border-slate-800 bg-slate-950/50">
                <div
                  v-for="player in summary.starters"
                  :key="player.id"
                  class="flex items-center justify-between gap-3 px-4 py-3"
                  :class="{ 'opacity-55': player.substituted_out }"
                >
                  <div class="flex items-center gap-3">
                    <span class="w-10 rounded bg-slate-800 py-1 text-center text-xs font-bold text-slate-200">
                      {{ player.position }}
                    </span>

                    <div>
                      <div class="flex items-center gap-2">
                        <span class="font-semibold text-white">{{ player.name }}</span>
                        <span class="text-xs text-slate-400">({{ player.club }})</span>
                        <span
                          v-if="player.is_captain"
                          class="rounded bg-amber-500/20 px-1.5 py-0.5 text-[10px] font-bold text-amber-400"
                        >
                          CAP 1.5x
                        </span>
                        <span
                          v-if="player.substituted_out"
                          class="rounded bg-rose-500/20 px-1.5 py-0.5 text-[10px] font-semibold text-rose-300"
                        >
                          Substituído
                        </span>
                      </div>
                      <p class="text-xs text-slate-400">
                        {{ formatScouts(player.scouts) }}
                      </p>
                    </div>
                  </div>

                  <div class="text-right">
                    <span class="text-sm font-bold" :class="pointsClass(player.final_points)">
                      {{ player.final_points.toFixed(2) }}
                    </span>
                    <span v-if="player.is_captain" class="block text-[10px] text-slate-500">
                      ({{ player.base_points.toFixed(2) }} base)
                    </span>
                  </div>
                </div>
              </div>
            </div>

            <!-- Banco de Reservas -->
            <div>
              <h3 class="mb-3 text-xs font-bold uppercase tracking-wider text-slate-400">
                Banco de Reservas ({{ summary.reserves.length }})
              </h3>

              <div class="divide-y divide-slate-800/80 rounded-xl border border-slate-800 bg-slate-950/50">
                <div
                  v-for="reserve in summary.reserves"
                  :key="reserve.id"
                  class="flex items-center justify-between gap-3 px-4 py-3"
                >
                  <div class="flex items-center gap-3">
                    <span class="w-10 rounded bg-slate-800 py-1 text-center text-xs font-bold text-slate-300">
                      {{ reserve.position }}
                    </span>

                    <div>
                      <div class="flex items-center gap-2">
                        <span class="font-semibold text-slate-200">{{ reserve.name }}</span>
                        <span class="text-xs text-slate-400">({{ reserve.club }})</span>
                        <span
                          v-if="reserve.substituted_in"
                          class="rounded bg-emerald-500/20 px-1.5 py-0.5 text-[10px] font-bold text-emerald-400"
                        >
                          Entrou no time
                        </span>
                      </div>
                      <p class="text-xs text-slate-400">
                        {{ formatScouts(reserve.scouts) }}
                      </p>
                    </div>
                  </div>

                  <div class="text-right">
                    <span class="text-sm font-bold" :class="pointsClass(reserve.base_points)">
                      {{ reserve.base_points.toFixed(2) }}
                    </span>
                    <span class="block text-[10px] text-slate-500">
                      {{ reserve.substituted_in ? 'Contabilizado' : 'Não entrou' }}
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </Teleport>
</template>