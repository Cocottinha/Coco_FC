<script setup>
import { computed } from 'vue'
import { Crown, Trash2, Save, Plus, X, History, BarChart3 } from 'lucide-vue-next'

const props = defineProps({
  formations: { type: Object, required: true },
  formation: { type: String, required: true },
  selectedPlayers: { type: Array, required: true },
  benchPlayers: { type: Array, required: true },
  activeBenchPos: { type: String, default: null },
  captainId: { type: Number, default: null },
  isMarketOpen: { type: Boolean, default: false },
  canSave: { type: Boolean, default: false },
  saving: { type: Boolean, default: false },
})

const emit = defineEmits([
  'update:formation',
  'formation-change',
  'clear-lineup',
  'save-lineup',
  'open-history',
  'open-latest-summary',
  'open-scouts',
  'set-captain',
  'remove-player',
  'focus-position',
  'focus-bench',
  'remove-bench',
  'cancel-bench',
])

const BENCH_POSITIONS = computed(() => {
  const counts = props.formations[props.formation] || {}
  return ['GOL', 'LAT', 'ZAG', 'MEI', 'ATA'].filter((pos) => (counts[pos] || 0) > 0)
})

function getSlotsForPosition(pos) {
  const required = props.formations[props.formation]?.[pos] || 0
  const current = props.selectedPlayers.filter((p) => p.position === pos)
  const slots = []
  for (let i = 0; i < required; i++) {
    slots.push(current[i] || null)
  }
  return slots
}

const defenseSlots = computed(() => {
  const lats = getSlotsForPosition('LAT')
  const zags = getSlotsForPosition('ZAG')

  if (lats.length === 2) {
    return [
      { pos: 'LAT', player: lats[0] },
      ...zags.map((p) => ({ pos: 'ZAG', player: p })),
      { pos: 'LAT', player: lats[1] },
    ]
  }
  return zags.map((p) => ({ pos: 'ZAG', player: p }))
})

function getBenchPlayerForPosition(pos) {
  return props.benchPlayers.find((p) => p.position === pos) || null
}

function onSelectFormation(e) {
  emit('update:formation', e.target.value)
  emit('formation-change')
}
</script>

<template>
  <div class="lg:col-span-7 space-y-4">
    <!-- Controles Táticos e Botões de Ação -->
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-3.5 space-y-3">
      <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-2">
          <label class="text-xs font-medium text-slate-400">Esquema:</label>
          <select
            :value="formation"
            @change="onSelectFormation"
            class="bg-slate-950 border border-slate-700 text-white text-sm rounded-xl px-3 py-1.5 focus:outline-none focus:border-emerald-500"
          >
            <option v-for="(_, key) in formations" :key="key" :value="key">
              {{ key }}
            </option>
          </select>
        </div>

        <span class="text-xs text-slate-400">
          Escalados: <strong class="text-white">{{ selectedPlayers.length }}/12</strong>
        </span>
      </div>

      <!-- Grade responsiva de botões (2 colunas no celular, linha única no desktop) -->
      <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2">
        <button
          type="button"
          :disabled="!canSave"
          @click="emit('save-lineup')"
          :class="isMarketOpen && (selectedPlayers.length > 0 || benchPlayers.length > 0) ? 'col-span-1' : 'col-span-2'"
          class="sm:flex-1 px-3.5 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-40 disabled:cursor-not-allowed text-slate-950 font-semibold text-xs sm:text-sm flex items-center justify-center gap-1.5 transition cursor-pointer"
        >
          <Save class="w-4 h-4 shrink-0" />
          <span>{{ saving ? 'Salvando...' : 'Salvar Escalação' }}</span>
        </button>

        <button
          v-if="isMarketOpen && (selectedPlayers.length > 0 || benchPlayers.length > 0)"
          type="button"
          @click="emit('clear-lineup')"
          class="px-3 py-2 rounded-xl border border-slate-700 hover:bg-slate-800 text-slate-300 text-xs sm:text-sm font-medium flex items-center justify-center gap-1.5 transition cursor-pointer"
        >
          <Trash2 class="w-3.5 h-3.5 shrink-0" />
          <span>Limpar</span>
        </button>

        <button
          type="button"
          @click="emit('open-history')"
          class="px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-xs sm:text-sm font-semibold transition flex items-center justify-center gap-1.5 cursor-pointer"
        >
          <History class="w-3.5 h-3.5 shrink-0 text-slate-400" />
          <span>Histórico</span>
        </button>

        <button
          type="button"
          @click="emit('open-latest-summary')"
          class="px-3 py-2 rounded-xl bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/40 text-amber-300 text-xs sm:text-sm font-semibold transition flex items-center justify-center gap-1.5 cursor-pointer"
        >
          <BarChart3 class="w-3.5 h-3.5 shrink-0" />
          <span>Última Rodada</span>
        </button>
      </div>
    </div>

    <!-- O Campinho de Futebol -->
    <div
      class="relative rounded-2xl border-2 border-emerald-800/70 bg-gradient-to-b from-emerald-950 via-emerald-900/90 to-emerald-950 px-2 py-4 sm:p-6 shadow-2xl overflow-hidden select-none"
    >
      <div class="pointer-events-none absolute inset-3 sm:inset-4 border border-white/15 rounded-xl"></div>
      <div class="pointer-events-none absolute inset-x-3 sm:inset-x-4 top-1/2 border-t border-white/15"></div>
      <div
        class="pointer-events-none absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-24 h-24 sm:w-28 sm:h-28 rounded-full border border-white/15"
      ></div>

      <div class="relative z-10 flex flex-col justify-between gap-6 sm:gap-7 min-h-[480px] sm:min-h-[540px]">
        <!-- LINHA 1: ATACANTES -->
        <div class="flex justify-around items-center gap-1 sm:gap-2">
          <div v-for="(player, idx) in getSlotsForPosition('ATA')" :key="'ata-' + idx" class="flex flex-col items-center">
            <div
              v-if="player"
              @click="emit('open-scouts', player)"
              class="group relative w-[74px] sm:w-28 bg-slate-900/95 border border-slate-700 hover:border-emerald-500/60 rounded-xl p-1.5 sm:p-2 text-center shadow-lg cursor-pointer transition"
            >
              <button
                type="button"
                @click.stop="emit('set-captain', player)"
                :title="captainId === player.id ? 'Capitão (1.5x)' : 'Definir como Capitão'"
                :class="captainId === player.id ? 'bg-amber-400 text-slate-950' : 'bg-slate-800 text-slate-400 hover:text-amber-300'"
                class="absolute -top-2 -left-1.5 w-5 h-5 sm:w-6 sm:h-6 rounded-full flex items-center justify-center shadow cursor-pointer transition"
              >
                <Crown class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
              </button>

              <button
                v-if="isMarketOpen"
                type="button"
                @click.stop="emit('remove-player', player.id)"
                class="absolute -top-2 -right-1.5 w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer"
              >
                <X class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
              </button>

              <img
                v-if="player.club?.badge_url"
                :src="player.club.badge_url"
                :alt="player.club.short_name"
                class="w-6 h-6 sm:w-7 sm:h-7 mx-auto object-contain mb-0.5 sm:mb-1"
              />
              <div v-else class="text-[10px] font-bold text-emerald-400 mb-0.5 sm:mb-1">
                {{ player.club?.short_name }}
              </div>

              <p class="text-[11px] sm:text-xs font-semibold text-white truncate">{{ player.name }}</p>
              <p class="text-[10px] sm:text-[11px] text-emerald-400 font-medium">
                C$ {{ Number(player.price).toFixed(2) }}
              </p>
            </div>

            <button
              v-else
              type="button"
              @click="emit('focus-position', 'ATA')"
              class="w-14 h-14 sm:w-20 sm:h-20 rounded-full border-2 border-dashed border-white/35 hover:border-emerald-300 bg-black/25 hover:bg-black/40 flex flex-col items-center justify-center text-white/80 transition cursor-pointer"
            >
              <Plus class="w-4 h-4" />
              <span class="text-[11px] font-bold">ATA</span>
            </button>
          </div>
        </div>

        <!-- LINHA 2: MEIAS -->
        <div class="flex justify-around items-center gap-1 sm:gap-2">
          <div v-for="(player, idx) in getSlotsForPosition('MEI')" :key="'mei-' + idx" class="flex flex-col items-center">
            <div
              v-if="player"
              @click="emit('open-scouts', player)"
              :class="getSlotsForPosition('MEI').length >= 5 ? 'w-[58px] sm:w-24 p-1 sm:p-2' : 'w-[74px] sm:w-28 p-1.5 sm:p-2'"
              class="relative bg-slate-900/95 border border-slate-700 hover:border-emerald-500/60 rounded-xl text-center shadow-lg cursor-pointer transition"
            >
              <button
                type="button"
                @click.stop="emit('set-captain', player)"
                :class="captainId === player.id ? 'bg-amber-400 text-slate-950' : 'bg-slate-800 text-slate-400 hover:text-amber-300'"
                class="absolute -top-2 -left-1.5 w-5 h-5 sm:w-6 sm:h-6 rounded-full flex items-center justify-center shadow cursor-pointer transition"
              >
                <Crown class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
              </button>

              <button
                v-if="isMarketOpen"
                type="button"
                @click.stop="emit('remove-player', player.id)"
                class="absolute -top-2 -right-1.5 w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer"
              >
                <X class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
              </button>

              <img
                v-if="player.club?.badge_url"
                :src="player.club.badge_url"
                :alt="player.club.short_name"
                class="w-5 h-5 sm:w-7 sm:h-7 mx-auto object-contain mb-0.5 sm:mb-1"
              />
              <div v-else class="text-[9px] sm:text-[10px] font-bold text-emerald-400 mb-0.5 sm:mb-1">
                {{ player.club?.short_name }}
              </div>

              <p class="text-[10px] sm:text-xs font-semibold text-white truncate">{{ player.name }}</p>
              <p class="text-[9px] sm:text-[11px] text-emerald-400 font-medium">
                {{ Number(player.price).toFixed(1) }}
              </p>
            </div>

            <button
              v-else
              type="button"
              @click="emit('focus-position', 'MEI')"
              :class="getSlotsForPosition('MEI').length >= 5 ? 'w-12 h-12 sm:w-20 sm:h-20' : 'w-14 h-14 sm:w-20 sm:h-20'"
              class="rounded-full border-2 border-dashed border-white/35 hover:border-emerald-300 bg-black/25 hover:bg-black/40 flex flex-col items-center justify-center text-white/80 transition cursor-pointer"
            >
              <Plus class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
              <span class="text-[10px] sm:text-[11px] font-bold">MEI</span>
            </button>
          </div>
        </div>

        <!-- LINHA 3: DEFESA (LATERAIS + ZAGUEIROS) -->
        <div class="flex justify-around items-center gap-1 sm:gap-2">
          <div v-for="(slot, idx) in defenseSlots" :key="'def-' + idx" class="flex flex-col items-center">
            <div
              v-if="slot.player"
              @click="emit('open-scouts', slot.player)"
              class="relative w-[70px] sm:w-28 bg-slate-900/95 border border-slate-700 hover:border-emerald-500/60 rounded-xl p-1.5 sm:p-2 text-center shadow-lg cursor-pointer transition"
            >
              <button
                type="button"
                @click.stop="emit('set-captain', slot.player)"
                :class="captainId === slot.player.id ? 'bg-amber-400 text-slate-950' : 'bg-slate-800 text-slate-400 hover:text-amber-300'"
                class="absolute -top-2 -left-1.5 w-5 h-5 sm:w-6 sm:h-6 rounded-full flex items-center justify-center shadow cursor-pointer transition"
              >
                <Crown class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
              </button>

              <button
                v-if="isMarketOpen"
                type="button"
                @click.stop="emit('remove-player', slot.player.id)"
                class="absolute -top-2 -right-1.5 w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer"
              >
                <X class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
              </button>

              <img
                v-if="slot.player.club?.badge_url"
                :src="slot.player.club.badge_url"
                :alt="slot.player.club.short_name"
                class="w-6 h-6 sm:w-7 sm:h-7 mx-auto object-contain mb-0.5 sm:mb-1"
              />
              <div v-else class="text-[10px] font-bold text-emerald-400 mb-0.5 sm:mb-1">
                {{ slot.player.club?.short_name }}
              </div>

              <p class="text-[11px] sm:text-xs font-semibold text-white truncate">{{ slot.player.name }}</p>
              <p class="text-[10px] sm:text-[11px] text-emerald-400 font-medium">
                {{ Number(slot.player.price).toFixed(1) }}
              </p>
            </div>

            <button
              v-else
              type="button"
              @click="emit('focus-position', slot.pos)"
              class="w-14 h-14 sm:w-20 sm:h-20 rounded-full border-2 border-dashed border-white/35 hover:border-emerald-300 bg-black/25 hover:bg-black/40 flex flex-col items-center justify-center text-white/80 transition cursor-pointer"
            >
              <Plus class="w-4 h-4" />
              <span class="text-[11px] font-bold">{{ slot.pos }}</span>
            </button>
          </div>
        </div>

        <!-- LINHA 4: GOLEIRO & TÉCNICO -->
        <div class="relative flex justify-around sm:justify-center items-center">
          <div v-for="(coach, idx) in getSlotsForPosition('TEC')" :key="'tec-' + idx" class="sm:absolute sm:left-0 sm:bottom-0">
            <div
              v-if="coach"
              @click="emit('open-scouts', coach)"
              class="relative w-[76px] sm:w-24 bg-slate-900/95 border border-amber-500/40 hover:border-amber-400 rounded-xl p-1.5 sm:p-2 text-center shadow-lg cursor-pointer transition"
            >
              <button
                v-if="isMarketOpen"
                type="button"
                @click.stop="emit('remove-player', coach.id)"
                class="absolute -top-2 -right-2 w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer"
              >
                <X class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
              </button>

              <span class="block text-[9px] uppercase tracking-wider text-amber-400 font-bold">Técnico</span>
              <p class="text-[11px] sm:text-xs font-semibold text-white truncate">{{ coach.name }}</p>
              <p class="text-[10px] sm:text-[11px] text-emerald-400 font-medium">
                C$ {{ Number(coach.price).toFixed(2) }}
              </p>
            </div>

            <button
              v-else
              type="button"
              @click="emit('focus-position', 'TEC')"
              class="w-14 h-14 sm:w-16 sm:h-16 rounded-xl border-2 border-dashed border-amber-400/40 hover:border-amber-300 bg-black/30 flex flex-col items-center justify-center text-amber-300 transition cursor-pointer"
            >
              <Plus class="w-4 h-4" />
              <span class="text-[10px] font-bold">TEC</span>
            </button>
          </div>

          <div v-for="(player, idx) in getSlotsForPosition('GOL')" :key="'gol-' + idx" class="flex flex-col items-center">
            <div
              v-if="player"
              @click="emit('open-scouts', player)"
              class="relative w-[76px] sm:w-28 bg-slate-900/95 border border-slate-700 hover:border-emerald-500/60 rounded-xl p-1.5 sm:p-2 text-center shadow-lg cursor-pointer transition"
            >
              <button
                type="button"
                @click.stop="emit('set-captain', player)"
                :class="captainId === player.id ? 'bg-amber-400 text-slate-950' : 'bg-slate-800 text-slate-400 hover:text-amber-300'"
                class="absolute -top-2 -left-2 w-5 h-5 sm:w-6 sm:h-6 rounded-full flex items-center justify-center shadow cursor-pointer transition"
              >
                <Crown class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
              </button>

              <button
                v-if="isMarketOpen"
                type="button"
                @click.stop="emit('remove-player', player.id)"
                class="absolute -top-2 -right-2 w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer"
              >
                <X class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
              </button>

              <img
                v-if="player.club?.badge_url"
                :src="player.club.badge_url"
                :alt="player.club.short_name"
                class="w-6 h-6 sm:w-7 sm:h-7 mx-auto object-contain mb-1"
              />
              <div v-else class="text-[10px] font-bold text-emerald-400 mb-1">
                {{ player.club?.short_name }}
              </div>

              <p class="text-[11px] sm:text-xs font-semibold text-white truncate">{{ player.name }}</p>
              <p class="text-[10px] sm:text-[11px] text-emerald-400 font-medium">
                C$ {{ Number(player.price).toFixed(2) }}
              </p>
            </div>

            <button
              v-else
              type="button"
              @click="emit('focus-position', 'GOL')"
              class="w-14 h-14 sm:w-20 sm:h-20 rounded-full border-2 border-dashed border-white/35 hover:border-emerald-300 bg-black/25 hover:bg-black/40 flex flex-col items-center justify-center text-white/80 transition cursor-pointer"
            >
              <Plus class="w-4 h-4" />
              <span class="text-[11px] font-bold">GOL</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- BANCO DE RESERVAS -->
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-3.5 sm:p-4">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <div class="flex flex-wrap items-center gap-1.5">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-300">Banco de Reservas</span>
          <span class="text-[11px] text-slate-400">
            ({{ benchPlayers.length }}/{{ BENCH_POSITIONS.length }} — grátis, até o valor do titular mais barato)
          </span>
        </div>

        <span v-if="activeBenchPos" class="text-xs text-amber-400 font-semibold flex items-center gap-2">
          Escolhendo reserva de {{ activeBenchPos }}
          <button type="button" @click="emit('cancel-bench')" class="underline cursor-pointer">cancelar</button>
        </span>
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
        <div v-for="pos in BENCH_POSITIONS" :key="'bench-' + pos" class="flex flex-col">
          <div
            v-if="getBenchPlayerForPosition(pos)"
            @click="emit('open-scouts', getBenchPlayerForPosition(pos))"
            class="relative bg-slate-950 border border-slate-700 hover:border-emerald-500/50 rounded-xl p-2.5 text-center cursor-pointer transition"
          >
            <button
              v-if="isMarketOpen"
              type="button"
              @click.stop="emit('remove-bench', getBenchPlayerForPosition(pos).id)"
              class="absolute -top-2 -right-2 w-5 h-5 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer"
            >
              <X class="w-3 h-3" />
            </button>

            <span class="inline-block text-[10px] font-bold px-1.5 py-0.5 rounded bg-slate-800 text-slate-300 mb-1">
              {{ pos }}
            </span>
            <p class="text-xs font-semibold text-white truncate">{{ getBenchPlayerForPosition(pos).name }}</p>
            <p class="text-[11px] text-emerald-400 font-medium">
              C$ {{ Number(getBenchPlayerForPosition(pos).price).toFixed(2) }}
            </p>
          </div>

          <button
            v-else
            type="button"
            @click="emit('focus-bench', pos)"
            :class="activeBenchPos === pos ? 'border-amber-400 bg-amber-500/10 text-amber-300' : 'border-slate-700 hover:border-emerald-400 bg-slate-950/60 text-slate-400'"
            class="h-[78px] rounded-xl border border-dashed flex flex-col items-center justify-center gap-1 transition cursor-pointer"
          >
            <Plus class="w-4 h-4" />
            <span class="text-[11px] font-bold">{{ pos }}</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>