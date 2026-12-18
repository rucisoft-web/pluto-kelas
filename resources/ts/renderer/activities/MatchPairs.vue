<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { shuffle } from '../util';

const props = defineProps<{ params: any; play: boolean; teacher: boolean }>();
const emit = defineEmits(['changed']);
const pairs = computed<{ left: string; right: string }[]>(() => props.params.pairs || []);
const leftOrder = ref(props.params.shuffle ? shuffle(pairs.value.map((_, i) => i), 7) : pairs.value.map((_, i) => i));
const rightOrder = ref(shuffle(pairs.value.map((_, i) => i), 13));
const links = ref<Record<number, number>>({}); // left index -> right index
const selLeft = ref<number | null>(null);
const result = ref<Record<number, boolean> | null>(null);
const COLORS = ['#1769C2', '#14A39A', '#E2A021', '#B3475F', '#6A4FB3', '#2E8B57', '#D9622B', '#445E8C'];
const timeLeft = ref<number>(props.params.timeLimit || 0);
let timer: number | undefined;
if (props.play && props.params.timeLimit) {
  timer = window.setInterval(() => { if (timeLeft.value > 0) timeLeft.value--; }, 1000);
}
onBeforeUnmount(() => clearInterval(timer));

const linkNo = (li: number) => Object.keys(links.value).map(Number).sort((a, b) => a - b).indexOf(li);
const rightLinkedBy = (ri: number) => { const e = Object.entries(links.value).find(([, r]) => r === ri); return e ? Number(e[0]) : null; };

function tapLeft(li: number) {
  if (!props.play || timeLeft.value === 0 && props.params.timeLimit) return;
  selLeft.value = selLeft.value === li ? null : li;
}
function tapRight(ri: number) {
  if (!props.play) return;
  const owner = rightLinkedBy(ri);
  if (selLeft.value === null) { if (owner !== null) { delete links.value[owner]; result.value = null; emit('changed'); } return; }
  if (owner !== null) delete links.value[owner];
  links.value[selLeft.value] = ri;
  selLeft.value = null;
  result.value = null;
  emit('changed');
}
defineExpose({
  check() {
    const r: Record<number, boolean> = {};
    pairs.value.forEach((_, i) => (r[i] = links.value[i] === i));
    result.value = r;
    return { correct: Object.values(r).filter(Boolean).length, total: pairs.value.length };
  },
  reset() { links.value = {}; result.value = null; selLeft.value = null; rightOrder.value = shuffle(pairs.value.map((_, i) => i)); timeLeft.value = props.params.timeLimit || 0; },
  reveal() { const m: Record<number, number> = {}; pairs.value.forEach((_, i) => (m[i] = i)); links.value = m; },
});
const color = (li: number | null) => (li === null || links.value[li] === undefined ? undefined : COLORS[linkNo(li) % COLORS.length]);
</script>

<template>
  <div class="act-match">
    <div v-if="params.timeLimit" class="match-timer" :class="{ low: timeLeft <= 10 }">⏱ {{ timeLeft }} detik</div>
    <div class="match-cols">
      <div class="match-col">
        <button v-for="li in leftOrder" :key="'l' + li" class="match-card" :class="{ sel: selLeft === li, ok: result && result[li], no: result && links[li] !== undefined && !result[li] }" :style="{ borderColor: color(li), boxShadow: color(li) ? `inset 10px 0 0 ${color(li)}` : undefined }" @click="tapLeft(li)">
          <span v-if="links[li] !== undefined" class="badge" :style="{ background: color(li) }">{{ linkNo(li) + 1 }}</span>
          {{ pairs[li]?.left }}
          <b v-if="result && links[li] !== undefined">{{ result[li] ? '✔' : '✘' }}</b>
        </button>
      </div>
      <div class="match-col">
        <button v-for="ri in rightOrder" :key="'r' + ri" class="match-card right" :class="{ armed: selLeft !== null }" :style="{ borderColor: color(rightLinkedBy(ri)), boxShadow: color(rightLinkedBy(ri)) ? `inset -10px 0 0 ${color(rightLinkedBy(ri))}` : undefined }" @click="tapRight(ri)">
          <span v-if="rightLinkedBy(ri) !== null" class="badge" :style="{ background: color(rightLinkedBy(ri)) }">{{ linkNo(rightLinkedBy(ri)!) + 1 }}</span>
          {{ pairs[ri]?.right }}
        </button>
      </div>
    </div>
    <div class="act-tip">Sentuh kartu kiri, lalu sentuh pasangannya di kanan. Nomor yang sama menandai pasangan.</div>
  </div>
</template>
