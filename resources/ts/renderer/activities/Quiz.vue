<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Question } from '@/types';
import { norm, shuffle } from '../util';

const props = defineProps<{ params: any; play: boolean; teacher: boolean }>();
const emit = defineEmits(['changed', 'done']);
const questions = computed<Question[]>(() => props.params.questions || []);
const idx = ref(0);
const answers = ref<Record<number, any>>({});
const checked = ref<Record<number, boolean>>({});
const revealed = ref(false);
const finished = ref(false);
const order = ref<number[][]>(questions.value.map((q) => (props.params.shuffle ? shuffle(q.options.map((_, i) => i)) : q.options.map((_, i) => i))));

const q = computed(() => questions.value[idx.value]);

function isCorrect(i: number): boolean {
  const qq = questions.value[i];
  const a = answers.value[i];
  if (!qq) return false;
  if (qq.kind === 'pilihan') return a === qq.answer;
  if (qq.kind === 'benar_salah') return a === qq.answer;
  const acc = (Array.isArray(qq.answer) ? qq.answer : [qq.answer]).map((x: any) => norm(String(x)));
  return acc.includes(norm(String(a ?? '')));
}
function choose(v: any) {
  if (!props.play || checked.value[idx.value]) return;
  answers.value[idx.value] = v;
  emit('changed');
}
function checkOne() {
  if (answers.value[idx.value] === undefined || answers.value[idx.value] === '') return;
  checked.value[idx.value] = true;
}
function next() {
  if (idx.value < questions.value.length - 1) idx.value++;
  else finished.value = true;
}
const score = computed(() => questions.value.reduce((s, _q, i) => s + (checked.value[i] && isCorrect(i) ? 1 : 0), 0));

defineExpose({
  check: () => ({ correct: questions.value.filter((_, i) => isCorrect(i)).length, total: questions.value.length, answers: answers.value }),
  reset: () => { idx.value = 0; answers.value = {}; checked.value = {}; revealed.value = false; finished.value = false; },
  reveal: () => { revealed.value = true; },
});
const letter = (i: number) => 'ABCDEFGH'[i];
</script>

<template>
  <div class="act-quiz">
    <template v-if="!finished && q">
      <div class="quiz-progress">Soal {{ idx + 1 }} dari {{ questions.length }}</div>
      <div class="quiz-prompt">{{ q.prompt }}</div>
      <div v-if="q.kind === 'pilihan'" class="quiz-options" :class="{ two: q.options.length > 3 }">
        <button v-for="(oi, pos) in order[idx] || q.options.map((_, i) => i)" :key="oi" class="quiz-opt"
          :class="{ sel: answers[idx] === oi, ok: (checked[idx] || revealed || teacher && revealed) && oi === q.answer, no: checked[idx] && answers[idx] === oi && oi !== q.answer }"
          @click="choose(oi)">
          <span class="lt">{{ letter(pos) }}</span> {{ q.options[oi] }}
          <span v-if="(checked[idx] || revealed) && oi === q.answer" class="mark">✔</span>
          <span v-else-if="checked[idx] && answers[idx] === oi" class="mark">✘</span>
        </button>
      </div>
      <div v-else-if="q.kind === 'benar_salah'" class="quiz-options two">
        <button v-for="v in [true, false]" :key="String(v)" class="quiz-opt big"
          :class="{ sel: answers[idx] === v, ok: (checked[idx] || revealed) && v === q.answer, no: checked[idx] && answers[idx] === v && v !== q.answer }" @click="choose(v)">
          {{ v ? '👍 Benar' : '👎 Salah' }}
        </button>
      </div>
      <div v-else class="quiz-isian">
        <input :value="answers[idx] || ''" :disabled="!play || checked[idx]" placeholder="Ketik jawaban…" @input="answers[idx] = ($event.target as HTMLInputElement).value" @keydown.enter="checkOne" />
        <div v-if="revealed || checked[idx]" class="quiz-key">Jawaban: {{ (Array.isArray(q.answer) ? q.answer : [q.answer]).join(' / ') }}</div>
      </div>
      <div v-if="checked[idx]" class="quiz-fb" :class="isCorrect(idx) ? 'ok' : 'no'">
        <b>{{ isCorrect(idx) ? '✔ Benar!' : '✘ Belum tepat.' }}</b> <span v-if="q.explanation">{{ q.explanation }}</span>
      </div>
      <div class="quiz-actions">
        <button v-if="idx > 0" class="pl-btn ghost" @click="idx--">◀ Sebelumnya</button>
        <div class="spacer" />
        <button v-if="!checked[idx]" class="pl-btn primary" :disabled="answers[idx] === undefined || answers[idx] === ''" @click="checkOne">✓ Periksa</button>
        <button v-else class="pl-btn primary" @click="next">{{ idx < questions.length - 1 ? 'Soal berikutnya ▶' : 'Lihat skor' }}</button>
      </div>
    </template>
    <div v-else-if="finished" class="quiz-done">
      <div class="quiz-score">{{ score }} / {{ questions.length }}</div>
      <div>{{ score === questions.length ? '🌟 Luar biasa, semua benar!' : score >= questions.length / 2 ? '👍 Bagus! Terus berlatih.' : '💪 Ayo coba lagi.' }}</div>
    </div>
  </div>
</template>
