<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import type { PageData, Resolver } from '@/types';
import Stage from './Stage.vue';
import PageView from './PageView.vue';
import { provideRender } from './context';
import { stopSpeaking } from './tts';

const props = withDefaults(defineProps<{
  title: string;
  pages: PageData[];
  resolve: Resolver;
  startIndex?: number;
  showTouches?: boolean;
  closable?: boolean;
  teacherToggle?: boolean;
  teacher?: boolean;
}>(), { startIndex: 0, showTouches: false, closable: false, teacherToggle: true, teacher: false });
const emit = defineEmits(['close', 'page', 'record']);

const idx = ref(Math.min(props.startIndex, Math.max(0, props.pages.length - 1)));
const page = computed(() => props.pages[idx.value]);
const state = reactive({ teacher: false, toggled: {} as Record<string, boolean>, revealAll: 0, resetAll: 0 });
const toast = ref('');
const showList = ref(false);
const log = ref<{ t: string; page: string; comp: string; result: any }[]>([]);
const dir = ref<'next' | 'prev'>('next');
let toastT: number | undefined;

function notify(m: string) {
  toast.value = m;
  clearTimeout(toastT);
  toastT = window.setTimeout(() => (toast.value = ''), 3500);
}
function go(i: number) {
  if (i < 0 || i >= props.pages.length) return;
  dir.value = i >= idx.value ? 'next' : 'prev';
  stopSpeaking();
  idx.value = i;
  state.toggled = {};
  showList.value = false;
}
function nav(action: string, target?: string) {
  if (action === 'next') go(idx.value + 1);
  else if (action === 'prev') go(idx.value - 1);
  else if (action === 'first') go(0);
  else if (action === 'goto' && target) {
    const i = props.pages.findIndex((p) => p.uid === target);
    if (i >= 0) go(i);
  }
}
provideRender({ mode: 'play', resolve: props.resolve, state, nav, notify, record: (comp, result) => { log.value.push({ t: new Date().toISOString(), page: page.value?.title || '', comp, result }); emit('record', comp, result, page.value); } });
watch(idx, (i) => emit('page', i));
// IFP: mode guru dibuka dari luar (setelah PIN)
watch(() => props.teacher, (v) => { if (!props.teacherToggle) state.teacher = !!v; }, { immediate: true });

// ---- Mode guru: timer & acak giliran
const timerLeft = ref(0);
const timerSet = ref(5);
let timerId: number | undefined;
function startTimer() {
  clearInterval(timerId);
  timerLeft.value = timerSet.value * 60;
  timerId = window.setInterval(() => {
    timerLeft.value--;
    if (timerLeft.value <= 0) { clearInterval(timerId); notify('⏰ Waktu habis!'); }
  }, 1000);
}
const pickN = ref(30);
const picked = ref<number | null>(null);
function pick() { picked.value = 1 + Math.floor(Math.random() * Math.max(1, pickN.value)); }

// ---- Layar penuh & keyboard
const root = ref<HTMLElement | null>(null);
function fullscreen() {
  if (document.fullscreenElement) document.exitFullscreen();
  else root.value?.requestFullscreen?.().catch(() => notify('Layar penuh tidak didukung.'));
}
function onKey(e: KeyboardEvent) {
  const t = e.target as HTMLElement;
  if (t && ['INPUT', 'TEXTAREA'].includes(t.tagName)) return;
  if (e.key === 'ArrowRight' || e.key === 'PageDown') go(idx.value + 1);
  if (e.key === 'ArrowLeft' || e.key === 'PageUp') go(idx.value - 1);
  if (e.key === 'Escape' && props.closable && !document.fullscreenElement) emit('close');
}
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => { window.removeEventListener('keydown', onKey); clearInterval(timerId); stopSpeaking(); });

// ---- Simulasi sentuh: tampilkan titik sentuhan
const touches = ref<{ id: number; x: number; y: number }[]>([]);
function tdown(e: PointerEvent) {
  if (!props.showTouches) return;
  const r = (e.currentTarget as HTMLElement).getBoundingClientRect();
  const id = Date.now() + Math.random();
  touches.value.push({ id, x: e.clientX - r.left, y: e.clientY - r.top });
  setTimeout(() => (touches.value = touches.value.filter((t) => t.id !== id)), 600);
}
const mmss = (s: number) => Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
defineExpose({ go, idx, log, state });
</script>

<template>
  <div ref="root" class="pl-player" :class="{ teacher: state.teacher }">
    <div class="pl-bar top">
      <button class="pl-icon" title="Daftar layar" @click="showList = !showList">☰</button>
      <div class="pl-title">{{ title }}</div>
      <div class="pl-pageno">Layar {{ idx + 1 }} / {{ pages.length }}</div>
      <div class="spacer" />
      <span v-if="timerLeft > 0" class="pl-timer" :class="{ low: timerLeft < 30 }">⏱ {{ mmss(timerLeft) }}</span>
      <button v-if="teacherToggle" class="pl-toggle" :class="{ on: state.teacher }" @click="state.teacher = !state.teacher">👩‍🏫 Mode guru</button>
      <button class="pl-icon" title="Layar penuh" @click="fullscreen">⛶</button>
      <button v-if="closable" class="pl-icon" title="Tutup" @click="emit('close')">✕</button>
    </div>

    <div class="pl-main">
      <div class="pl-stage-area" @pointerdown.capture="tdown">
        <Stage v-if="page">
          <Transition :name="page.transition === 'none' ? '' : 'pl-tr-' + (page.transition || 'fade') + '-' + dir" mode="out-in">
            <PageView :key="page.uid" :page="page" />
          </Transition>
        </Stage>
        <div v-else class="pl-empty">Materi belum memiliki layar.</div>
        <span v-for="t in touches" :key="t.id" class="pl-touch" :style="{ left: t.x + 'px', top: t.y + 'px' }" />
      </div>

      <aside v-if="state.teacher" class="pl-teacher">
        <h4>Catatan guru</h4>
        <div class="pl-notes">{{ page?.teacher_notes || 'Tidak ada catatan untuk layar ini.' }}</div>
        <h4>Kontrol kelas</h4>
        <div class="pl-tgrid">
          <button @click="state.revealAll++">🔑 Buka jawaban</button>
          <button @click="state.resetAll++; state.toggled = {}">↺ Ulang layar</button>
          <button @click="stopSpeaking()">🔇 Hentikan suara</button>
        </div>
        <h4>Timer</h4>
        <div class="pl-trow">
          <input v-model.number="timerSet" type="number" min="1" max="120" /> menit
          <button @click="startTimer">Mulai</button>
          <button v-if="timerLeft" @click="timerLeft = 0">Stop</button>
        </div>
        <h4>Acak giliran</h4>
        <div class="pl-trow">
          1 – <input v-model.number="pickN" type="number" min="2" max="60" />
          <button @click="pick">🎲 Acak</button>
          <span v-if="picked" class="pl-picked">{{ picked }}</span>
        </div>
        <h4>Jejak kegiatan</h4>
        <div class="pl-log">
          <div v-for="(l, i) in log.slice(-8).reverse()" :key="i">{{ l.page }} — {{ l.result?.template || 'aktivitas' }}: {{ l.result?.correct ?? '' }}{{ l.result?.total ? '/' + l.result.total : '' }}</div>
          <div v-if="!log.length" class="muted">Belum ada kegiatan.</div>
        </div>
      </aside>
    </div>

    <div class="pl-bar bottom">
      <button class="pl-nav" :disabled="idx === 0" @click="go(idx - 1)">◀ Sebelumnya</button>
      <div class="pl-dots">
        <button v-for="(p, i) in pages" :key="p.uid" :class="{ on: i === idx }" :aria-label="'Layar ' + (i + 1)" @click="go(i)" />
      </div>
      <button class="pl-nav primary" :disabled="idx >= pages.length - 1" @click="go(idx + 1)">Berikutnya ▶</button>
    </div>

    <div v-if="showList" class="pl-list" @click.self="showList = false">
      <div class="pl-list-box">
        <h3>Daftar layar</h3>
        <button v-for="(p, i) in pages" :key="p.uid" :class="{ on: i === idx }" @click="go(i)"><b>{{ String(i + 1).padStart(2, '0') }}</b> {{ p.title }}</button>
      </div>
    </div>
    <div v-if="toast" class="pl-toast" role="status">{{ toast }}</div>
  </div>
</template>
