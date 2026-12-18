<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { Comp } from '@/types';
import { useRender } from '../context';
import { speak } from '../tts';
import Quiz from './Quiz.vue';
import DragDrop from './DragDrop.vue';
import MatchPairs from './MatchPairs.vue';
import Sequence from './Sequence.vue';
import LabelImage from './LabelImage.vue';
import Fraction from './Fraction.vue';
import Simulation from './Simulation.vue';
import Collab from './Collab.vue';

const props = defineProps<{ comp: Comp }>();
const ctx = useRender();
const p = computed(() => props.comp.props || {});
const inner = ref<any>(null);
const feedback = ref<{ ok: boolean; text: string } | null>(null);
const attempts = ref(0);
const hint = ref(false);

const map: Record<string, any> = { quiz: Quiz, dragdrop: DragDrop, match: MatchPairs, sequence: Sequence, label: LabelImage, fraction: Fraction, simulation: Simulation, collab: Collab };
const view = computed(() => map[p.value.template] || null);
const selfChecking = computed(() => ['quiz', 'collab', 'simulation'].includes(p.value.template));
const NAMES: Record<string, string> = { quiz: 'Kuis', dragdrop: 'Seret dan lepas', match: 'Pasangkan', sequence: 'Urutkan', label: 'Label gambar', fraction: 'Pecahan', simulation: 'Simulasi', collab: 'Kolaborasi' };

function check() {
  if (ctx.mode !== 'play' || !inner.value?.check) return;
  attempts.value++;
  const r = inner.value.check();
  feedback.value = r.correct === r.total
    ? { ok: true, text: p.value.feedbackOk || 'Hebat! Jawabanmu benar semua.' }
    : { ok: false, text: (p.value.feedbackNo || 'Belum tepat, coba lagi.') + ` (${r.correct}/${r.total} benar)` };
  ctx.record(props.comp.id, { template: p.value.template, ...r, attempts: attempts.value });
  if (p.value.speakFeedback) speak(feedback.value.text);
}
/** Kuis, tantangan kelompok, dan simulasi memeriksa sendiri; hasil tingkat kelas dicatat saat guru menekan "Catat hasil". */
const recorded = ref(false);
function recordSelf() {
  if (ctx.mode !== 'play' || !inner.value?.check) return;
  attempts.value++;
  const r = inner.value.check();
  ctx.record(props.comp.id, { template: p.value.template, ...r, attempts: attempts.value });
  recorded.value = true;
  feedback.value = { ok: true, text: p.value.template === 'simulation' ? 'Aktivitas simulasi dicatat selesai.' : `Hasil kelas dicatat: ${r.correct}/${r.total} respons tepat.` };
}
function reset() {
  recorded.value = false;
  feedback.value = null;
  hint.value = false;
  inner.value?.reset?.();
}
function reveal() {
  inner.value?.reveal?.();
  feedback.value = { ok: true, text: 'Kunci jawaban ditampilkan oleh guru.' };
}
watch(() => ctx.state.revealAll, (n) => n && reveal());
watch(() => ctx.state.resetAll, (n) => n && reset());
</script>

<template>
  <div class="pl-act" :style="{ background: p.bg || 'rgba(255,255,255,.92)' }">
    <div class="pl-act-head">
      <span class="pl-act-badge">{{ NAMES[p.template] || 'Aktivitas' }}</span>
      <div class="pl-act-ins">{{ p.instruction }}</div>
      <button v-if="p.instruction && ctx.mode !== 'thumb'" class="pl-speak inline" title="Bacakan petunjuk" @click="ctx.mode === 'play' && speak(p.instruction)">🔊</button>
    </div>
    <div class="pl-act-body">
      <component :is="view" v-if="view" ref="inner" :params="p" :play="ctx.mode === 'play'" :teacher="ctx.state.teacher" @changed="feedback = null" />
      <div v-else class="pl-placeholder">Templat aktivitas belum dipilih</div>
    </div>
    <div v-if="ctx.mode !== 'thumb'" class="pl-act-foot">
      <div v-if="feedback" class="pl-feedback" :class="feedback.ok ? 'ok' : 'no'" role="status">
        <b>{{ feedback.ok ? '✔' : '✘' }}</b> {{ feedback.text }}
      </div>
      <div v-else-if="hint && p.hint" class="pl-feedback hint">💡 {{ p.hint }}</div>
      <div class="spacer" />
      <button v-if="p.hint" class="pl-btn ghost" @click="hint = !hint; feedback = null">💡 Petunjuk</button>
      <button class="pl-btn ghost" @click="reset">↺ Ulangi</button>
      <button v-if="!selfChecking" class="pl-btn primary" @click="check">✓ Periksa</button>
      <button v-else class="pl-btn primary" :title="'Simpan hasil tingkat kelas aktivitas ini'" @click="recordSelf">📋 {{ recorded ? 'Catat ulang' : 'Catat hasil' }}</button>
    </div>
  </div>
</template>
