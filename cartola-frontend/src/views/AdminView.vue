<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import api from '@/services/api'
import {
  Users,
  ClipboardCheck,
  CalendarClock,
  Search,
  Save,
  CheckSquare,
  Square,
  RefreshCw,
  Lock,
  Unlock,
  Flag,
  CheckCircle2,
  ShieldAlert,
  X,
} from 'lucide-vue-next'

const activeTab = ref('players') // 'players' | 'scouts' | 'rounds'
const loading = ref(true)
const saving = ref(false)
const feedback = ref({ type: '', text: '' })

// Dados base
const clubs = ref([])
const players = ref([])
const rounds = ref([])

const now = ref(Date.now())
let clockTimer = null

function isPastCloseTime(round) {
  if (!round?.market_closes_at) return false
  return now.value >= new Date(round.market_closes_at).getTime()
}

function getEffectiveStatus(round) {
  if (round.status === 'aberta' && isPastCloseTime(round)) {
    return 'em_andamento'
  }
  return round.status
}

// Aba 1: Filtros e Seleção em Lote
const playerFilters = ref({
  clubId: '',
  position: '',
  search: '',
  onlyAvailable: false,
})
const selectedPlayerIds = ref([])

const POSITIONS = ['GOL', 'LAT', 'ZAG', 'MEI', 'ATA', 'TEC']
const STATUS_OPTIONS = [
  { value: 'provavel', label: 'Provável' },
  { value: 'duvida', label: 'Dúvida' },
  { value: 'suspenso', label: 'Suspenso' },
  { value: 'contundido', label: 'Contundido' },
  { value: 'nulo', label: 'Nulo' },
]

// Aba 2: Lançamento Manual de Scouts
const scoutForm = ref({
  round_id: '',
  player_id: '',
  played: true,
  scouts: {
    G: 0,
    A: 0,
    DS: 0,
    SG: 0,
    DE: 0,
    DP: 0,
    FD: 0,
    FF: 0,
    FS: 0,
    FC: 0,
    CA: 0,
    CV: 0,
    GS: 0,
    GC: 0,
    PP: 0,
  },
})
const scoutPlayerSearch = ref('')

// Computeds
const filteredPlayers = computed(() => {
  return players.value.filter((p) => {
    if (playerFilters.value.clubId && p.club_id !== Number(playerFilters.value.clubId)) return false
    if (playerFilters.value.position && p.position !== playerFilters.value.position) return false
    if (playerFilters.value.onlyAvailable && !p.is_available_market) return false
    if (
      playerFilters.value.search &&
      !p.name.toLowerCase().includes(playerFilters.value.search.toLowerCase())
    ) {
      return false
    }
    return true
  })
})

const filteredScoutPlayers = computed(() => {
  if (!scoutPlayerSearch.value) return players.value.slice(0, 50)
  return players.value
    .filter((p) => p.name.toLowerCase().includes(scoutPlayerSearch.value.toLowerCase()))
    .slice(0, 50)
})

const allFilteredSelected = computed(() => {
  return (
    filteredPlayers.value.length > 0 &&
    filteredPlayers.value.every((p) => selectedPlayerIds.value.includes(p.id))
  )
})

function notify(type, text) {
  feedback.value = { type, text }
}

// Carregamento inicial
async function loadAdminData() {
  loading.value = true
  try {
    const [playersRes, roundsRes] = await Promise.all([
      api.get('/admin/players'),
      api.get('/admin/rounds'),
    ])

    players.value = playersRes.data.players || []
    clubs.value = playersRes.data.clubs || []
    rounds.value = roundsRes.data.rounds || []

    const activeRound =
      rounds.value.find((r) => r.status === 'aberta' || r.status === 'em_andamento') ||
      rounds.value[0]
    if (activeRound) {
      scoutForm.value.round_id = activeRound.id
    }
  } catch (err) {
    notify('error', err.response?.data?.message || 'Erro ao carregar dados do painel Admin.')
  } finally {
    loading.value = false
  }
}

// ABA 1: Seleção e Edição de Jogadores
function toggleSelectAll() {
  if (allFilteredSelected.value) {
    const filteredSet = new Set(filteredPlayers.value.map((p) => p.id))
    selectedPlayerIds.value = selectedPlayerIds.value.filter((id) => !filteredSet.has(id))
  } else {
    const merged = new Set([...selectedPlayerIds.value, ...filteredPlayers.value.map((p) => p.id)])
    selectedPlayerIds.value = Array.from(merged)
  }
}

function togglePlayerSelection(id) {
  if (selectedPlayerIds.value.includes(id)) {
    selectedPlayerIds.value = selectedPlayerIds.value.filter((item) => item !== id)
  } else {
    selectedPlayerIds.value.push(id)
  }
}

async function applyBulkStatus(status, isAvailable) {
  if (selectedPlayerIds.value.length === 0) return
  saving.value = true
  try {
    const { data } = await api.post('/admin/players/bulk-status', {
      player_ids: selectedPlayerIds.value,
      status,
      is_available_market: isAvailable,
    })

    const selectedSet = new Set(selectedPlayerIds.value)
    players.value.forEach((p) => {
      if (selectedSet.has(p.id)) {
        p.status = status
        p.is_available_market = isAvailable
      }
    })

    selectedPlayerIds.value = []
    notify('success', data.message || 'Status atualizado em lote!')
  } catch (err) {
    notify('error', err.response?.data?.message || 'Erro na atualização em lote.')
  } finally {
    saving.value = false
  }
}

async function saveSinglePlayer(player) {
  try {
    const { data } = await api.patch(`/admin/players/${player.id}`, {
      position: player.position,
      price: Number(player.price),
      status: player.status,
      is_available_market: Boolean(player.is_available_market),
    })
    notify('success', data.message || `Jogador ${player.name} atualizado.`)
  } catch (err) {
    notify('error', err.response?.data?.message || `Erro ao salvar ${player.name}.`)
  }
}

// ABA 2: Lançar Scouts
async function submitScouts() {
  if (!scoutForm.value.round_id || !scoutForm.value.player_id) {
    notify('error', 'Selecione a rodada e o jogador.')
    return
  }

  saving.value = true
  try {
    const cleanScouts = {}
    for (const [key, val] of Object.entries(scoutForm.value.scouts)) {
      if (Number(val) > 0) {
        cleanScouts[key] = Number(val)
      }
    }

    const { data } = await api.post('/admin/scouts', {
      round_id: Number(scoutForm.value.round_id),
      player_id: Number(scoutForm.value.player_id),
      played: scoutForm.value.played,
      scouts: cleanScouts,
    })

    notify(
      'success',
      data.message || `Scouts salvos! Pontuação calculada: ${data.stat?.points ?? 0} pts.`
    )
  } catch (err) {
    notify('error', err.response?.data?.message || 'Erro ao lançar scouts.')
  } finally {
    saving.value = false
  }
}

// ABA 3: Rodadas e Sincronização
async function updateRoundStatus(round, newStatus) {
  saving.value = true
  try {
    const payload = { status: newStatus }
    if (newStatus === 'aberta' && new Date(round.market_closes_at) <= new Date()) {
      const nextWeek = new Date(Date.now() + 7 * 24 * 60 * 60 * 1000)
      payload.market_closes_at = nextWeek.toISOString()
    }

    const { data } = await api.patch(`/admin/rounds/${round.id}`, payload)
    Object.assign(round, data.round)
    notify('success', `${round.name} atualizada para "${newStatus}".`)
  } catch (err) {
    notify('error', err.response?.data?.message || 'Erro ao atualizar rodada.')
  } finally {
    saving.value = false
  }
}

async function finishRound(round) {
  if (!confirm(`Encerrar a ${round.name} e calcular a valorização (C$) de todos os jogadores?`)) {
    return
  }

  saving.value = true
  try {
    const { data } = await api.post(`/admin/rounds/${round.id}/finish`)
    round.status = 'encerrada'
    notify('success', data.message || `${round.name} encerrada e valorização aplicada!`)
  } catch (err) {
    notify('error', err.response?.data?.message || 'Erro ao encerrar rodada.')
  } finally {
    saving.value = false
  }
}

async function triggerSync(endpoint) {
  saving.value = true
  try {
    const { data } = await api.post(`/admin/sync/${endpoint}`)
    notify('success', data.message || 'Sincronização executada!')
    await loadAdminData()
  } catch (err) {
    notify('error', err.response?.data?.message || 'Erro ao sincronizar com a API externa.')
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  loadAdminData()
  clockTimer = setInterval(() => {
    now.value = Date.now()
  }, 1000)
})

onUnmounted(() => {
  if (clockTimer) clearInterval(clockTimer)
})

</script>

<template>
  <div class="max-w-7xl mx-auto px-4 py-6">
    <!-- Cabeçalho -->
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
      <div>
        <h1 class="text-2xl font-bold text-white">Painel Administrativo</h1>
        <p class="text-sm text-slate-400">
          Gerencie relacionados, posições (LAT/ZAG), preços, scouts e encerramento de rodadas
        </p>
      </div>

      <!-- Navegação de Abas -->
      <div class="flex bg-slate-900 p-1 rounded-xl border border-slate-800">
        <button
          @click="activeTab = 'players'"
          :class="activeTab === 'players' ? 'bg-amber-500 text-slate-950 font-semibold' : 'text-slate-400 hover:text-white'"
          class="px-4 py-2 rounded-lg text-sm flex items-center gap-2 transition cursor-pointer"
        >
          <Users class="w-4 h-4" />
          <span>Elencos & Relacionados</span>
        </button>

        <button
          @click="activeTab = 'scouts'"
          :class="activeTab === 'scouts' ? 'bg-amber-500 text-slate-950 font-semibold' : 'text-slate-400 hover:text-white'"
          class="px-4 py-2 rounded-lg text-sm flex items-center gap-2 transition cursor-pointer"
        >
          <ClipboardCheck class="w-4 h-4" />
          <span>Lançar Scouts</span>
        </button>

        <button
          @click="activeTab = 'rounds'"
          :class="activeTab === 'rounds' ? 'bg-amber-500 text-slate-950 font-semibold' : 'text-slate-400 hover:text-white'"
          class="px-4 py-2 rounded-lg text-sm flex items-center gap-2 transition cursor-pointer"
        >
          <CalendarClock class="w-4 h-4" />
          <span>Rodadas & API</span>
        </button>
      </div>
    </div>

    <!-- Alerta de Feedback -->
    <div
      v-if="feedback.text"
      :class="
        feedback.type === 'error'
          ? 'bg-rose-500/15 border-rose-500/30 text-rose-300'
          : 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300'
      "
      class="mb-6 p-3.5 rounded-xl border text-sm flex items-center justify-between"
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

    <div v-if="loading" class="text-center py-20 text-slate-400">Carregando dados...</div>

    <!-- ========================================================= -->
    <!-- ABA 1: ELENCOS & RELACIONADOS                             -->
    <!-- ========================================================= -->
    <div v-else-if="activeTab === 'players'" class="space-y-4">
      <!-- Barra de Filtros e Ações em Lote -->
      <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
          <div class="relative">
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              v-model="playerFilters.search"
              type="text"
              placeholder="Buscar atleta..."
              class="w-full pl-9 pr-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-sm focus:outline-none focus:border-amber-500"
            />
          </div>

          <select
            v-model="playerFilters.clubId"
            class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-sm text-slate-200 focus:outline-none focus:border-amber-500"
          >
            <option value="">Todos os Clubes ({{ clubs.length }})</option>
            <option v-for="c in clubs" :key="c.id" :value="c.id">{{ c.name }}</option>
          </select>

          <select
            v-model="playerFilters.position"
            class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-sm text-slate-200 focus:outline-none focus:border-amber-500"
          >
            <option value="">Todas as Posições</option>
            <option v-for="pos in POSITIONS" :key="pos" :value="pos">{{ pos }}</option>
          </select>

          <label class="flex items-center gap-2 text-sm text-slate-300 cursor-pointer px-2">
            <input
              v-model="playerFilters.onlyAvailable"
              type="checkbox"
              class="rounded bg-slate-950 border-slate-700 text-amber-500 focus:ring-0"
            />
            <span>Somente no mercado</span>
          </label>
        </div>

        <!-- Ações em lote quando há selecionados -->
        <div
          v-if="selectedPlayerIds.length > 0"
          class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-800"
        >
          <span class="text-sm text-amber-400 font-medium">
            {{ selectedPlayerIds.length }} jogador(es) selecionado(s)
          </span>

          <div class="flex flex-wrap gap-2">
            <button
              @click="applyBulkStatus('provavel', true)"
              :disabled="saving"
              class="px-3.5 py-1.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-semibold text-xs transition cursor-pointer"
            >
              Marcar Provável + Liberar Mercado
            </button>

            <button
              @click="applyBulkStatus('duvida', true)"
              :disabled="saving"
              class="px-3.5 py-1.5 rounded-xl bg-amber-500/20 hover:bg-amber-500/30 text-amber-300 border border-amber-500/40 font-semibold text-xs transition cursor-pointer"
            >
              Marcar Dúvida
            </button>

            <button
              @click="applyBulkStatus('nulo', false)"
              :disabled="saving"
              class="px-3.5 py-1.5 rounded-xl bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 border border-rose-500/40 font-semibold text-xs transition cursor-pointer"
            >
              Ocultar do Mercado
            </button>
          </div>
        </div>
      </div>

      <!-- Tabela de Edição -->
      <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto max-h-[600px]">
          <table class="w-full text-left text-sm">
            <thead class="bg-slate-950 text-slate-400 text-xs uppercase sticky top-0 z-10">
              <tr>
                <th class="p-3.5 w-10">
                  <button @click="toggleSelectAll" class="text-slate-400 hover:text-white cursor-pointer">
                    <CheckSquare v-if="allFilteredSelected" class="w-4 h-4 text-amber-400" />
                    <Square v-else class="w-4 h-4" />
                  </button>
                </th>
                <th class="p-3.5">Atleta</th>
                <th class="p-3.5">Clube</th>
                <th class="p-3.5">Posição</th>
                <th class="p-3.5">Preço (C$)</th>
                <th class="p-3.5">Status</th>
                <th class="p-3.5 text-center">No Mercado</th>
                <th class="p-3.5 text-right">Ação</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/70">
              <tr
                v-for="player in filteredPlayers"
                :key="player.id"
                class="hover:bg-slate-800/40 transition"
              >
                <td class="p-3.5">
                  <button
                    @click="togglePlayerSelection(player.id)"
                    class="text-slate-400 hover:text-white cursor-pointer"
                  >
                    <CheckSquare
                      v-if="selectedPlayerIds.includes(player.id)"
                      class="w-4 h-4 text-amber-400"
                    />
                    <Square v-else class="w-4 h-4" />
                  </button>
                </td>

                <td class="p-3.5 font-medium text-white">{{ player.name }}</td>

                <td class="p-3.5 text-slate-300">
                  <div class="flex items-center gap-2">
                    <img
                      v-if="player.club?.badge_url"
                      :src="player.club.badge_url"
                      class="w-5 h-5 object-contain"
                    />
                    <span>{{ player.club?.short_name }}</span>
                  </div>
                </td>

                <td class="p-3.5">
                  <select
                    v-model="player.position"
                    class="bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 text-xs text-white"
                  >
                    <option v-for="pos in POSITIONS" :key="pos" :value="pos">{{ pos }}</option>
                  </select>
                </td>

                <td class="p-3.5">
                  <input
                    v-model="player.price"
                    type="number"
                    step="0.5"
                    min="1"
                    class="w-20 bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 text-xs text-emerald-400 font-semibold"
                  />
                </td>

                <td class="p-3.5">
                  <select
                    v-model="player.status"
                    class="bg-slate-950 border border-slate-700 rounded-lg px-2 py-1 text-xs text-slate-200"
                  >
                    <option v-for="st in STATUS_OPTIONS" :key="st.value" :value="st.value">
                      {{ st.label }}
                    </option>
                  </select>
                </td>

                <td class="p-3.5 text-center">
                  <input
                    v-model="player.is_available_market"
                    type="checkbox"
                    class="rounded bg-slate-950 border-slate-700 text-emerald-500 focus:ring-0 cursor-pointer"
                  />
                </td>

                <td class="p-3.5 text-right">
                  <button
                    @click="saveSinglePlayer(player)"
                    class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-amber-500 hover:text-slate-950 text-slate-200 text-xs font-semibold inline-flex items-center gap-1 transition cursor-pointer"
                  >
                    <Save class="w-3.5 h-3.5" />
                    Salvar
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ========================================================= -->
    <!-- ABA 2: LANÇAR SCOUTS MANUAIS                              -->
    <!-- ========================================================= -->
    <div v-else-if="activeTab === 'scouts'" class="max-w-3xl bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-5">
      <h2 class="text-lg font-bold text-white">Lançar ou Corrigir Scouts da Rodada</h2>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs text-slate-400 mb-1">Rodada</label>
          <select
            v-model="scoutForm.round_id"
            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white"
          >
            <option v-for="r in rounds" :key="r.id" :value="r.id">
              {{ r.name }} ({{ r.status }})
            </option>
          </select>
        </div>

        <div>
          <label class="block text-xs text-slate-400 mb-1">Filtrar Jogador</label>
          <input
            v-model="scoutPlayerSearch"
            type="text"
            placeholder="Digite o nome para filtrar..."
            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white"
          />
        </div>
      </div>

      <div>
        <label class="block text-xs text-slate-400 mb-1">Selecionar Atleta</label>
        <select
          v-model="scoutForm.player_id"
          class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2.5 text-sm text-white"
        >
          <option value="">Escolha um jogador...</option>
          <option v-for="p in filteredScoutPlayers" :key="p.id" :value="p.id">
            {{ p.name }} ({{ p.club?.short_name }} - {{ p.position }})
          </option>
        </select>
      </div>

      <div class="grid grid-cols-3 sm:grid-cols-5 gap-3 pt-2">
        <div
          v-for="(_, code) in scoutForm.scouts"
          :key="code"
          class="bg-slate-950 border border-slate-800 p-2.5 rounded-xl"
        >
          <label class="block text-xs font-bold text-slate-400 mb-1">{{ code }}</label>
          <input
            v-model.number="scoutForm.scouts[code]"
            type="number"
            min="0"
            class="w-full bg-slate-900 border border-slate-700 rounded-lg px-2 py-1 text-sm text-white"
          />
        </div>
      </div>

      <div class="flex justify-end pt-2">
        <button
          @click="submitScouts"
          :disabled="saving"
          class="px-5 py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-50 text-slate-950 font-semibold text-sm flex items-center gap-2 transition cursor-pointer"
        >
          <Save class="w-4 h-4" />
          Salvar Scouts e Recalcular Pontos
        </button>
      </div>
    </div>

    <!-- ========================================================= -->
    <!-- ABA 3: CONTROLE DE RODADAS & SINCRONIZAÇÃO                -->
    <!-- ========================================================= -->
    <div v-else-if="activeTab === 'rounds'" class="space-y-6">
      <!-- Botões de Sincronização API-Football -->
      <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-4">
        <div>
          <h3 class="font-bold text-white">Integração API-Football</h3>
          <p class="text-xs text-slate-400">
            Atualize os scouts das partidas em andamento ou importe novos contratados
          </p>
        </div>

        <div class="flex flex-wrap gap-2">
          <button
            @click="triggerSync('stats')"
            :disabled="saving"
            class="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-50 text-slate-950 font-semibold text-xs flex items-center gap-1.5 transition cursor-pointer"
          >
            <RefreshCw class="w-3.5 h-3.5" />
            Sincronizar Scouts Agora
          </button>

          <button
            @click="triggerSync('brasileirao')"
            :disabled="saving"
            class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 disabled:opacity-50 text-slate-200 font-semibold text-xs flex items-center gap-1.5 transition cursor-pointer"
          >
            <RefreshCw class="w-3.5 h-3.5" />
            Sincronizar Clubes/Elencos
          </button>
        </div>
      </div>

      <!-- Lista de Rodadas -->
      <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-950 text-slate-400 text-xs uppercase">
            <tr>
              <th class="p-4">Rodada</th>
              <th class="p-4">Fechamento do Mercado</th>
              <th class="p-4">Status</th>
              <th class="p-4 text-right">Ações</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-800/70">
            <tr v-for="round in rounds" :key="round.id" class="hover:bg-slate-800/30">
              <td class="p-4 font-bold text-white">{{ round.name }}</td>
              <td class="p-4 text-slate-300 text-xs">
                {{ new Date(round.market_closes_at).toLocaleString('pt-BR') }}
              </td>
              <td class="p-4">
                <span
                  :class="{
                    'bg-emerald-500/15 text-emerald-400': round.status === 'aberta',
                    'bg-amber-500/15 text-amber-400': round.status === 'em_andamento',
                    'bg-slate-800 text-slate-400': round.status === 'encerrada',
                  }"
                  class="px-2.5 py-1 rounded-full text-xs font-semibold uppercase"
                >
                  {{ getEffectiveStatus(round) === 'em_andamento' ? 'em_andamento' : getEffectiveStatus(round) }}
                </span>
              </td>
              <td class="p-4 text-right space-x-2">
                <button
                  v-if="round.status !== 'aberta'"
                  @click="updateRoundStatus(round, 'aberta')"
                  class="px-3 py-1.5 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-400 text-xs font-semibold inline-flex items-center gap-1 cursor-pointer"
                >
                  <Unlock class="w-3.5 h-3.5" />
                  Abrir
                </button>

                <button
                  v-if="round.status === 'aberta'"
                  @click="updateRoundStatus(round, 'em_andamento')"
                  class="px-3 py-1.5 rounded-lg bg-amber-500/15 hover:bg-amber-500/25 text-amber-400 text-xs font-semibold inline-flex items-center gap-1 cursor-pointer"
                >
                  <Lock class="w-3.5 h-3.5" />
                  Fechar Mercado
                </button>

                <button
                  v-if="round.status !== 'encerrada'"
                  @click="finishRound(round)"
                  class="px-3 py-1.5 rounded-lg bg-rose-500/15 hover:bg-rose-500/25 text-rose-400 text-xs font-semibold inline-flex items-center gap-1 cursor-pointer"
                >
                  <Flag class="w-3.5 h-3.5" />
                  Encerrar & Valorizar
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>