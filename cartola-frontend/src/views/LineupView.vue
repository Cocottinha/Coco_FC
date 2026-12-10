<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useAuthStore } from '@/stores/auth'
import api from '@/services/api'
import {
    Clock,
    Coins,
    Crown,
    Search,
    Trash2,
    Save,
    ShieldAlert,
    CheckCircle2,
    Plus,
    X,
} from 'lucide-vue-next'
import LineupHistoryModal from '../components/LineupHistoryModal.vue'
import PlayerScoutsModal from '../components/PlayerScoutsModal.vue'

const selectedScoutPlayerId = ref(null)
const showScoutsModal = ref(false)
const matches = ref([])
const rightTab = ref('market')

const openPlayerScouts = (player) => {
    if (!player?.id) return
    selectedScoutPlayerId.value = player.id
    showScoutsModal.value = true
}

const showHistoryModal = ref(false)
const auth = useAuthStore()

// Esquemas táticos idênticos ao StoreLineupRequest do Laravel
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

// Estado da Rodada e Mercado
const loading = ref(true)
const saving = ref(false)
const round = ref(null)
const isMarketOpen = ref(false)
const clubs = ref([])
const allPlayers = ref([])
const savedLineupPoints = ref(0)

// Estado da Escalação Atual (Titulares + Banco de Reservas)
const formation = ref('4-3-3')
const selectedPlayers = ref([]) // Array de objetos Player titulares (até 12)
const benchPlayers = ref([]) // Array de objetos Player reservas (até 5)
const activeBenchPos = ref(null) // Posição ativa sendo preenchida no banco
const captainId = ref(null)

// Filtros do Mercado
const filters = ref({
    position: '',
    clubId: '',
    search: '',
    maxPrice: '',
})

// Feedback
const feedback = ref({ type: '', text: '' })

// Contador Regressivo
const countdownText = ref('--:--:--')
let timerInterval = null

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

// Computeds financeiros e táticos
const patrimony = computed(() => Number(auth.team?.patrimony ?? 100))

// Apenas os 12 titulares consomem Cartoletas (o banco é gratuito)
const totalCost = computed(() =>
    selectedPlayers.value.reduce((sum, p) => sum + Number(p.price), 0)
)

const remainingBudget = computed(() => patrimony.value - totalCost.value)

const selectedIdsSet = computed(() => new Set(selectedPlayers.value.map((p) => p.id)))
const benchIdsSet = computed(() => new Set(benchPlayers.value.map((p) => p.id)))

const BENCH_POSITIONS = computed(() => {
    const counts = FORMATIONS[formation.value] || {}
    return ['GOL', 'LAT', 'ZAG', 'MEI', 'ATA'].filter((pos) => (counts[pos] || 0) > 0)
})

const canSave = computed(() => {
    return (
        isMarketOpen.value &&
        selectedPlayers.value.length === 12 &&
        captainId.value !== null &&
        remainingBudget.value >= 0 &&
        !saving.value
    )
})

// Gera os slots visuais do campinho para uma posição
function getSlotsForPosition(pos) {
    const required = FORMATIONS[formation.value][pos] || 0
    const current = selectedPlayers.value.filter((p) => p.position === pos)
    const slots = []

    for (let i = 0; i < required; i++) {
        slots.push(current[i] || null)
    }
    return slots
}

// Linha defensiva unificada (LAT esq + ZAGs + LAT dir)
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

// Helpers do Banco de Reservas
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
}

function removeBenchPlayer(playerId) {
    if (!isMarketOpen.value) return
    benchPlayers.value = benchPlayers.value.filter((p) => p.id !== playerId)
}

// Jogadores filtrados na lista lateral
const filteredMarketPlayers = computed(() => {
    return allPlayers.value.filter((p) => {
        if (filters.value.position && p.position !== filters.value.position) return false
        if (filters.value.clubId && p.club_id !== Number(filters.value.clubId)) return false
        if (filters.value.maxPrice && Number(p.price) > Number(filters.value.maxPrice)) return false
        if (
            filters.value.search &&
            !p.name.toLowerCase().includes(filters.value.search.toLowerCase())
        ) {
            return false
        }
        return true
    })
})

// Ações de Escalação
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

    // Remove reservas de posições que deixaram de existir no novo esquema (ex: LAT no 3-5-2)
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

    // Modo de seleção do Banco de Reservas
    if (activeBenchPos.value && activeBenchPos.value === player.position) {
        const maxAllowed = cheapestStarterPrice(player.position)
        if (maxAllowed === null) {
            feedback.value = {
                type: 'error',
                text: `Escale primeiro um titular de ${POSITION_LABELS[player.position]}.`,
            }
            return
        }

        if (Number(player.price) > maxAllowed) {
            feedback.value = {
                type: 'error',
                text: `O reserva ${player.name} (${player.position}) deve custar no máximo C$ ${maxAllowed.toFixed(2)}.`,
            }
            return
        }

        benchPlayers.value = [
            ...benchPlayers.value.filter((p) => p.position !== player.position),
            player,
        ]
        activeBenchPos.value = null
        filters.value.maxPrice = ''
        return
    }

    // Modo Titular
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

    // Se havia reserva na posição, valida se ainda respeita o teto do titular mais barato restante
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
}

async function saveLineup() {
    if (!canSave.value) return
    saving.value = true
    feedback.value = { type: '', text: '' }

    try {
        const payload = {
            formation: formation.value,
            starter_ids: selectedPlayers.value.map((p) => p.id),
            bench_ids: benchPlayers.value.map((p) => p.id),
            captain_player_id: captainId.value,
        }

        const { data } = await api.post('/lineup', payload)
        savedLineupPoints.value = Number(data.lineup?.total_points ?? 0)
        feedback.value = { type: 'success', text: data.message || 'Escalação salva com sucesso!' }
    } catch (err) {
        const errors = err.response?.data?.errors
        const msg = errors
            ? Object.values(errors).flat()[0]
            : err.response?.data?.message || 'Erro ao salvar escalação.'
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
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Barra Superior da Rodada & Resumo Financeiro -->
        <div
            class="bg-slate-900 border border-slate-800 rounded-2xl p-4 mb-6 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-xl font-bold text-white">{{ round?.name || 'Rodada' }}</h1>
                        <span :class="isMarketOpen
                            ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30'
                            : 'bg-rose-500/15 text-rose-400 border-rose-500/30'
                            " class="text-xs font-semibold px-2.5 py-0.5 rounded-full border">
                            {{ isMarketOpen ? 'Mercado Aberto' : 'Mercado Fechado' }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-400 mt-1 flex items-center gap-1.5">
                        <Clock class="w-3.5 h-3.5 text-amber-400" />
                        <span>Fechamento em:</span>
                        <strong class="text-slate-200 font-mono">{{ countdownText }}</strong>
                    </p>
                </div>
            </div>

            <!-- Métricas do Time -->
            <div class="flex flex-wrap items-center gap-3 sm:gap-6">
                <div class="bg-slate-950/70 border border-slate-800 px-3.5 py-2 rounded-xl">
                    <span class="block text-[11px] uppercase tracking-wider text-slate-400">Preço do Time</span>
                    <span class="text-sm font-bold text-white">C$ {{ totalCost.toFixed(2) }}</span>
                </div>

                <div class="bg-slate-950/70 border border-slate-800 px-3.5 py-2 rounded-xl">
                    <span class="block text-[11px] uppercase tracking-wider text-slate-400">Restante</span>
                    <span :class="remainingBudget < 0 ? 'text-rose-400' : 'text-emerald-400'"
                        class="text-sm font-bold flex items-center gap-1">
                        <Coins class="w-3.5 h-3.5" />
                        C$ {{ remainingBudget.toFixed(2) }}
                    </span>
                </div>

                <div class="bg-slate-950/70 border border-slate-800 px-3.5 py-2 rounded-xl">
                    <span class="block text-[11px] uppercase tracking-wider text-slate-400">Pontuação</span>
                    <span class="text-sm font-bold text-amber-400">{{ savedLineupPoints.toFixed(2) }} pts</span>
                </div>
            </div>
        </div>

        <!-- Alerta de Feedback -->
        <div v-if="feedback.text" :class="feedback.type === 'error'
            ? 'bg-rose-500/15 border-rose-500/30 text-rose-300'
            : 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300'
            " class="mb-6 p-3.5 rounded-xl border text-sm flex items-center justify-between">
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

        <!-- Grid Principal: Campinho + Banco (Esquerda) + Mercado & Jogos (Direita) -->
        <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- COLUNA ESQUERDA: CAMPINHO & BANCO -->
            <div class="lg:col-span-7 space-y-4">
                <!-- Controles Táticos e Botão Salvar -->
                <div
                    class="bg-slate-900 border border-slate-800 rounded-2xl p-3.5 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <label class="text-xs font-medium text-slate-400">Esquema:</label>
                        <select v-model="formation" @change="onFormationChange"
                            class="bg-slate-950 border border-slate-700 text-white text-sm rounded-xl px-3 py-1.5 focus:outline-none focus:border-emerald-500">
                            <option v-for="(_, key) in FORMATIONS" :key="key" :value="key">
                                {{ key }}
                            </option>
                        </select>

                        <span class="text-xs text-slate-400 ml-2">
                            Escalados: <strong class="text-white">{{ selectedPlayers.length }}/12</strong>
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <button v-if="isMarketOpen && (selectedPlayers.length > 0 || benchPlayers.length > 0)"
                            type="button" @click="clearLineup"
                            class="px-3 py-1.5 rounded-xl border border-slate-700 hover:bg-slate-800 text-slate-300 text-xs font-medium flex items-center gap-1.5 transition cursor-pointer">
                            <Trash2 class="w-3.5 h-3.5" />
                            Limpar
                        </button>

                        <button type="button" :disabled="!canSave" @click="saveLineup"
                            class="px-4 py-1.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-40 disabled:cursor-not-allowed text-slate-950 font-semibold text-sm flex items-center gap-1.5 transition cursor-pointer">
                            <Save class="w-4 h-4" />
                            {{ saving ? 'Salvando...' : 'Salvar Escalação' }}
                        </button>

                        <button type="button" @click="showHistoryModal = true"
                            class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-sm font-semibold transition flex items-center gap-2 cursor-pointer">
                            <span>Histórico</span>
                        </button>
                    </div>
                </div>

                <!-- O Campinho de Futebol -->
                <div
                    class="relative rounded-2xl border-2 border-emerald-800/70 bg-gradient-to-b from-emerald-950 via-emerald-900/90 to-emerald-950 p-4 sm:p-6 shadow-2xl overflow-hidden select-none">
                    <!-- Linhas decorativas do gramado -->
                    <div class="pointer-events-none absolute inset-4 border border-white/15 rounded-xl"></div>
                    <div class="pointer-events-none absolute inset-x-4 top-1/2 border-t border-white/15"></div>
                    <div
                        class="pointer-events-none absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-28 h-28 rounded-full border border-white/15">
                    </div>

                    <div class="relative z-10 flex flex-col justify-between gap-7 min-h-[540px]">
                        <!-- LINHA 1: ATACANTES -->
                        <div class="flex justify-around items-center">
                            <div v-for="(player, idx) in getSlotsForPosition('ATA')" :key="'ata-' + idx"
                                class="flex flex-col items-center">
                                <div v-if="player" @click="openPlayerScouts(player)"
                                    class="group relative w-24 sm:w-28 bg-slate-900/95 border border-slate-700 hover:border-emerald-500/60 rounded-xl p-2 text-center shadow-lg cursor-pointer transition">
                                    <button type="button" @click.stop="setCaptain(player)"
                                        :title="captainId === player.id ? 'Capitão (1.5x)' : 'Definir como Capitão'"
                                        :class="captainId === player.id
                                            ? 'bg-amber-400 text-slate-950'
                                            : 'bg-slate-800 text-slate-400 hover:text-amber-300'
                                            "
                                        class="absolute -top-2 -left-2 w-6 h-6 rounded-full flex items-center justify-center shadow cursor-pointer transition">
                                        <Crown class="w-3.5 h-3.5" />
                                    </button>

                                    <button v-if="isMarketOpen" type="button" @click.stop="removePlayer(player.id)"
                                        class="absolute -top-2 -right-2 w-6 h-6 rounded-full bg-rose-500 text-white flex items-center justify-center shadow opacity-90 hover:opacity-100 cursor-pointer">
                                        <X class="w-3.5 h-3.5" />
                                    </button>

                                    <img v-if="player.club?.badge_url" :src="player.club.badge_url"
                                        :alt="player.club.short_name" class="w-7 h-7 mx-auto object-contain mb-1" />
                                    <div v-else class="text-[10px] font-bold text-emerald-400 mb-1">
                                        {{ player.club?.short_name }}
                                    </div>

                                    <p class="text-xs font-semibold text-white truncate">{{ player.name }}</p>
                                    <p class="text-[11px] text-emerald-400 font-medium">
                                        C$ {{ Number(player.price).toFixed(2) }}
                                    </p>
                                </div>

                                <button v-else type="button" @click="focusPositionFilter('ATA')"
                                    class="w-20 h-20 rounded-full border-2 border-dashed border-white/35 hover:border-emerald-300 bg-black/25 hover:bg-black/40 flex flex-col items-center justify-center text-white/80 transition cursor-pointer">
                                    <Plus class="w-4 h-4" />
                                    <span class="text-[11px] font-bold">ATA</span>
                                </button>
                            </div>
                        </div>

                        <!-- LINHA 2: MEIAS -->
                        <div class="flex justify-around items-center">
                            <div v-for="(player, idx) in getSlotsForPosition('MEI')" :key="'mei-' + idx"
                                class="flex flex-col items-center">
                                <div v-if="player" @click="openPlayerScouts(player)"
                                    class="relative w-24 sm:w-28 bg-slate-900/95 border border-slate-700 hover:border-emerald-500/60 rounded-xl p-2 text-center shadow-lg cursor-pointer transition">
                                    <button type="button" @click.stop="setCaptain(player)" :class="captainId === player.id
                                        ? 'bg-amber-400 text-slate-950'
                                        : 'bg-slate-800 text-slate-400 hover:text-amber-300'
                                        "
                                        class="absolute -top-2 -left-2 w-6 h-6 rounded-full flex items-center justify-center shadow cursor-pointer transition">
                                        <Crown class="w-3.5 h-3.5" />
                                    </button>

                                    <button v-if="isMarketOpen" type="button" @click.stop="removePlayer(player.id)"
                                        class="absolute -top-2 -right-2 w-6 h-6 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer">
                                        <X class="w-3.5 h-3.5" />
                                    </button>

                                    <img v-if="player.club?.badge_url" :src="player.club.badge_url"
                                        :alt="player.club.short_name" class="w-7 h-7 mx-auto object-contain mb-1" />
                                    <div v-else class="text-[10px] font-bold text-emerald-400 mb-1">
                                        {{ player.club?.short_name }}
                                    </div>

                                    <p class="text-xs font-semibold text-white truncate">{{ player.name }}</p>
                                    <p class="text-[11px] text-emerald-400 font-medium">
                                        C$ {{ Number(player.price).toFixed(2) }}
                                    </p>
                                </div>

                                <button v-else type="button" @click="focusPositionFilter('MEI')"
                                    class="w-20 h-20 rounded-full border-2 border-dashed border-white/35 hover:border-emerald-300 bg-black/25 hover:bg-black/40 flex flex-col items-center justify-center text-white/80 transition cursor-pointer">
                                    <Plus class="w-4 h-4" />
                                    <span class="text-[11px] font-bold">MEI</span>
                                </button>
                            </div>
                        </div>

                        <!-- LINHA 3: DEFESA (LATERAIS + ZAGUEIROS) -->
                        <div class="flex justify-around items-center">
                            <div v-for="(slot, idx) in defenseSlots" :key="'def-' + idx"
                                class="flex flex-col items-center">
                                <div v-if="slot.player" @click="openPlayerScouts(slot.player)"
                                    class="relative w-24 sm:w-28 bg-slate-900/95 border border-slate-700 hover:border-emerald-500/60 rounded-xl p-2 text-center shadow-lg cursor-pointer transition">
                                    <button type="button" @click.stop="setCaptain(slot.player)" :class="captainId === slot.player.id
                                        ? 'bg-amber-400 text-slate-950'
                                        : 'bg-slate-800 text-slate-400 hover:text-amber-300'
                                        "
                                        class="absolute -top-2 -left-2 w-6 h-6 rounded-full flex items-center justify-center shadow cursor-pointer transition">
                                        <Crown class="w-3.5 h-3.5" />
                                    </button>

                                    <button v-if="isMarketOpen" type="button" @click.stop="removePlayer(slot.player.id)"
                                        class="absolute -top-2 -right-2 w-6 h-6 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer">
                                        <X class="w-3.5 h-3.5" />
                                    </button>

                                    <img v-if="slot.player.club?.badge_url" :src="slot.player.club.badge_url"
                                        :alt="slot.player.club.short_name"
                                        class="w-7 h-7 mx-auto object-contain mb-1" />
                                    <div v-else class="text-[10px] font-bold text-emerald-400 mb-1">
                                        {{ slot.player.club?.short_name }}
                                    </div>

                                    <p class="text-xs font-semibold text-white truncate">{{ slot.player.name }}</p>
                                    <p class="text-[11px] text-emerald-400 font-medium">
                                        C$ {{ Number(slot.player.price).toFixed(2) }}
                                    </p>
                                </div>

                                <button v-else type="button" @click="focusPositionFilter(slot.pos)"
                                    class="w-20 h-20 rounded-full border-2 border-dashed border-white/35 hover:border-emerald-300 bg-black/25 hover:bg-black/40 flex flex-col items-center justify-center text-white/80 transition cursor-pointer">
                                    <Plus class="w-4 h-4" />
                                    <span class="text-[11px] font-bold">{{ slot.pos }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- LINHA 4: GOLEIRO & TÉCNICO -->
                        <div class="relative flex justify-center items-center">
                            <div v-for="(player, idx) in getSlotsForPosition('GOL')" :key="'gol-' + idx"
                                class="flex flex-col items-center">
                                <div v-if="player" @click="openPlayerScouts(player)"
                                    class="relative w-24 sm:w-28 bg-slate-900/95 border border-slate-700 hover:border-emerald-500/60 rounded-xl p-2 text-center shadow-lg cursor-pointer transition">
                                    <button type="button" @click.stop="setCaptain(player)" :class="captainId === player.id
                                        ? 'bg-amber-400 text-slate-950'
                                        : 'bg-slate-800 text-slate-400 hover:text-amber-300'
                                        "
                                        class="absolute -top-2 -left-2 w-6 h-6 rounded-full flex items-center justify-center shadow cursor-pointer transition">
                                        <Crown class="w-3.5 h-3.5" />
                                    </button>

                                    <button v-if="isMarketOpen" type="button" @click.stop="removePlayer(player.id)"
                                        class="absolute -top-2 -right-2 w-6 h-6 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer">
                                        <X class="w-3.5 h-3.5" />
                                    </button>

                                    <img v-if="player.club?.badge_url" :src="player.club.badge_url"
                                        :alt="player.club.short_name" class="w-7 h-7 mx-auto object-contain mb-1" />
                                    <p class="text-xs font-semibold text-white truncate">{{ player.name }}</p>
                                    <p class="text-[11px] text-emerald-400 font-medium">
                                        C$ {{ Number(player.price).toFixed(2) }}
                                    </p>
                                </div>

                                <button v-else type="button" @click="focusPositionFilter('GOL')"
                                    class="w-20 h-20 rounded-full border-2 border-dashed border-white/35 hover:border-emerald-300 bg-black/25 hover:bg-black/40 flex flex-col items-center justify-center text-white/80 transition cursor-pointer">
                                    <Plus class="w-4 h-4" />
                                    <span class="text-[11px] font-bold">GOL</span>
                                </button>
                            </div>

                            <!-- Técnico no Canto Inferior Esquerdo -->
                            <div v-for="(coach, idx) in getSlotsForPosition('TEC')" :key="'tec-' + idx"
                                class="absolute left-0 bottom-0">
                                <div v-if="coach" @click="openPlayerScouts(coach)"
                                    class="relative w-24 bg-slate-900/95 border border-amber-500/40 hover:border-amber-400 rounded-xl p-2 text-center shadow-lg cursor-pointer transition">
                                    <button v-if="isMarketOpen" type="button" @click.stop="removePlayer(coach.id)"
                                        class="absolute -top-2 -right-2 w-6 h-6 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer">
                                        <X class="w-3.5 h-3.5" />
                                    </button>

                                    <span class="block text-[9px] uppercase tracking-wider text-amber-400 font-bold">
                                        Técnico
                                    </span>
                                    <p class="text-xs font-semibold text-white truncate">{{ coach.name }}</p>
                                    <p class="text-[11px] text-emerald-400 font-medium">
                                        C$ {{ Number(coach.price).toFixed(2) }}
                                    </p>
                                </div>

                                <button v-else type="button" @click="focusPositionFilter('TEC')"
                                    class="w-16 h-16 rounded-xl border-2 border-dashed border-amber-400/40 hover:border-amber-300 bg-black/30 flex flex-col items-center justify-center text-amber-300 transition cursor-pointer">
                                    <Plus class="w-4 h-4" />
                                    <span class="text-[10px] font-bold">TEC</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- BANCO DE RESERVAS (SUPLENTES) -->
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-300">
                                Banco de Reservas
                            </span>
                            <span class="text-[11px] text-slate-400">
                                ({{ benchPlayers.length }}/{{ BENCH_POSITIONS.length }} — grátis, até o valor do titular mais barato)
                            </span>
                        </div>

                        <span
                            v-if="activeBenchPos"
                            class="text-xs text-amber-400 font-semibold flex items-center gap-2"
                        >
                            Escolhendo reserva de {{ activeBenchPos }}
                            <button
                                type="button"
                                @click="activeBenchPos = null; filters.maxPrice = ''"
                                class="underline cursor-pointer"
                            >
                                cancelar
                            </button>
                        </span>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                        <div
                            v-for="pos in BENCH_POSITIONS"
                            :key="'bench-' + pos"
                            class="flex flex-col"
                        >
                            <div
                                v-if="getBenchPlayerForPosition(pos)"
                                @click="openPlayerScouts(getBenchPlayerForPosition(pos))"
                                class="relative bg-slate-950 border border-slate-700 hover:border-emerald-500/50 rounded-xl p-2.5 text-center cursor-pointer transition"
                            >
                                <button
                                    v-if="isMarketOpen"
                                    type="button"
                                    @click.stop="removeBenchPlayer(getBenchPlayerForPosition(pos).id)"
                                    class="absolute -top-2 -right-2 w-5 h-5 rounded-full bg-rose-500 text-white flex items-center justify-center shadow cursor-pointer"
                                >
                                    <X class="w-3 h-3" />
                                </button>

                                <span class="inline-block text-[10px] font-bold px-1.5 py-0.5 rounded bg-slate-800 text-slate-300 mb-1">
                                    {{ pos }}
                                </span>
                                <p class="text-xs font-semibold text-white truncate">
                                    {{ getBenchPlayerForPosition(pos).name }}
                                </p>
                                <p class="text-[11px] text-emerald-400 font-medium">
                                    C$ {{ Number(getBenchPlayerForPosition(pos).price).toFixed(2) }}
                                </p>
                            </div>

                            <button
                                v-else
                                type="button"
                                @click="focusBenchSlot(pos)"
                                :class="
                                    activeBenchPos === pos
                                        ? 'border-amber-400 bg-amber-500/10 text-amber-300'
                                        : 'border-slate-700 hover:border-emerald-400 bg-slate-950/60 text-slate-400'
                                "
                                class="h-[78px] rounded-xl border border-dashed flex flex-col items-center justify-center gap-1 transition cursor-pointer"
                            >
                                <Plus class="w-4 h-4" />
                                <span class="text-[11px] font-bold">{{ pos }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- COLUNA DIREITA: MERCADO & JOGOS DA RODADA -->
            <div class="lg:col-span-5 bg-slate-900 border border-slate-800 rounded-2xl p-4 flex flex-col h-[760px]">
                <!-- Cabeçalho com Abas -->
                <div class="flex items-center justify-between gap-2 mb-3 pb-3 border-b border-slate-800">
                    <div class="flex bg-slate-950 p-1 rounded-xl border border-slate-800">
                        <button
                            type="button"
                            @click="rightTab = 'market'"
                            :class="rightTab === 'market' ? 'bg-slate-800 text-white font-semibold' : 'text-slate-400 hover:text-white'"
                            class="px-3 py-1.5 rounded-lg text-xs transition cursor-pointer whitespace-nowrap"
                        >
                            Mercado ({{ filteredMarketPlayers.length }})
                        </button>
                        <button
                            type="button"
                            @click="rightTab = 'matches'"
                            :class="rightTab === 'matches' ? 'bg-slate-800 text-white font-semibold' : 'text-slate-400 hover:text-white'"
                            class="px-3 py-1.5 rounded-lg text-xs transition cursor-pointer whitespace-nowrap"
                        >
                            Jogos ({{ matches.length }})
                        </button>
                    </div>

                    <button
                        v-if="rightTab === 'market' && (filters.position || filters.clubId || filters.search || filters.maxPrice)"
                        type="button"
                        @click="filters = { position: '', clubId: '', search: '', maxPrice: '' }; activeBenchPos = null"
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
                                {{ m.kickoff_at ? new Date(m.kickoff_at).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : 'A definir' }}
                            </span>
                            <span
                                class="px-2 py-0.5 rounded font-semibold uppercase text-[10px]"
                                :class="m.status === 'finished' ? 'bg-slate-800 text-slate-300' : m.status === 'live' ? 'bg-rose-500/20 text-rose-400' : 'bg-emerald-500/15 text-emerald-400'"
                            >
                                {{ m.status === 'finished' ? 'Encerrado' : m.status === 'live' ? 'Ao Vivo' : 'Agendado' }}
                            </span>
                        </div>

                        <div class="grid grid-cols-3 items-center gap-2">
                            <button
                                type="button"
                                @click="filters.clubId = m.home_club.id; rightTab = 'market'"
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
                                @click="filters.clubId = m.away_club.id; rightTab = 'market'"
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
                    <!-- Filtros -->
                    <div class="space-y-2.5 mb-3">
                        <div class="relative">
                            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input v-model="filters.search" type="text" placeholder="Buscar jogador..."
                                class="w-full pl-9 pr-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-sm focus:outline-none focus:border-emerald-500" />
                        </div>

                        <div class="grid grid-cols-3 gap-2">
                            <select v-model="filters.position"
                                class="bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-slate-200 focus:outline-none focus:border-emerald-500">
                                <option value="">Todas Pos.</option>
                                <option v-for="(label, code) in POSITION_LABELS" :key="code" :value="code">
                                    {{ code }} - {{ label }}
                                </option>
                            </select>

                            <select v-model="filters.clubId"
                                class="bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-slate-200 focus:outline-none focus:border-emerald-500">
                                <option value="">Todos Clubes</option>
                                <option v-for="club in clubs" :key="club.id" :value="club.id">
                                    {{ club.name }}
                                </option>
                            </select>

                            <input v-model="filters.maxPrice" type="number" step="0.5" min="1" placeholder="Preço máx."
                                class="bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-slate-200 focus:outline-none focus:border-emerald-500" />
                        </div>
                    </div>

                    <!-- Lista Scrollável de Atletas -->
                    <div class="flex-1 overflow-y-auto space-y-2 pr-1">
                        <div v-for="player in filteredMarketPlayers" :key="player.id"
                            @click="openPlayerScouts(player)"
                            class="flex items-center justify-between p-2.5 rounded-xl bg-slate-950/80 border border-slate-800/80 hover:border-emerald-500/50 transition cursor-pointer">
                            <div class="flex items-center gap-3 min-w-0">
                                <img v-if="player.club?.badge_url" :src="player.club.badge_url"
                                    :alt="player.club.short_name" class="w-8 h-8 object-contain shrink-0" />
                                <div v-else
                                    class="w-8 h-8 rounded-lg bg-slate-800 flex items-center justify-center text-xs font-bold shrink-0">
                                    {{ player.club?.short_name }}
                                </div>

                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-sm font-semibold text-white truncate">{{ player.name }}</span>
                                        <span
                                            class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-slate-800 text-slate-300">
                                            {{ player.position }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-3 text-xs text-slate-400 mt-0.5">
                                        <span>{{ player.club?.short_name }}</span>
                                        <span>Média: <strong class="text-slate-300">{{
                                            Number(player.average_points).toFixed(1) }}</strong></span>
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-3 shrink-0">
                                <span class="text-sm font-bold text-emerald-400">
                                    C$ {{ Number(player.price).toFixed(2) }}
                                </span>

                                <button v-if="selectedIdsSet.has(player.id)" type="button" :disabled="!isMarketOpen"
                                    @click.stop="removePlayer(player.id)"
                                    class="px-3 py-1.5 rounded-lg bg-rose-500/15 hover:bg-rose-500/25 text-rose-400 border border-rose-500/30 text-xs font-semibold transition cursor-pointer">
                                    Vender
                                </button>

                                <button v-else-if="benchIdsSet.has(player.id)" type="button" :disabled="!isMarketOpen"
                                    @click.stop="removeBenchPlayer(player.id)"
                                    class="px-3 py-1.5 rounded-lg bg-amber-500/15 hover:bg-amber-500/25 text-amber-300 border border-amber-500/30 text-xs font-semibold transition cursor-pointer">
                                    Banco
                                </button>

                                <button v-else type="button"
                                    :disabled="!isMarketOpen || (!activeBenchPos && Number(player.price) > remainingBudget)"
                                    @click.stop="buyPlayer(player)"
                                    class="px-3 py-1.5 rounded-lg bg-emerald-500 hover:bg-emerald-400 disabled:opacity-35 disabled:cursor-not-allowed text-slate-950 text-xs font-bold transition cursor-pointer">
                                    {{ activeBenchPos === player.position ? 'Reservar' : 'Comprar' }}
                                </button>
                            </div>
                        </div>

                        <div v-if="filteredMarketPlayers.length === 0" class="text-center py-10 text-sm text-slate-500">
                            Nenhum jogador encontrado com esses filtros.
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <LineupHistoryModal v-model="showHistoryModal" />
        <PlayerScoutsModal :player-id="selectedScoutPlayerId" v-model="showScoutsModal" />
    </div>
</template>