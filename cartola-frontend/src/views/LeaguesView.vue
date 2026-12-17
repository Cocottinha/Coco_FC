<script setup>
import { ref, onMounted } from 'vue'
import api from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { LogOut } from 'lucide-vue-next'
import {
    Trophy,
    Plus,
    KeyRound,
    Users,
    Copy,
    Check,
    Globe,
    Lock,
    Medal,
    ShieldAlert,
    CheckCircle2,
    X,
} from 'lucide-vue-next'
import TeamBadge from '@/components/TeamBadge.vue'
const loading = ref(true)
const submitting = ref(false)
const feedback = ref({ type: '', text: '' })

const myLeagues = ref([])
const publicLeagues = ref([])
const rounds = ref([])

const selectedLeague = ref(null)
const rankingMode = ref('general') // 'general' | 'round'
const selectedRoundId = ref('')
const rankingList = ref([])
const loadingRanking = ref(false)

const showCreateModal = ref(false)
const showJoinModal = ref(false)
const copiedCode = ref(false)

const createForm = ref({
    name: '',
    description: '',
    is_public: true,
})
const auth = useAuthStore()
const inviteCodeInput = ref('')

function notify(type, text) {
    feedback.value = { type, text }
}
async function handleLeaveLeague(league) {
    if (!confirm(`Deseja realmente sair da liga "${league.name}"?`)) return
    submitting.value = true
    try {
        const { data } = await api.delete(`/leagues/${league.id}/leave`)
        notify('success', data.message || 'Você saiu da liga.')
        if (selectedLeague.value?.id === league.id) {
            selectedLeague.value = null
            rankingList.value = []
        }
        await loadLeaguesData()
    } catch (err) {
        notify('error', err.response?.data?.message || 'Não foi possível sair da liga.')
    } finally {
        submitting.value = false
    }
}
async function loadLeaguesData() {
    loading.value = true
    try {
        const { data } = await api.get('/leagues')

        myLeagues.value = data.my_leagues || []
        publicLeagues.value = data.public_leagues || []

        if (myLeagues.value.length > 0 && !selectedLeague.value) {
            await selectLeague(myLeagues.value[0])
        } else if (publicLeagues.value.length > 0 && !selectedLeague.value) {
            await selectLeague(publicLeagues.value[0])
        }
    } catch (err) {
        notify('error', err.response?.data?.message || 'Erro ao carregar ligas.')
    } finally {
        loading.value = false
    }
}

async function selectLeague(league) {
    selectedLeague.value = league
    await fetchRanking()
}

async function fetchRanking() {
    if (!selectedLeague.value) return
    loadingRanking.value = true

    try {
        const params = {
            round_id: rankingMode.value === 'round' && selectedRoundId.value ? selectedRoundId.value : undefined,
            sort: rankingMode.value === 'patrimony' ? 'patrimony' : undefined,
        }

        const { data } = await api.get(`/leagues/${selectedLeague.value.id}`, { params })

        if (data.league) {
            selectedLeague.value = data.league
        }
        if (data.rounds) {
            rounds.value = data.rounds
            if (!selectedRoundId.value && rounds.value.length > 0) {
                selectedRoundId.value = rounds.value[rounds.value.length - 1].id
            }
        }
        rankingList.value = data.ranking || []
    } catch (err) {
        notify('error', err.response?.data?.message || 'Erro ao carregar ranking da liga.')
    } finally {
        loadingRanking.value = false
    }
}

async function handleCreateLeague() {
    if (!createForm.value.name.trim()) return
    submitting.value = true
    feedback.value = { type: '', text: '' }

    try {
        const { data } = await api.post('/leagues', createForm.value)
        showCreateModal.value = false
        createForm.value = { name: '', description: '', is_public: true }

        notify('success', data.message || 'Liga criada com sucesso!')
        await loadLeaguesData()

        if (data.league) {
            await selectLeague(data.league)
        }
    } catch (err) {
        const errors = err.response?.data?.errors
        const msg = errors
            ? Object.values(errors).flat()[0]
            : err.response?.data?.message || 'Erro ao criar liga.'
        notify('error', msg)
    } finally {
        submitting.value = false
    }
}

async function handleJoinByCode() {
    if (!inviteCodeInput.value.trim()) return
    submitting.value = true
    feedback.value = { type: '', text: '' }

    try {
        const { data } = await api.post('/leagues/join', {
            invite_code: inviteCodeInput.value.trim().toUpperCase(),
        })

        showJoinModal.value = false
        inviteCodeInput.value = ''
        notify('success', data.message || 'Você entrou na liga!')
        await loadLeaguesData()

        if (data.league) {
            await selectLeague(data.league)
        }
    } catch (err) {
        const errors = err.response?.data?.errors
        const msg = errors
            ? Object.values(errors).flat()[0]
            : err.response?.data?.message || 'Código de convite inválido.'
        notify('error', msg)
    } finally {
        submitting.value = false
    }
}

async function joinPublicLeague(league) {
    submitting.value = true
    try {
        const { data } = await api.post('/leagues/join', {
            league_id: league.id,
        })
        notify('success', data.message || `Você entrou na liga ${league.name}!`)
        await loadLeaguesData()
        await selectLeague(league)
    } catch (err) {
        notify('error', err.response?.data?.message || 'Não foi possível entrar na liga.')
    } finally {
        submitting.value = false
    }
}

async function copyInviteCode(code) {
  try {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(code)
    } else {
      const textarea = document.createElement('textarea')
      textarea.value = code
      textarea.style.position = 'fixed'
      textarea.style.opacity = '0'
      document.body.appendChild(textarea)
      textarea.focus()
      textarea.select()
      document.execCommand('copy')
      document.body.removeChild(textarea)
    }
    // mantém seu toast/alerta de "Código copiado!" aqui
  } catch (err) {
    console.error('Erro ao copiar código:', err)
  }
}
onMounted(loadLeaguesData)
</script>

<template>
    <div class="max-w-7xl mx-auto px-4 py-6">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-white flex items-center gap-2">
                    <Trophy class="w-6 h-6 text-emerald-400" />
                    <span>Ligas & Rankings</span>
                </h1>
                <p class="text-sm text-slate-400">
                    Dispute o topo da tabela com seus amigos no campeonato geral ou rodada a rodada
                </p>
            </div>

            <div class="flex items-center gap-3">
                <button @click="showJoinModal = true"
                    class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 border border-slate-700 text-slate-200 text-sm font-semibold flex items-center gap-2 transition cursor-pointer">
                    <KeyRound class="w-4 h-4 text-amber-400" />
                    <span>Entrar com Código</span>
                </button>

                <button @click="showCreateModal = true"
                    class="px-4 py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 text-sm font-semibold flex items-center gap-2 transition cursor-pointer">
                    <Plus class="w-4 h-4" />
                    <span>Criar Liga</span>
                </button>
            </div>
        </div>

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

        <div v-if="loading" class="text-center py-20 text-slate-400">Carregando ligas...</div>

        <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- COLUNA ESQUERDA -->
            <div class="lg:col-span-4 space-y-6">
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-400 mb-3 flex items-center gap-2">
                        <Users class="w-4 h-4 text-emerald-400" />
                        <span>Minhas Ligas ({{ myLeagues.length }})</span>
                    </h2>

                    <div v-if="myLeagues.length === 0" class="text-sm text-slate-500 py-6 text-center">
                        Você ainda não participa de nenhuma liga. Crie uma ou entre com um código!
                    </div>

                    <div v-else class="space-y-2">
                        <button v-for="league in myLeagues" :key="league.id" @click="selectLeague(league)" :class="selectedLeague?.id === league.id
                            ? 'bg-emerald-500/15 border-emerald-500/50 text-white'
                            : 'bg-slate-950/70 border-slate-800 hover:border-slate-700 text-slate-300'
                            "
                            class="w-full text-left p-3.5 rounded-xl border transition flex items-center justify-between cursor-pointer">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <Globe v-if="league.is_public" class="w-3.5 h-3.5 text-emerald-400 shrink-0" />
                                    <Lock v-else class="w-3.5 h-3.5 text-amber-400 shrink-0" />
                                    <span class="font-semibold text-sm truncate">{{ league.name }}</span>
                                </div>
                                <p class="text-xs text-slate-400 mt-1">
                                    {{ league.members_count ?? 1 }} participante(s)
                                </p>
                            </div>
                        </button>
                    </div>
                </div>

                <div v-if="publicLeagues.length > 0" class="bg-slate-900 border border-slate-800 rounded-2xl p-4">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-400 mb-3 flex items-center gap-2">
                        <Globe class="w-4 h-4 text-sky-400" />
                        <span>Ligas Públicas Abertas</span>
                    </h2>

                    <div class="space-y-2">
                        <div v-for="pub in publicLeagues" :key="pub.id"
                            class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-white truncate">{{ pub.name }}</p>
                                <p class="text-xs text-slate-400 truncate">
                                    {{ pub.members_count ?? 0 }} membro(s)
                                </p>
                            </div>

                            <button @click="joinPublicLeague(pub)" :disabled="submitting"
                                class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-emerald-500 hover:text-slate-950 text-xs font-semibold transition shrink-0 cursor-pointer">
                                Participar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- COLUNA DIREITA: CLASSIFICAÇÃO -->
            <div class="lg:col-span-8 bg-slate-900 border border-slate-800 rounded-2xl p-5">
                <div v-if="!selectedLeague" class="text-center py-20 text-slate-500 text-sm">
                    Selecione uma liga à esquerda para visualizar a classificação.
                </div>

                <template v-else>
                    <div class="flex flex-wrap items-start justify-between gap-4 pb-5 border-b border-slate-800">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-xl font-bold text-white">{{ selectedLeague.name }}</h2>
                                <span :class="selectedLeague.is_public
                                    ? 'bg-emerald-500/15 text-emerald-400'
                                    : 'bg-amber-500/15 text-amber-400'
                                    " class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full">
                                    {{ selectedLeague.is_public ? 'Pública' : 'Privada' }}
                                </span>
                            </div>
                            <p v-if="selectedLeague.description" class="text-sm text-slate-400 mt-1">
                                {{ selectedLeague.description }}
                            </p>
                        </div>

                        <div v-if="selectedLeague.invite_code"
                            class="flex items-center gap-2 bg-slate-950 border border-slate-800 px-3 py-2 rounded-xl">
                            <span class="text-xs text-slate-400">Convite:</span>
                            <code class="text-sm font-mono font-bold text-amber-400">
                {{ selectedLeague.invite_code }}
              </code>
                            <button @click="copyInviteCode(selectedLeague.invite_code)" title="Copiar código"
                                class="p-1 text-slate-400 hover:text-white transition cursor-pointer">
                                <Check v-if="copiedCode" class="w-4 h-4 text-emerald-400" />
                                <Copy v-else class="w-4 h-4" />
                            </button>
                        </div>

                        <button v-if="selectedLeague.owner_id !== auth.user?.id" type="button" :disabled="submitting"
                            @click="handleLeaveLeague(selectedLeague)"
                            class="px-3 py-2 rounded-xl bg-rose-500/15 hover:bg-rose-500/25 border border-rose-500/30 text-rose-400 text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer">
                            <LogOut class="w-3.5 h-3.5" />
                            <span>Sair da Liga</span>
                        </button>

                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 my-4">
                        <div class="flex bg-slate-950 p-1 rounded-xl border border-slate-800">
                            <button @click="rankingMode = 'general'; fetchRanking()" :class="rankingMode === 'general'
                                ? 'bg-slate-800 text-white font-semibold'
                                : 'text-slate-400 hover:text-white'
                                " class="px-3.5 py-1.5 rounded-lg text-xs transition cursor-pointer">
                                Ranking Geral
                            </button>

                            <button @click="rankingMode = 'round'; fetchRanking()" :class="rankingMode === 'round'
                                ? 'bg-slate-800 text-white font-semibold'
                                : 'text-slate-400 hover:text-white'
                                " class="px-3.5 py-1.5 rounded-lg text-xs transition cursor-pointer">
                                Por Rodada
                            </button>
                            <button @click="rankingMode = 'patrimony'; fetchRanking()"
                                :class="rankingMode === 'patrimony' ? 'bg-slate-800 text-white font-semibold' : 'text-slate-400 hover:text-white'"
                                class="px-3.5 py-1.5 rounded-lg text-xs transition cursor-pointer">
                                Mais Ricos (C$)
                            </button>
                        </div>

                        <select v-if="rankingMode === 'round'" v-model="selectedRoundId" @change="fetchRanking"
                            class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500">
                            <option v-for="r in rounds" :key="r.id" :value="r.id">{{ r.name }}</option>
                        </select>
                    </div>

                    <div v-if="loadingRanking" class="text-center py-12 text-slate-400 text-sm">
                        Atualizando classificação...
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-950/70 text-slate-400 text-xs uppercase">
                                <tr>
                                    <th class="p-3.5 w-14 text-center">Pos.</th>
                                    <th class="p-3.5">Time / Cartoleiro</th>
                                    <th class="p-3.5 text-right">Patrimônio</th>
                                    <th class="p-3.5 text-right">
                                        {{ rankingMode === 'general' ? 'Total Geral' : 'Pts na Rodada' }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/70">
                                <tr v-for="(entry, index) in rankingList" :key="entry.team_id || index"
                                    class="hover:bg-slate-800/30 transition">
                                    <td class="p-3.5 text-center font-bold">
                                        <span v-if="entry.rank === 1"
                                            class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-amber-400/20 text-amber-300">
                                            <Medal class="w-4 h-4" />
                                        </span>
                                        <span v-else-if="entry.rank === 2"
                                            class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-slate-400/20 text-slate-300">
                                            2º
                                        </span>
                                        <span v-else-if="entry.rank === 3"
                                            class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-amber-700/25 text-amber-500">
                                            3º
                                        </span>
                                        <span v-else class="text-slate-400">{{ entry.rank }}º</span>
                                    </td>

                                    <td class="p-3.5">
                                        <div class="flex items-center gap-3">
                                            <TeamBadge :config="entry.badge_config" :team-name="entry.team_name"
                                                :size="34" />
                                            <div class="min-w-0">
                                                <p class="font-bold text-white truncate">{{ entry.team_name }}</p>
                                                <p class="text-xs text-slate-400 truncate">{{ entry.owner_name }}</p>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="p-3.5 text-right text-slate-300 font-medium">
                                        C$ {{ Number(entry.patrimony ?? 100).toFixed(2) }}
                                    </td>

                                    <td class="p-3.5 text-right font-bold text-emerald-400 text-base">
                                        {{ Number(entry.points ?? 0).toFixed(2) }}
                                    </td>
                                </tr>

                                <tr v-if="rankingList.length === 0">
                                    <td colspan="4" class="p-8 text-center text-slate-500">
                                        Nenhum time pontuou nesta liga ainda.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
        </div>

        <!-- MODAL: CRIAR NOVA LIGA -->
        <div v-if="showCreateModal"
            class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
            <div class="w-full max-w-md bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-2xl">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-bold text-white">Criar Nova Liga</h3>
                    <button @click="showCreateModal = false" class="text-slate-400 hover:text-white cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="handleCreateLeague" class="space-y-4">
                    <div>
                        <label class="block text-xs text-slate-400 mb-1">Nome da Liga</label>
                        <input v-model="createForm.name" type="text" required minlength="3"
                            placeholder="Ex: Liga da Firma 2026"
                            class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-sm focus:outline-none focus:border-emerald-500" />
                    </div>

                    <div>
                        <label class="block text-xs text-slate-400 mb-1">Descrição (opcional)</label>
                        <textarea v-model="createForm.description" rows="2" placeholder="Regras ou prêmio da liga..."
                            class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-sm focus:outline-none focus:border-emerald-500"></textarea>
                    </div>

                    <label class="flex items-center gap-2.5 text-sm text-slate-300 cursor-pointer">
                        <input v-model="createForm.is_public" type="checkbox"
                            class="rounded bg-slate-950 border-slate-700 text-emerald-500 focus:ring-0" />
                        <span>Liga Pública (visível para qualquer cartoleiro entrar)</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showCreateModal = false"
                            class="px-4 py-2 rounded-xl border border-slate-700 text-slate-300 text-sm cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit" :disabled="submitting"
                            class="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-semibold text-sm cursor-pointer">
                            {{ submitting ? 'Criando...' : 'Criar Liga' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: ENTRAR POR CÓDIGO -->
        <div v-if="showJoinModal"
            class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
            <div class="w-full max-w-sm bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-2xl">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-bold text-white">Entrar com Código</h3>
                    <button @click="showJoinModal = false" class="text-slate-400 hover:text-white cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="handleJoinByCode" class="space-y-4">
                    <div>
                        <label class="block text-xs text-slate-400 mb-1">Código de Convite (8 caracteres)</label>
                        <input v-model="inviteCodeInput" type="text" required maxlength="8" placeholder="Ex: A1B2C3D4"
                            class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-sm font-mono uppercase tracking-wider focus:outline-none focus:border-emerald-500" />
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showJoinModal = false"
                            class="px-4 py-2 rounded-xl border border-slate-700 text-slate-300 text-sm cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit" :disabled="submitting"
                            class="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-semibold text-sm cursor-pointer">
                            {{ submitting ? 'Entrando...' : 'Entrar na Liga' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>