<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useAuthStore } from '@/stores/auth'
import api from '@/services/api'
import { Clock, Coins, ShieldAlert, CheckCircle2, X } from 'lucide-vue-next'
import LineupPitch from '../components/lineup/LineupPitch.vue'
import LineupMarketPanel from '../components/lineup/LineupMarketPanel.vue'
import LineupHistoryModal from '../components/LineupHistoryModal.vue'
import PlayerScoutsModal from '../components/PlayerScoutsModal.vue'
import RoundSummaryModal from '../components/RoundSummaryModal.vue'

const auth = useAuthStore()
const marketPanelRef = ref(null)

const summaryModalOpen = ref(false)
const selectedRoundId = ref(null)
const selectedTeamId = ref(null)
const selectedScoutPlayerId = ref(null)
const showScoutsModal = ref(false)
const showHistoryModal = ref(false)

const matches = ref([])
const rightTab = ref('market')

const FORMATIONS = {
  '4-3-3': { GOL: 1, LAT: 2, ZAG: 2, MEI: 3, ATA: 3, TEC: 1 },
  '4-4-2': { GOL: 1, LAT: 2, ZAG: 2, MEI: 4, ATA: 2, TEC: 1 },
  '3-5-2': { GOL: 1, LAT: 0, ZAG: 3, MEI: 5, ATA: 2, TEC: 1 },
  '3-4-3': { GOL: 1, LAT: 0, ZAG: 3, MEI: 4, ATA: 3, TEC: 1 },
  '4-5-1': { GOL: 1, LAT: 2, ZAG: 2, MEI: 5, ATA: 1, TEC: 1 },
}

const POSITION_LABELS = {
  GOL: 'Goleiro',
  LAT: 'Lateral',
  ZAG: 'Zagueiro',
  MEI: 'Meia',
  ATA: 'Atacante',
  TEC: 'Técnico',
}

const loading = ref(true)
const saving = ref(false)
const round = ref(null)
const isMarketOpen = ref(false)
const clubs = ref([])
const allPlayers = ref([])
const savedLineupPoints = ref(0)

const formation = ref('4-3-3')
const selectedPlayers = ref([])
const benchPlayers = ref([])
const activeBenchPos = ref(null)
const captainId = ref(null)

const filters = ref({
  position: '',
  clubId: '',
  search: '',
  maxPrice: '',
})

const feedback = ref({ type: '', text: '' })
const countdownText = ref('--:--:--')
let timerInterval = null

const openPlayerScouts = (player) => {
  if (!player?.id) return
  selectedScoutPlayerId.value = player.id
  showScoutsModal.value = true
}

function openRoundSummary(roundId, teamId = null) {
  selectedRoundId.value = roundId
  selectedTeamId.value = teamId
  summaryModalOpen.value = true
}

function openLatestRoundSummary(teamId = null) {
  openRoundSummary(null, teamId)
}

function updateCountdown() {
  if (!round.value?.market_closes_at) {
    countdownText.value = 'Sem data'
    return
  }

  const closeTime = new Date(round.value.market_closes_at).getTime()
  const diff = closeTime - Date.now()

  if (diff <= 0 || !isMarketOpen.value) {
    countdownText.value = 'Mercado Fechado'
    isMarketOpen.value = false
    return
  }

  const days = Math.floor(diff / (1000 * 60 * 60 * 24))
  const hours = Math.floor((diff / (1000 * 60 * 60)) % 24)
  const minutes = Math.floor((diff / 1000 / 60) % 60)
  const seconds = Math.floor((diff / 1000) % 60)

  const pad = (n) => String(n).padStart(2, '0')
  countdownText.value =
    days > 0
      ? `${days}d ${pad(hours)}:${pad(minutes)}:${pad(seconds)}`
      : `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`
}

const patrimony = computed(() => Number(auth.team?.patrimony ?? 100))
const totalCost = computed(() => selectedPlayers.value.reduce((sum, p) => sum + Number(p.price), 0))
const remainingBudget = computed(() => patrimony.value - totalCost.value)
const selectedIdsSet = computed(() => new Set(selectedPlayers.value.map((p) => p.id)))
const benchIdsSet = computed(() => new Set(benchPlayers.value.map((p) => p.id)))

const canSave = computed(() => {
  return (
    isMarketOpen.value &&
    selectedPlayers.value.length === 12 &&
    captainId.value !== null &&
    remainingBudget.value >= 0 &&
    !saving.value
  )
})

function cheapestStarterPrice(pos) {
  const samePos = selectedPlayers.value.filter((p) => p.position === pos)
  if (samePos.length === 0) return null
  return Math.min(...samePos.map((p) => Number(p.price)))
}

function getBenchPlayerForPosition(pos) {
  return benchPlayers.value.find((p) => p.position === pos) || null
}

function focusBenchSlot(pos) {
  if (!isMarketOpen.value) return
  const maxAllowed = cheapestStarterPrice(pos)

  if (maxAllowed === null) {
    feedback.value = {
      type: 'error',
      text: `Escale primeiro ao menos um titular de ${POSITION_LABELS[pos]} antes de escolher o reserva.`,
    }
    return
  }

  feedback.value = { type: '', text: '' }
  activeBenchPos.value = pos
  rightTab.value = 'market'
  filters.value.position = pos
  filters.value.maxPrice = maxAllowed
  marketPanelRef.value?.scrollIntoView()
}

function removeBenchPlayer(playerId) {
  if (!isMarketOpen.value) return
  benchPlayers.value = benchPlayers.value.filter((p) => p.id !== playerId)
}

const filteredMarketPlayers = computed(() => {
  return allPlayers.value.filter((p) => {
    if (filters.value.position && p.position !== filters.value.position) return false
    if (filters.value.clubId && p.club_id !== Number(filters.value.clubId)) return false
    if (filters.value.maxPrice && Number(p.price) > Number(filters.value.maxPrice)) return false
    if (filters.value.search && !p.name.toLowerCase().includes(filters.value.search.toLowerCase())) {
      return false
    }
    return true
  })
})

function onFormationChange() {
  const limits = FORMATIONS[formation.value]
  if (!limits) return

  const kept = []
  const countByPos = { GOL: 0, LAT: 0, ZAG: 0, MEI: 0, ATA: 0, TEC: 0 }

  for (const player of selectedPlayers.value) {
    const pos = player.position
    if (countByPos[pos] < limits[pos]) {
      kept.push(player)
      countByPos[pos]++
    }
  }

  selectedPlayers.value = kept
  benchPlayers.value = benchPlayers.value.filter((sub) => (limits[sub.position] || 0) > 0)
  if (activeBenchPos.value && (limits[activeBenchPos.value] || 0) === 0) {
    activeBenchPos.value = null
  }
  if (!kept.some((p) => p.id === captainId.value)) {
    captainId.value = null
  }
}

function buyPlayer(player) {
  if (!isMarketOpen.value) return
  feedback.value = { type: '', text: '' }

  if (selectedIdsSet.value.has(player.id) || benchIdsSet.value.has(player.id)) return

  if (activeBenchPos.value && activeBenchPos.value === player.position) {
    const maxAllowed = cheapestStarterPrice(player.position)
    if (maxAllowed === null) {
      feedback.value = { type: 'error', text: `Escale primeiro um titular de ${POSITION_LABELS[player.position]}.` }
      return
    }
    if (Number(player.price) > maxAllowed) {
      feedback.value = {
        type: 'error',
        text: `O reserva ${player.name} (${player.position}) deve custar no máximo C$ ${maxAllowed.toFixed(2)}.`,
      }
      return
    }

    benchPlayers.value = [...benchPlayers.value.filter((p) => p.position !== player.position), player]
    activeBenchPos.value = null
    filters.value.maxPrice = ''
    return
  }

  const limit = FORMATIONS[formation.value][player.position] || 0
  const currentInPos = selectedPlayers.value.filter((p) => p.position === player.position).length

  if (currentInPos >= limit) {
    feedback.value = {
      type: 'error',
      text: `Vagas preenchidas para ${POSITION_LABELS[player.position]} no esquema ${formation.value}. Remova alguém antes.`,
    }
    return
  }

  if (Number(player.price) > remainingBudget.value) {
    feedback.value = {
      type: 'error',
      text: `Saldo insuficiente para contratar ${player.name} (C$ ${Number(player.price).toFixed(2)}).`,
    }
    return
  }

  selectedPlayers.value.push(player)
  if (!captainId.value && player.position !== 'TEC') {
    captainId.value = player.id
  }
}

function removePlayer(playerId) {
  if (!isMarketOpen.value) return
  const removed = selectedPlayers.value.find((p) => p.id === playerId)
  selectedPlayers.value = selectedPlayers.value.filter((p) => p.id !== playerId)

  if (removed) {
    const newMin = cheapestStarterPrice(removed.position)
    const currentSub = getBenchPlayerForPosition(removed.position)
    if (currentSub && (newMin === null || Number(currentSub.price) > newMin)) {
      removeBenchPlayer(currentSub.id)
    }
  }

  if (captainId.value === playerId) {
    const nextEligible = selectedPlayers.value.find((p) => p.position !== 'TEC')
    captainId.value = nextEligible ? nextEligible.id : null
  }
}

function setCaptain(player) {
  if (!isMarketOpen.value || player.position === 'TEC') return
  captainId.value = player.id
}

function clearLineup() {
  if (!isMarketOpen.value) return
  selectedPlayers.value = []
  benchPlayers.value = []
  activeBenchPos.value = null
  captainId.value = null
  feedback.value = { type: '', text: '' }
}

function focusPositionFilter(pos) {
  activeBenchPos.value = null
  rightTab.value = 'market'
  filters.value.position = filters.value.position === pos ? '' : pos
  marketPanelRef.value?.scrollIntoView()
}

async function saveLineup() {
  if (!canSave.value) return
  saving.value = true
  feedback.value = { type: '', text: '' }

  try {
    const { data } = await api.post('/lineup', {
      formation: formation.value,
      starter_ids: selectedPlayers.value.map((p) => p.id),
      bench_ids: benchPlayers.value.map((p) => p.id),
      captain_player_id: captainId.value,
    })
    savedLineupPoints.value = Number(data.lineup?.total_points ?? 0)
    feedback.value = { type: 'success', text: data.message || 'Escalação salva com sucesso!' }
  } catch (err) {
    const errors = err.response?.data?.errors
    const msg = errors ? Object.values(errors).flat()[0] : err.response?.data?.message || 'Erro ao salvar escalação.'
    feedback.value = { type: 'error', text: msg }
  } finally {
    saving.value = false
  }
}

async function loadInitialData() {
  loading.value = true
  try {
    const [statusRes, playersRes, lineupRes] = await Promise.all([
      api.get('/market/status'),
      api.get('/market/players'),
      api.get('/lineup/current'),
    ])

    matches.value = statusRes.data.matches || []
    round.value = statusRes.data.round
    isMarketOpen.value = statusRes.data.is_open
    allPlayers.value = playersRes.data.players
    clubs.value = playersRes.data.clubs

    const existingLineup = lineupRes.data.lineup
    if (existingLineup) {
      formation.value = existingLineup.formation
      const allSaved = existingLineup.players || []
      selectedPlayers.value = allSaved.filter((p) => p.pivot?.is_starter !== false)
      benchPlayers.value = allSaved.filter((p) => p.pivot?.is_starter === false)
      captainId.value = existingLineup.captain_player_id
      savedLineupPoints.value = Number(existingLineup.total_points || 0)
    }

    updateCountdown()
    timerInterval = setInterval(updateCountdown, 1000)
  } catch (err) {
    feedback.value = {
      type: 'error',
      text: 'Não foi possível carregar os dados do mercado. Verifique se o backend está rodando.',
    }
  } finally {
    loading.value = false
  }
}

onMounted(loadInitialData)
onUnmounted(() => {
  if (timerInterval) clearInterval(timerInterval)
})
</script>

<template>
  <div class="max-w-7xl mx-auto px-3 sm:px-4 py-4 sm:py-6">
    <!-- Barra Superior da Rodada & Resumo Financeiro -->
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-3.5 sm:p-4 mb-5 flex flex-wrap items-center justify-between gap-3">
      <div>
        <div class="flex items-center gap-2">
          <h1 class="text-lg sm:text-xl font-bold text-white">{{ round?.name || 'Rodada' }}</h1>
          <span
            :class="isMarketOpen ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30' : 'bg-rose-500/15 text-rose-400 border-rose-500/30'"
            class="text-xs font-semibold px-2.5 py-0.5 rounded-full border"
          >
            {{ isMarketOpen ? 'Mercado Aberto' : 'Mercado Fechado' }}
          </span>
        </div>
        <p class="text-xs text-slate-400 mt-1 flex items-center gap-1.5">
          <Clock class="w-3.5 h-3.5 text-amber-400" />
          <span>Fechamento em:</span>
          <strong class="text-slate-200 font-mono">{{ countdownText }}</strong>
        </p>
      </div>

      <div class="grid grid-cols-3 sm:flex sm:items-center gap-2 sm:gap-6 w-full sm:w-auto">
        <div class="bg-slate-950/70 border border-slate-800 px-2.5 sm:px-3.5 py-2 rounded-xl text-center sm:text-left">
          <span class="block text-[10px] sm:text-[11px] uppercase tracking-wider text-slate-400">Preço</span>
          <span class="text-xs sm:text-sm font-bold text-white">C$ {{ totalCost.toFixed(2) }}</span>
        </div>

        <div class="bg-slate-950/70 border border-slate-800 px-2.5 sm:px-3.5 py-2 rounded-xl text-center sm:text-left">
          <span class="block text-[10px] sm:text-[11px] uppercase tracking-wider text-slate-400">Restante</span>
          <span
            :class="remainingBudget < 0 ? 'text-rose-400' : 'text-emerald-400'"
            class="text-xs sm:text-sm font-bold flex items-center justify-center sm:justify-start gap-1"
          >
            <Coins class="w-3 h-3 sm:w-3.5 sm:h-3.5 shrink-0" />
            <span>{{ remainingBudget.toFixed(2) }}</span>
          </span>
        </div>

        <div class="bg-slate-950/70 border border-slate-800 px-2.5 sm:px-3.5 py-2 rounded-xl text-center sm:text-left">
          <span class="block text-[10px] sm:text-[11px] uppercase tracking-wider text-slate-400">Pontos</span>
          <span class="text-xs sm:text-sm font-bold text-amber-400">{{ savedLineupPoints.toFixed(2) }}</span>
        </div>
      </div>
    </div>

    <!-- Alerta de Feedback -->
    <div
      v-if="feedback.text"
      :class="feedback.type === 'error' ? 'bg-rose-500/15 border-rose-500/30 text-rose-300' : 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300'"
      class="mb-5 p-3.5 rounded-xl border text-sm flex items-center justify-between"
    >
      <div class="flex items-center gap-2">
        <ShieldAlert v-if="feedback.type === 'error'" class="w-4 h-4 shrink-0" />
        <CheckCircle2 v-else class="w-4 h-4 shrink-0" />
        <span>{{ feedback.text }}</span>
      </div>
      <button @click="feedback.text = ''" class="text-slate-400 hover:text-white cursor-pointer">
        <X class="w-4 h-4" />
      </button>
    </div>

    <div v-if="loading" class="text-center py-20 text-slate-400">Carregando mercado...</div>

    <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
      <LineupPitch
        v-model:formation="formation"
        :formations="FORMATIONS"
        :selected-players="selectedPlayers"
        :bench-players="benchPlayers"
        :active-bench-pos="activeBenchPos"
        :captain-id="captainId"
        :is-market-open="isMarketOpen"
        :can-save="canSave"
        :saving="saving"
        @formation-change="onFormationChange"
        @clear-lineup="clearLineup"
        @save-lineup="saveLineup"
        @open-history="showHistoryModal = true"
        @open-latest-summary="openLatestRoundSummary(auth.team?.id ?? null)"
        @open-scouts="openPlayerScouts"
        @set-captain="setCaptain"
        @remove-player="removePlayer"
        @focus-position="focusPositionFilter"
        @focus-bench="focusBenchSlot"
        @remove-bench="removeBenchPlayer"
        @cancel-bench="activeBenchPos = null; filters.maxPrice = ''"
      />

      <LineupMarketPanel
        ref="marketPanelRef"
        v-model:right-tab="rightTab"
        :filters="filters"
        :position-labels="POSITION_LABELS"
        :clubs="clubs"
        :filtered-players="filteredMarketPlayers"
        :matches="matches"
        :selected-ids-set="selectedIdsSet"
        :bench-ids-set="benchIdsSet"
        :is-market-open="isMarketOpen"
        :active-bench-pos="activeBenchPos"
        :remaining-budget="remainingBudget"
        @clear-filters="filters = { position: '', clubId: '', search: '', maxPrice: '' }; activeBenchPos = null"
        @open-scouts="openPlayerScouts"
        @buy-player="buyPlayer"
        @remove-player="removePlayer"
        @remove-bench="removeBenchPlayer"
        @filter-club-from-match="(clubId) => { filters.clubId = clubId; rightTab = 'market' }"
      />
    </div>

    <LineupHistoryModal v-model="showHistoryModal" />
    <PlayerScoutsModal :player-id="selectedScoutPlayerId" v-model="showScoutsModal" />
    <RoundSummaryModal
      :open="summaryModalOpen"
      :round-id="selectedRoundId"
      :fantasy-team-id="selectedTeamId"
      @close="summaryModalOpen = false"
    />
  </div>
</template>