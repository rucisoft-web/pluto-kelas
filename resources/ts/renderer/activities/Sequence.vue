<script setup lang="ts">
import { computed, ref } from 'vue';
import { useDrag } from './drag';
import { shuffle } from '../util';

const props = defineProps<{ params: any; play: boolean; teacher: boolean }>();
const emit = defineEmits(['changed']);
const items = computed<string[]>(() => props.params.items || []);
const order = ref<number[]>(shuffleNotSorted());
const result = ref<boolean[] | null>(null);
const sel = ref<number | null>(null);

function shuffleNotSorted() {
  const idx = items.value.map((_, i) => i);
  if (idx.length < 2) return idx;
  let s = shuffle(idx);
  for (let k = 0; k < 5 && s.every((v, i) => v === i); k++) s = shuffle(idx, Date.now() + k);
  return s;
}
function swap(a: number, b: number) {
  if (b < 0 || b >= order.value.length) return;
  const o = order.value.slice();
  [o[a], o[b]] = [o[b], o[a]];
  order.value = o;
  result.value = null;
  emit('changed');
}
const drag = useDrag((key, drop) => { if (drop !== null && drop !== '') { const from = Number(key), to = Number(drop); if (from !== to) { const o = order.value.slice(); const [m] = o.splice(from, 1); o.splice(to, 0, m); order.value = o; result.value = null; emit('changed'); } } }, () => props.play);
function onUp(e: PointerEvent, pos: number) {
  if (drag.up(e)) return;
  if (!props.play) return;
  if (sel.value === null) sel.value = pos;
  else { swap(sel.value, pos); sel.value = null; }
}
defineExpose({
  check() {
    const r = order.value.map((v, i) => v === i);
    result.value = r;
    return { correct: r.filter(Boolean).length, total: r.length, order: order.value.slice() };
  },
  reset() { order.value = shuffleNotSorted(); result.value = null; sel.value = null; },
  reveal() { order.value = items.value.map((_, i) => i); result.value = null; },
});
</script>

<template>
  <div class="act-seq" :class="{ horiz: params.direction === 'horizontal' }">
    <div v-for="(v, pos) in order" :key="v" class="seq-card" :data-drop="String(pos)" :class="{ sel: sel === pos, ok: result && result[pos], no: result && !result[pos] }" :style="drag.style(String(pos))"
      @pointerdown="drag.down($event, String(pos))" @pointermove="drag.move" @pointerup="onUp($event, pos)">
      <span class="seq-no">{{ pos + 1 }}</span>
      <span class="seq-text">{{ items[v] }}</span>
      <b v-if="result">{{ result[pos] ? '✔' : '✘' }}</b>
      <span class="seq-arrows" @pointerdown.stop @pointerup.stop>
        <button :disabled="pos === 0" aria-label="Naik" @click="play && swap(pos, pos - 1)">▲</button>
        <button :disabled="pos === order.length - 1" aria-label="Turun" @click="play && swap(pos, pos + 1)">▼</button>
      </span>
    </div>
    <div class="act-tip">Seret kartu untuk mengurutkan, sentuh dua kartu untuk menukar, atau pakai tombol ▲▼.</div>
  </div>
</template>
