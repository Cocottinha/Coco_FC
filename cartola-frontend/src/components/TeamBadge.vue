<script setup>
import { computed } from 'vue'

const props = defineProps({
  config: {
    type: [Object, String, null],
    default: () => ({}),
  },
  teamName: {
    type: String,
    default: 'FC',
  },
  size: {
    type: [Number, String],
    default: 36,
  },
})

const parsedConfig = computed(() => {
  let raw = props.config || {}
  if (typeof raw === 'string') {
    try {
      raw = JSON.parse(raw)
    } catch {
      raw = {}
    }
  }
  return {
    shape: raw.shape || 'shield',
    primary_color: raw.primary_color || '#10b981',
    secondary_color: raw.secondary_color || '#0f172a',
    pattern: raw.pattern || 'halves',
  }
})

// ID único para evitar colisão de <clipPath> quando houver vários escudos no ranking da liga
const uid = `badge-${Math.random().toString(36).slice(2, 9)}`

const initials = computed(() => {
  const words = (props.teamName || 'FC')
    .trim()
    .split(/\s+/)
    .filter(Boolean)
  if (words.length === 0) return 'FC'
  if (words.length === 1) return words[0].slice(0, 3).toUpperCase()
  return (words[0][0] + words[1][0]).toUpperCase()
})

// Cor do texto automática com base no contraste da cor primária
const textColor = computed(() => {
  const hex = parsedConfig.value.primary_color.replace('#', '')
  const r = parseInt(hex.substring(0, 2), 16) || 0
  const g = parseInt(hex.substring(2, 4), 16) || 0
  const b = parseInt(hex.substring(4, 6), 16) || 0
  const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255
  return luminance > 0.62 ? '#0f172a' : '#ffffff'
})
</script>

<template>
  <svg
    :width="size"
    :height="size"
    viewBox="0 0 100 100"
    class="inline-block shrink-0 drop-shadow"
    aria-label="Escudo do Time"
  >
    <defs>
      <clipPath :id="uid">
        <!-- Clássico -->
        <path
          v-if="parsedConfig.shape === 'shield'"
          d="M15,10 H85 V48 C85,73 50,92 50,92 C50,92 15,73 15,48 Z"
        />
        <!-- Circular -->
        <circle v-else-if="parsedConfig.shape === 'circle'" cx="50" cy="50" r="42" />
        <!-- Hexágono -->
        <polygon
          v-else-if="parsedConfig.shape === 'hexagon'"
          points="50,6 88,28 88,72 50,94 12,72 12,28"
        />
        <!-- Losango -->
        <polygon
          v-else-if="parsedConfig.shape === 'diamond'"
          points="50,5 92,50 50,95 8,50"
        />
        <!-- Flâmula / Banner -->
        <path
          v-else
          d="M16,8 H84 V68 L50,93 L16,68 Z"
        />
      </clipPath>
    </defs>

    <!-- Fundo recortado pelo formato escolhido -->
    <g :clip-path="`url(#${uid})`">
      <!-- Base Primária -->
      <rect x="0" y="0" width="100" height="100" :fill="parsedConfig.primary_color" />

      <!-- Estampa: Meio a Meio Vertical -->
      <rect
        v-if="parsedConfig.pattern === 'halves'"
        x="50"
        y="0"
        width="50"
        height="100"
        :fill="parsedConfig.secondary_color"
      />

      <!-- Estampa: Listras Verticais -->
      <g v-else-if="parsedConfig.pattern === 'stripes'" :fill="parsedConfig.secondary_color">
        <rect x="22" y="0" width="12" height="100" />
        <rect x="44" y="0" width="12" height="100" />
        <rect x="66" y="0" width="12" height="100" />
      </g>

      <!-- Estampa: Faixa Diagonal -->
      <polygon
        v-else-if="parsedConfig.pattern === 'sash'"
        points="0,75 75,0 100,0 100,25 25,100 0,100"
        :fill="parsedConfig.secondary_color"
      />

      <!-- Estampa: Cruz -->
      <g v-else-if="parsedConfig.pattern === 'cross'" :fill="parsedConfig.secondary_color">
        <rect x="41" y="0" width="18" height="100" />
        <rect x="0" y="38" width="100" height="18" />
      </g>
    </g>

    <!-- Contorno externo metálico/branco sutil -->
    <path
      v-if="parsedConfig.shape === 'shield'"
      d="M15,10 H85 V48 C85,73 50,92 50,92 C50,92 15,73 15,48 Z"
      fill="none"
      stroke="rgba(255,255,255,0.35)"
      stroke-width="3.5"
    />
    <circle
      v-else-if="parsedConfig.shape === 'circle'"
      cx="50"
      cy="50"
      r="42"
      fill="none"
      stroke="rgba(255,255,255,0.35)"
      stroke-width="3.5"
    />
    <polygon
      v-else-if="parsedConfig.shape === 'hexagon'"
      points="50,6 88,28 88,72 50,94 12,72 12,28"
      fill="none"
      stroke="rgba(255,255,255,0.35)"
      stroke-width="3.5"
    />
    <polygon
      v-else-if="parsedConfig.shape === 'diamond'"
      points="50,5 92,50 50,95 8,50"
      fill="none"
      stroke="rgba(255,255,255,0.35)"
      stroke-width="3.5"
    />
    <path
      v-else
      d="M16,8 H84 V68 L50,93 L16,68 Z"
      fill="none"
      stroke="rgba(255,255,255,0.35)"
      stroke-width="3.5"
    />

    <!-- Iniciais do Time -->
    <text
      x="50"
      y="54"
      text-anchor="middle"
      dominant-baseline="middle"
      :fill="textColor"
      font-family="system-ui, -apple-system, sans-serif"
      font-weight="900"
      font-size="24"
      letter-spacing="1"
      style="paint-order: stroke; stroke: rgba(0,0,0,0.45); stroke-width: 3px;"
    >
      {{ initials }}
    </text>
  </svg>
</template>