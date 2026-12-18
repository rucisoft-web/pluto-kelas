<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Question } from '@/types';
import { norm } from '../util';

const props = defineProps<{ params: any; play: boolean; teacher: boolean }>();
const questions = computed<Question[]>(() => props.params.questions || []);
const teams = computed<string[]>(() => props.params.teams?.length ? props.params.teams : ['Tim A', 'Tim B']);
const turn = ref(0);
const idx = ref(0);
const scores = ref<number[]>(teams.value.map(() => 0));
const picked = ref<any>(undefined);
const shown = ref(false);
const q = computed(() => questions.value[idx.value]);

function correct(): boolean {
  const qq = q.value;
  if (!qq) return false;
  if (qq.kind === 'isian') return (Array.isArray(qq.answer) ? qq.answer : [qq.answer]).map((x: any) => norm(String(x))).includes(norm(String(picked.value ?? '')));
  return picked.value === qq.answer;
}
function answer(v: any) {
  if (!props.play || shown.value) return;
  picked.value = v;
  shown.value = true;
  if (correct()) scores.value[turn.value]++;
}
function nextTurn() {
  shown.value = false;
  picked.value = undefined;
  idx.value = (idx.value + 1) % Math.max(1, questions.value.length);
  turn.value = (turn.value + 1) % teams.value.length;
}
defineExpose({
  check: () => ({ correct: scores.value.reduce((a, b) => a + b, 0), total: questions.value.length, scores: scores.value.slice() }),
  reset: () => { turn.value = 0; idx.value = 0; scores.value = teams.value.map(() => 0); shown.value = false; picked.value = undefined; },
  reveal: () => { shown.value = true; },
});
</script>

<template>
  <div class="act-collab">
    <div class="collab-teams">
      <div v-for="(t, i) in teams" :key="t" class="collab-team" :class="{ on: turn === i }">
        <div class="name">{{ t }}</div><div class="score">{{ scores[i] }}</div>
        <div v-if="turn === i" class="turn">Giliran</div>
      </div>
    </div>
    <div v-if="q" class="collab-q">
      <div class="quiz-prompt">{{ q.prompt }}</div>
      <div class="quiz-options" :class="{ two: (q.options || []).length > 2 }">
        <template v-if="q.kind === 'benar_salah'">
          <button v-for="v in [true, false]" :key="String(v)" class="quiz-opt big" :class="{ ok: shown && v === q.answer, no: shown && picked === v && v !== q.answer }" @click="answer(v)">{{ v ? '👍 Benar' : '👎 Salah' }}</button>
        </template>
        <template v-else-if="q.kind === 'pilihan'">
          <button v-for="(o, oi) in q.options" :key="oi" class="quiz-opt" :class="{ ok: shown && oi === q.answer, no: shown && picked === oi && oi !== q.answer }" @click="answer(oi)">{{ o }}</button>
        </template>
        <div v-else class="quiz-isian"><input :disabled="shown" placeholder="Ketik jawaban…" @keydown.enter="answer(($event.target as HTMLInputElement).value)" /></div>
      </div>
      <div v-if="shown" class="quiz-fb" :class="correct() ? 'ok' : 'no'">
        <b>{{ correct() ? '✔ Benar! +1 untuk ' + teams[turn] : '✘ Belum tepat.' }}</b> {{ q.explanation }}
        <button class="pl-btn primary" @click="nextTurn">Giliran berikutnya ▶</button>
      </div>
    </div>
  </div>
</template>
