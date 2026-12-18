<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import type { Comp } from '@/types';
import { useRender } from './context';

const props = defineProps<{ comp: Comp }>();
const ctx = useRender();
const cv = ref<HTMLCanvasElement | null>(null);
const colors: string[] = props.comp.props.colors?.length ? props.comp.props.colors : ['#13254B', '#E23D3D', '#1769C2', '#14A39A', '#E2A021'];
const color = ref(colors[0]);
const width = ref<number>(props.comp.props.width || 6);
const eraser = ref(false);
let drawing = false;
let last: { x: number; y: number } | null = null;
const strokes: any[] = [];

function pos(e: PointerEvent) {
  const r = cv.value!.getBoundingClientRect();
  return { x: ((e.clientX - r.left) / r.width) * cv.value!.width, y: ((e.clientY - r.top) / r.height) * cv.value!.height };
}
function down(e: PointerEvent) {
  if (ctx.mode !== 'play') return;
  e.preventDefault();
  (e.target as Element).setPointerCapture(e.pointerId);
  drawing = true;
  last = pos(e);
  strokes.push({ c: eraser.value ? null : color.value, w: eraser.value ? width.value * 5 : width.value, pts: [last] });
}
function move(e: PointerEvent) {
  if (!drawing || !last) return;
  const p = pos(e);
  const g = cv.value!.getContext('2d')!;
  g.globalCompositeOperation = eraser.value ? 'destination-out' : 'source-over';
  g.strokeStyle = color.value;
  // tekanan pena IFP bila tersedia
  const pressure = e.pointerType === 'pen' && e.pressure ? 0.5 + e.pressure : 1;
  g.lineWidth = (eraser.value ? width.value * 5 : width.value) * pressure;
  g.lineCap = 'round';
  g.lineJoin = 'round';
  g.beginPath();
  g.moveTo(last.x, last.y);
  g.lineTo(p.x, p.y);
  g.stroke();
  strokes[strokes.length - 1].pts.push(p);
  last = p;
}
function up() {
  if (drawing) ctx.record(props.comp.id, { strokes: strokes.length });
  drawing = false;
  last = null;
}
function clear() {
  const g = cv.value!.getContext('2d')!;
  g.clearRect(0, 0, cv.value!.width, cv.value!.height);
  strokes.length = 0;
}
function save() {
  const url = cv.value!.toDataURL('image/png');
  const a = document.createElement('a');
  a.href = url;
  a.download = 'anotasi-' + new Date().toISOString().slice(0, 16).replace(/[:T]/g, '-') + '.png';
  a.click();
  ctx.notify('Anotasi disimpan sebagai gambar.');
}
onMounted(() => {
  if (cv.value) { cv.value.width = props.comp.w; cv.value.height = props.comp.h; }
});
watch(() => ctx.state.resetAll, () => cv.value && clear());
</script>

<template>
  <div class="pl-wb" :style="{ background: comp.props.bg || '#FFFFFF' }">
    <canvas ref="cv" @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up" @pointerleave="up" />
    <div v-if="ctx.mode !== 'thumb'" class="pl-wb-tools" @pointerdown.stop>
      <button v-for="c in colors" :key="c" class="sw" :class="{ on: !eraser && color === c }" :style="{ background: c }" :aria-label="'Warna ' + c" @click="color = c; eraser = false" />
      <span class="sep" />
      <button :class="{ on: width === 4 }" @click="width = 4">Tipis</button>
      <button :class="{ on: width === 8 }" @click="width = 8">Sedang</button>
      <button :class="{ on: width === 16 }" @click="width = 16">Tebal</button>
      <span class="sep" />
      <button :class="{ on: eraser }" @click="eraser = !eraser">🧽 Penghapus</button>
      <button @click="clear">🗑 Bersihkan</button>
      <button @click="save">💾 Simpan</button>
    </div>
  </div>
</template>
