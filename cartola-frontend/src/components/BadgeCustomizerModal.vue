<script setup>
import { ref, watch } from 'vue'
import { useAuthStore } from '@/stores/auth'
import api from '@/services/api'
import TeamBadge from './TeamBadge.vue'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue'])
const auth = useAuthStore()

const teamName = ref('')
const form = ref({
  shape: 'shield',
  pattern: 'halves',
  primary_color: '#10b981',
  secondary_color: '#0f172a',
})
const saving = ref(false)
const errorMsg = ref('')

const SHAPES = [
  { id: 'shield', label: 'Clássico' },
  { id: 'circle', label: 'Circular' },
  { id: 'hexagon', label: 'Hexágono' },
  { id: 'diamond', label: 'Losango' },
  { id: 'banner', label: 'Flâmula' },
]

const PATTERNS = [
  { id: 'solid', label: 'Sólido' },
  { id: 'halves', label: 'Meio a Meio' },
  { id: 'stripes', label: 'Listrado' },
  { id: 'sash', label: 'Faixa' },
  { id: 'cross', label: 'Cruz' },
]

const PRESET_COLORS = [
  '#10b981', '#ef4444', '#3b82f6', '#f59e0b',
  '#8b5cf6', '#ec4899', '#ffffff', '#0f172a',
]

watch(
  () => props.modelValue,
  (isOpen) => {
    if (isOpen && auth.team) {
      errorMsg.value = ''
      teamName.value = auth.team.name || ''
      const cfg = auth.team.badge_config || {}
      form.value = {
        shape: cfg.shape || 'shield',
        pattern: cfg.pattern || 'halves',
        primary_color: cfg.primary_color || '#10b981',
        secondary_color: cfg.secondary_color || '#0f172a',
      }
    }
  }
)

const close = () => emit('update:modelValue', false)

const saveBadge = async () => {
  saving.value = true
  errorMsg.value = ''
  try {
    const { data } = await api.patch('/team/badge', {
      name: teamName.value,
      badge_config: form.value,
    })
    if (auth.team && data.team) {
      auth.team.name = data.team.name
      auth.team.badge_config = data.team.badge_config
    }
    close()
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Erro ao salvar escudo.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="modelValue"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm"
      @click.self="close"
    >
      <div class="bg-slate-900 border border-slate-700/80 rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl">
        <!-- Cabeçalho -->
        <div class="px-6 py-4 bg-slate-950/60 border-b border-slate-800 flex items-center justify-between">
          <div>
            <h2 class="text-lg font-bold text-white">Personalizar Escudo do Time</h2>
            <p class="text-xs text-slate-400">Defina o formato, estampa e cores que aparecerão nas ligas</p>
          </div>
          <button
            type="button"
            @click="close"
            class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 flex items-center justify-center cursor-pointer"
          >
            ✕
          </button>
        </div>

        <div class="p-6 space-y-5">
          <!-- Preview Central -->
          <div class="bg-slate-950/70 border border-slate-800 rounded-2xl p-5 flex flex-col items-center justify-center gap-3">
            <TeamBadge :config="form" :team-name="teamName" :size="96" />
            <input
              v-model="teamName"
              type="text"
              maxlength="40"
              placeholder="Nome do seu time"
              class="bg-slate-900 border border-slate-700 rounded-xl px-3.5 py-1.5 text-center text-sm font-bold text-white focus:outline-none focus:border-emerald-500 w-64"
            />
          </div>

          <p v-if="errorMsg" class="text-xs text-rose-400 text-center">{{ errorMsg }}</p>

          <!-- Formato -->
          <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-2">
              Formato do Escudo
            </label>
            <div class="grid grid-cols-5 gap-2">
              <button
                v-for="s in SHAPES"
                :key="s.id"
                type="button"
                @click="form.shape = s.id"
                :class="
                  form.shape === s.id
                    ? 'bg-emerald-500/20 border-emerald-500 text-emerald-300'
                    : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-white'
                "
                class="py-2 px-1 rounded-xl border text-xs font-semibold transition cursor-pointer"
              >
                {{ s.label }}
              </button>
            </div>
          </div>

          <!-- Estampa -->
          <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-2">
              Estampa Interna
            </label>
            <div class="grid grid-cols-5 gap-2">
              <button
                v-for="p in PATTERNS"
                :key="p.id"
                type="button"
                @click="form.pattern = p.id"
                :class="
                  form.pattern === p.id
                    ? 'bg-emerald-500/20 border-emerald-500 text-emerald-300'
                    : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-white'
                "
                class="py-2 px-1 rounded-xl border text-xs font-semibold transition cursor-pointer"
              >
                {{ p.label }}
              </button>
            </div>
          </div>

          <!-- Cores -->
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-2">
                Cor Primária
              </label>
              <div class="flex items-center gap-2 mb-2">
                <input
                  v-model="form.primary_color"
                  type="color"
                  class="w-9 h-9 rounded-lg bg-transparent border border-slate-700 cursor-pointer"
                />
                <span class="text-xs font-mono text-slate-300 uppercase">{{ form.primary_color }}</span>
              </div>
              <div class="flex flex-wrap gap-1.5">
                <button
                  v-for="c in PRESET_COLORS"
                  :key="'p-' + c"
                  type="button"
                  @click="form.primary_color = c"
                  :style="{ backgroundColor: c }"
                  class="w-5 h-5 rounded-full border border-white/30 cursor-pointer"
                />
              </div>
            </div>

            <div>
              <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-2">
                Cor Secundária
              </label>
              <div class="flex items-center gap-2 mb-2">
                <input
                  v-model="form.secondary_color"
                  type="color"
                  class="w-9 h-9 rounded-lg bg-transparent border border-slate-700 cursor-pointer"
                />
                <span class="text-xs font-mono text-slate-300 uppercase">{{ form.secondary_color }}</span>
              </div>
              <div class="flex flex-wrap gap-1.5">
                <button
                  v-for="c in PRESET_COLORS"
                  :key="'s-' + c"
                  type="button"
                  @click="form.secondary_color = c"
                  :style="{ backgroundColor: c }"
                  class="w-5 h-5 rounded-full border border-white/30 cursor-pointer"
                />
              </div>
            </div>
          </div>
        </div>

        <!-- Rodapé -->
        <div class="px-6 py-4 bg-slate-950/60 border-t border-slate-800 flex justify-end gap-3">
          <button
            type="button"
            @click="close"
            class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-sm font-semibold text-slate-300 cursor-pointer"
          >
            Cancelar
          </button>
          <button
            type="button"
            :disabled="saving"
            @click="saveBadge"
            class="px-5 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-50 text-sm font-bold text-slate-950 cursor-pointer"
          >
            {{ saving ? 'Salvando...' : 'Salvar Escudo' }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>