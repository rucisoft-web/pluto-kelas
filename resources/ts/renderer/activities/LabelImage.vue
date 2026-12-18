<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRender } from '../context';
import { useDrag } from './drag';
import { shuffle } from '../util';

const props = defineProps<{ params: any; play: boolean; teacher: boolean }>();
const emit = defineEmits(['changed']);
const ctx = useRender();
const points = computed<{ id: string; x: number; y: number; answer: string }[]>(() => props.params.points || []);
const labels = ref<string[]>(shuffle([...points.value.map((p) => p.answer), ...((props.params.distractors || []) as string[])]));
const assigned = ref<Record<string, string>>({});
const selPoint = ref<string | null>(null);
const selLabel = ref<string | null>(null);
const result = ref<Record<string, boolean> | null>(null);
const zoom = ref(false);

function assign(pid: string, label: string) {
  for (const k of Object.keys(assigned.value)) if (assigned.value[k] === label) delete assigned.value[k];
  assigned.value[pid] = label;
  selPoint.value = null; selLabel.value = null; result.value = null;
  emit('changed');
}
const drag = useDrag((label, drop) => { if (drop) assign(drop, label); }, () => props.play);
function tapPoint(pid: string) {
  if (!props.play) return;
  if (selLabel.value) assign(pid, selLabel.value);
  else selPoint.value = selPoint.value === pid ? null : pid;
}
function onLabelUp(e: PointerEvent, l: string) {
  if (drag.up(e)) return;
  if (!props.play) return;
  if (selPoint.value) assign(selPoint.value, l);
  else selLabel.value = selLabel.value === l ? null : l;
}
const used = (l: string) => Object.values(assigned.value).includes(l);
defineExpose({
  check() {
    const r: Record<string, boolean> = {};
    points.value.forEach((p) => (r[p.id] = (assigned.value[p.id] || '').trim().toLowerCase() === p.answer.trim().toLowerCase()));
    result.value = r;
    return { correct: Object.values(r).filter(Boolean).length, total: points.value.length };
  },
  reset() { assigned.value = {}; result.value = null; selPoint.value = null; selLabel.value = null; },
  reveal() { const m: Record<string, string> = {}; points.value.forEach((p) => (m[p.id] = p.answer)); assigned.value = m; },
});
</script>

<template>
  <div class="act-label">
    <div class="lbl-img" :class="{ zoom }">
      <img v-if="params.image && ctx.resolve(params.image)" :src="ctx.resolve(params.image) || ''" :alt="params.alt || ''" draggable="false" />
      <div v-else class="pl-placeholder">Pilih gambar</div>
      <button v-for="(p, i) in points" :key="p.id" class="lbl-pt" :data-drop="p.id" :class="{ sel: selPoint === p.id, ok: result && result[p.id], no: result && !result[p.id] }" :style="{ left: p.x + '%', top: p.y + '%' }" @click="tapPoint(p.id)">
        <span class="n">{{ i + 1 }}</span>
        <span v-if="assigned[p.id]" class="t">{{ assigned[p.id] }} <b v-if="result">{{ result[p.id] ? '✔' : '✘' }}</b></span>
      </button>
      <button class="lbl-zoom" @click="zoom = !zoom">{{ zoom ? '🔍−' : '🔍+' }}</button>
    </div>
    <div class="lbl-chips">
      <div v-for="l in labels" :key="l" class="chip" :class="{ used: used(l), sel: selLabel === l }" :style="drag.style(l)" @pointerdown="drag.down($event, l)" @pointermove="drag.move" @pointerup="onLabelUp($event, l)">{{ l }}</div>
    </div>
  </div>
</template>
