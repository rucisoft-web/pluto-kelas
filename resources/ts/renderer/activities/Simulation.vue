<script setup lang="ts">
import { computed, reactive } from 'vue';
import { evaluate } from '../formula';

const props = defineProps<{ params: any; play: boolean; teacher: boolean }>();
const vars = computed<{ name: string; label: string; min: number; max: number; step: number; value: number; unit?: string }[]>(() => props.params.variables || []);
const values = reactive<Record<string, number>>({});
vars.value.forEach((v) => (values[v.name] = Number(v.value ?? v.min ?? 0)));

const output = computed(() => {
  try { return { ok: true, v: evaluate(props.params.formula || '0', values) }; } catch (e: any) { return { ok: false, v: 0, err: e.message }; }
});
const maxOut = computed(() => {
  try {
    const hi: Record<string, number> = {};
    vars.value.forEach((v) => (hi[v.name] = Number(v.max)));
    return Math.max(1, Math.abs(evaluate(props.params.formula || '0', hi)));
  } catch { return 1; }
});
const fmt = (n: number) => (Math.round(n * 100) / 100).toLocaleString('id-ID');
defineExpose({
  check: () => ({ correct: 1, total: 1, values: { ...values }, output: output.value.v }),
  reset: () => vars.value.forEach((v) => (values[v.name] = Number(v.value ?? v.min ?? 0))),
  reveal: () => {},
});
</script>

<template>
  <div class="act-sim">
    <div class="sim-controls">
      <label v-for="v in vars" :key="v.name" class="sim-var">
        <span>{{ v.label || v.name }}: <b>{{ fmt(values[v.name]) }} {{ v.unit || '' }}</b></span>
        <input type="range" :min="v.min" :max="v.max" :step="v.step || 1" :value="values[v.name]" :disabled="!play" @input="values[v.name] = Number(($event.target as HTMLInputElement).value)" />
      </label>
    </div>
    <div class="sim-output">
      <div class="sim-label">{{ params.outputLabel || 'Hasil' }}</div>
      <div class="sim-value">{{ output.ok ? fmt(output.v) : '—' }} <small>{{ params.outputUnit || '' }}</small></div>
      <div class="sim-bar"><div :style="{ width: Math.min(100, (Math.abs(output.v) / maxOut) * 100) + '%', background: params.color || '#14A39A' }" /></div>
      <div v-if="params.reflection" class="sim-reflect">🤔 {{ params.reflection }}</div>
    </div>
  </div>
</template>
