<script setup lang="ts">
import { computed, ref } from 'vue';

const props = defineProps<{ params: any; play: boolean; teacher: boolean }>();
const emit = defineEmits(['changed']);
const parts = computed(() => Math.max(1, Math.min(24, Number(props.params.parts) || 2)));
const target = computed(() => Number(props.params.target) || 0);
const shaded = ref<Set<number>>(new Set());
const result = ref<boolean | null>(null);
const color = computed(() => props.params.color || '#FFD45E');

function toggle(i: number) {
  if (!props.play) return;
  const s = new Set(shaded.value);
  s.has(i) ? s.delete(i) : s.add(i);
  shaded.value = s;
  result.value = null;
  emit('changed');
}
function slice(i: number) {
  const n = parts.value, r = 300, cx = 320, cy = 320;
  if (n === 1) return `M${cx - r},${cy} A${r},${r} 0 1,1 ${cx + r},${cy} A${r},${r} 0 1,1 ${cx - r},${cy} Z`;
  const a0 = -Math.PI / 2 + (i * 2 * Math.PI) / n, a1 = -Math.PI / 2 + ((i + 1) * 2 * Math.PI) / n;
  const large = a1 - a0 > Math.PI ? 1 : 0;
  return `M${cx},${cy} L${cx + r * Math.cos(a0)},${cy + r * Math.sin(a0)} A${r},${r} 0 ${large},1 ${cx + r * Math.cos(a1)},${cy + r * Math.sin(a1)} Z`;
}
defineExpose({
  check() { const ok = shaded.value.size === target.value; result.value = ok; return { correct: ok ? 1 : 0, total: 1, value: `${shaded.value.size}/${parts.value}` }; },
  reset() { shaded.value = new Set(); result.value = null; },
  reveal() { shaded.value = new Set(Array.from({ length: target.value }, (_, i) => i)); },
});
</script>

<template>
  <div class="act-frac">
    <svg v-if="(params.mode || 'circle') === 'circle'" viewBox="0 0 640 640" class="frac-svg">
      <path v-for="i in parts" :key="i" :d="slice(i - 1)" :fill="shaded.has(i - 1) ? color : '#FFFFFF'" stroke="#13254B" stroke-width="6" class="frac-part" @click="toggle(i - 1)" />
    </svg>
    <div v-else class="frac-bar">
      <div v-for="i in parts" :key="i" class="frac-cell" :style="{ background: shaded.has(i - 1) ? color : '#fff' }" @click="toggle(i - 1)" />
    </div>
    <div class="frac-side">
      <div class="frac-value" :class="{ ok: result === true, no: result === false }">
        <span class="num">{{ shaded.size }}</span><span class="bar" /><span class="den">{{ parts }}</span>
      </div>
      <div class="frac-goal" v-if="params.showTarget !== false">Target: <b>{{ target }}/{{ parts }}</b></div>
      <div v-if="result !== null" class="frac-fb">{{ result ? '✔ Tepat!' : '✘ Coba hitung lagi bagian yang diwarnai.' }}</div>
      <div class="act-tip">Sentuh bagian untuk mewarnai.</div>
    </div>
  </div>
</template>
