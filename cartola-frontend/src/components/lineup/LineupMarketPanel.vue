<script setup>
import { ref } from 'vue'
import { Search } from 'lucide-vue-next'

defineProps({
  rightTab: { type: String, required: true },
  filters: { type: Object, required: true },
  positionLabels: { type: Object, required: true },
  clubs: { type: Array, required: true },
  filteredPlayers: { type: Array, required: true },
  matches: { type: Array, required: true },
  selectedIdsSet: { type: Object, required: true },
  benchIdsSet: { type: Object, required: true },
  isMarketOpen: { type: Boolean, default: false },
  activeBenchPos: { type: String, default: null },
  remainingBudget: { type: Number, default: 0 },
})

const emit = defineEmits([
  'update:rightTab',
  'clear-filters',
  'open-scouts',
  'buy-player',
  'remove-player',
  'remove-bench',
  'filter-club-from-match',
])

const panelRef = ref(null)

function scrollIntoView() {
  if (window.innerWidth < 1024 && panelRef.value) {
    panelRef.value.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}

defineExpose({ scrollIntoView })
</script>

<template>
  <div
    ref="panelRef"
    class="lg:col-span-5 bg-slate-900 border border-slate-800 rounded-2xl p-3.5 sm:p-4 flex flex-col h-[560px] lg:h-[760px] scroll-mt-16"
  >
    <!-- Cabeçalho com Abas -->
    <div class="flex items-center justify-between gap-2 mb-3 pb-3 border-b border-slate-800">
      <div class="flex bg-slate-950 p-1 rounded-xl border border-slate-800">
        <button
          type="button"
          @click="emit('update:rightTab', 'market')"
          :class="rightTab === 'market' ? 'bg-slate-800 text-white font-semibold' : 'text-slate-400 hover:text-white'"
          class="px-3 py-1.5 rounded-lg text-xs transition cursor-pointer whitespace-nowrap"
        >
          Mercado ({{ filteredPlayers.length }})
        </button>
        <button
          type="button"
          @click="emit('update:rightTab', 'matches')"
          :class="rightTab === 'matches' ? 'bg-slate-800 text-white font-semibold' : 'text-slate-400 hover:text-white'"
          class="px-3 py-1.5 rounded-lg text-xs transition cursor-pointer whitespace-nowrap"
        >
          Jogos ({{ matches.length }})
        </button>
      </div>

      <button
        v-if="rightTab === 'market' && (filters.position || filters.clubId || filters.search || filters.maxPrice)"
        type="button"
        @click="emit('clear-filters')"
        class="text-xs text-emerald-400 hover:underline cursor-pointer shrink-0"
      >
        Limpar filtros
      </button>
    </div>

    <!-- ABA 1: JOGOS DA RODADA -->
    <div v-if="rightTab === 'matches'" class="flex-1 overflow-y-auto space-y-2.5 pr-1">
      <div
        v-for="m in matches"
        :key="m.id"
        class="p-3 rounded-xl bg-slate-950/80 border border-slate-800/80 flex flex-col gap-2"
      >
        <div class="flex items-center justify-between text-[11px] text-slate-400">
          <span>
            {{
              m.kickoff_at
                ? new Date(m.kickoff_at).toLocaleString('pt-BR', {
                    day: '2-digit',
                    month: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                  })
                : 'A definir'
            }}
          </span>
          <span
            class="px-2 py-0.5 rounded font-semibold uppercase text-[10px]"
            :class="
              m.status === 'finished'
                ? 'bg-slate-800 text-slate-300'
                : m.status === 'live'
                  ? 'bg-rose-500/20 text-rose-400'
                  : 'bg-emerald-500/15 text-emerald-400'
            "
          >
            {{ m.status === 'finished' ? 'Encerrado' : m.status === 'live' ? 'Ao Vivo' : 'Agendado' }}
          </span>
        </div>

        <div class="grid grid-cols-3 items-center gap-2">
          <button
            type="button"
            @click="emit('filter-club-from-match', m.home_club.id)"
            class="flex items-center gap-2 min-w-0 hover:text-emerald-400 transition cursor-pointer text-left"
            title="Filtrar atletas deste clube"
          >
            <img v-if="m.home_club.badge_url" :src="m.home_club.badge_url" class="w-6 h-6 object-contain shrink-0" />
            <span class="text-xs font-bold text-white truncate">{{ m.home_club.short_name }}</span>
          </button>

          <div class="justify-self-center px-2.5 py-1 rounded-lg bg-slate-900 border border-slate-800 font-mono text-xs font-bold text-white">
            {{ m.status === 'scheduled' ? 'x' : `${m.home_score ?? 0} x ${m.away_score ?? 0}` }}
          </div>

          <button
            type="button"
            @click="emit('filter-club-from-match', m.away_club.id)"
            class="flex items-center justify-end gap-2 min-w-0 hover:text-emerald-400 transition cursor-pointer text-right"
            title="Filtrar atletas deste clube"
          >
            <span class="text-xs font-bold text-white truncate">{{ m.away_club.short_name }}</span>
            <img v-if="m.away_club.badge_url" :src="m.away_club.badge_url" class="w-6 h-6 object-contain shrink-0" />
          </button>
        </div>
      </div>

      <div v-if="matches.length === 0" class="text-center py-10 text-sm text-slate-500">
        Nenhuma partida cadastrada para esta rodada.
      </div>
    </div>

    <!-- ABA 2: MERCADO DE ATLETAS -->
    <template v-else>
      <div class="space-y-2 mb-3">
        <div class="relative">
          <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            v-model="filters.search"
            type="text"
            placeholder="Buscar jogador..."
            class="w-full pl-9 pr-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-sm focus:outline-none focus:border-emerald-500"
          />
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
          <select
            v-model="filters.position"
            class="bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-slate-200 focus:outline-none focus:border-emerald-500"
          >
            <option value="">Todas Pos.</option>
            <option v-for="(label, code) in positionLabels" :key="code" :value="code">
              {{ code }} - {{ label }}
            </option>
          </select>

          <select
            v-model="filters.clubId"
            class="bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-slate-200 focus:outline-none focus:border-emerald-500"
          >
            <option value="">Todos Clubes</option>
            <option v-for="club in clubs" :key="club.id" :value="club.id">
              {{ club.name }}
            </option>
          </select>

          <input
            v-model="filters.maxPrice"
            type="number"
            step="0.5"
            min="1"
            placeholder="Preço máx."
            class="col-span-2 sm:col-span-1 bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-slate-200 focus:outline-none focus:border-emerald-500"
          />
        </div>
      </div>

      <div class="flex-1 overflow-y-auto space-y-2 pr-1">
        <div
          v-for="player in filteredPlayers"
          :key="player.id"
          @click="emit('open-scouts', player)"
          class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-slate-950/80 border border-slate-800/80 hover:border-emerald-500/50 transition cursor-pointer"
        >
          <div class="flex items-center gap-2.5 min-w-0">
            <img
              v-if="player.club?.badge_url"
              :src="player.club.badge_url"
              :alt="player.club.short_name"
              class="w-7 h-7 sm:w-8 sm:h-8 object-contain shrink-0"
            />
            <div v-else class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-slate-800 flex items-center justify-center text-xs font-bold shrink-0">
              {{ player.club?.short_name }}
            </div>

            <div class="min-w-0">
              <div class="flex items-center gap-1.5">
                <span class="text-xs sm:text-sm font-semibold text-white truncate">{{ player.name }}</span>
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-slate-800 text-slate-300 shrink-0">
                  {{ player.position }}
                </span>
              </div>
              <div class="flex items-center gap-2.5 text-[11px] sm:text-xs text-slate-400 mt-0.5">
                <span>{{ player.club?.short_name }}</span>
                <span>Média: <strong class="text-slate-300">{{ Number(player.average_points).toFixed(1) }}</strong></span>
              </div>
            </div>
          </div>

          <div class="flex items-center gap-2 sm:gap-3 shrink-0">
            <span class="text-xs sm:text-sm font-bold text-emerald-400">
              C$ {{ Number(player.price).toFixed(2) }}
            </span>

            <button
              v-if="selectedIdsSet.has(player.id)"
              type="button"
              :disabled="!isMarketOpen"
              @click.stop="emit('remove-player', player.id)"
              class="px-2.5 sm:px-3 py-1.5 rounded-lg bg-rose-500/15 hover:bg-rose-500/25 text-rose-400 border border-rose-500/30 text-xs font-semibold transition cursor-pointer"
            >
              Vender
            </button>

            <button
              v-else-if="benchIdsSet.has(player.id)"
              type="button"
              :disabled="!isMarketOpen"
              @click.stop="emit('remove-bench', player.id)"
              class="px-2.5 sm:px-3 py-1.5 rounded-lg bg-amber-500/15 hover:bg-amber-500/25 text-amber-300 border border-amber-500/30 text-xs font-semibold transition cursor-pointer"
            >
              Banco
            </button>

            <button
              v-else
              type="button"
              :disabled="!isMarketOpen || (!activeBenchPos && Number(player.price) > remainingBudget)"
              @click.stop="emit('buy-player', player)"
              class="px-2.5 sm:px-3 py-1.5 rounded-lg bg-emerald-500 hover:bg-emerald-400 disabled:opacity-35 disabled:cursor-not-allowed text-slate-950 text-xs font-bold transition cursor-pointer"
            >
              {{ activeBenchPos === player.position ? 'Reservar' : 'Comprar' }}
            </button>
          </div>
        </div>

        <div v-if="filteredPlayers.length === 0" class="text-center py-10 text-sm text-slate-500">
          Nenhum jogador encontrado com esses filtros.
        </div>
      </div>
    </template>
  </div>
</template>