<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Comp } from '@/types';
import { useRender } from './context';
import { shapePath } from './shapes';
import { speak } from './tts';
import ActivityView from './activities/ActivityView.vue';
import Whiteboard from './Whiteboard.vue';
import VideoPlayer from './VideoPlayer.vue';
import AudioPlayer from './AudioPlayer.vue';

const props = defineProps<{ comp: Comp; z: number }>();
const ctx = useRender();
const play = computed(() => ctx.mode === 'play');
const p = computed(() => props.comp.props || {});
const flipped = ref(false);
const popup = ref(false);

const boxStyle = computed(() => {
  const c = props.comp;
  return {
    left: c.x + 'px', top: c.y + 'px', width: c.w + 'px', height: c.h + 'px',
    transform: c.rot ? `rotate(${c.rot}deg)` : undefined,
    opacity: String(c.opacity ?? 1),
    zIndex: String(props.z),
    filter: c.shadow ? 'drop-shadow(0 10px 18px rgba(19,37,75,.28))' : undefined,
  } as Record<string, string | undefined>;
});

const fontFamily = (f?: string) => f === 'serif' ? 'Georgia, "Times New Roman", serif' : f === 'rounded' ? '"Comic Sans MS", "Chalkboard SE", "Nunito", sans-serif' : f === 'mono' ? 'ui-monospace, Menlo, monospace' : '"Segoe UI", Roboto, "Noto Sans", Arial, sans-serif';

const textStyle = computed(() => {
  const x = p.value;
  return {
    fontSize: (x.fontSize || 40) + 'px', color: x.color || '#13254B', fontWeight: x.bold ? '700' : '400',
    fontStyle: x.italic ? 'italic' : 'normal', textDecoration: x.underline ? 'underline' : 'none',
    textAlign: x.align || 'left', lineHeight: String(x.lineHeight || 1.3), background: x.bg || 'transparent',
    fontFamily: fontFamily(x.font), padding: (x.padding ?? 16) + 'px', borderRadius: (x.radius || 0) + 'px',
    justifyContent: x.valign === 'middle' ? 'center' : x.valign === 'bottom' ? 'flex-end' : 'flex-start',
    border: x.borderWidth ? `${x.borderWidth}px solid ${x.borderColor || '#13254B'}` : undefined,
  } as Record<string, string | undefined>;
});

const imgCrop = computed<Record<string, string> | null>(() => {
  const c = p.value.crop || { l: 0, t: 0, r: 0, b: 0 };
  const w = 100 - c.l - c.r, h = 100 - c.t - c.b;
  if (!c.l && !c.t && !c.r && !c.b) return null;
  return { width: (100 / w) * 100 + '%', height: (100 / h) * 100 + '%', left: -(c.l / w) * 100 + '%', top: -(c.t / h) * 100 + '%', position: 'absolute', maxWidth: 'none' };
});

function onButton() {
  if (!play.value) return;
  const x = p.value;
  switch (x.action) {
    case 'next': case 'prev': case 'first': case 'goto': ctx.nav(x.action, x.target); break;
    case 'toggle': if (x.target) ctx.state.toggled[x.target] = !(ctx.state.toggled[x.target] ?? false); break;
    case 'speak': { const r = speak(x.speakText || x.label || ''); if (r.message) ctx.notify(r.message); break; }
  }
}
function onTts() {
  if (!play.value) return;
  const r = speak(p.value.text || '', { rate: p.value.rate, pitch: p.value.pitch });
  if (r.message) ctx.notify(r.message);
}
function speakText() {
  const r = speak(p.value.text || '');
  if (r.message) ctx.notify(r.message);
}

const arrowPath = computed(() => {
  const w = props.comp.w, h = props.comp.h, sw = p.value.width || 10, head = Math.min(h, sw * 3.2);
  return { w, h, sw, head };
});
const drawingVB = computed(() => `0 0 ${p.value.vw || props.comp.w} ${p.value.vh || props.comp.h}`);
</script>

<template>
  <div class="pl-comp" :class="['pl-c-' + comp.type, play && comp.anim && comp.anim !== 'none' ? 'pl-anim-' + comp.anim : '']" :style="boxStyle" :data-cid="comp.id">
    <!-- Teks -->
    <div v-if="comp.type === 'text'" class="pl-text" :style="textStyle">
      <span class="pl-text-body">{{ p.text }}</span>
      <button v-if="p.speak && ctx.mode !== 'thumb'" class="pl-speak" title="Bacakan" @click.stop="play && speakText()">🔊</button>
    </div>

    <!-- Gambar -->
    <div v-else-if="comp.type === 'image'" class="pl-image" :style="{ borderRadius: (p.radius || 0) + 'px', border: p.borderWidth ? `${p.borderWidth}px solid ${p.borderColor || '#13254B'}` : undefined }">
      <img v-if="p.asset && ctx.resolve(p.asset)" :src="ctx.resolve(p.asset) || ''" :alt="p.alt || ''" draggable="false"
        :style="imgCrop || { width: '100%', height: '100%', objectFit: p.fit || 'contain' }" />
      <div v-else class="pl-placeholder">🖼️ Gambar</div>
    </div>

    <!-- Bentuk -->
    <svg v-else-if="comp.type === 'shape'" :viewBox="`0 0 ${comp.w} ${comp.h}`" width="100%" height="100%" overflow="visible">
      <path :d="shapePath(p.shape || 'rect', comp.w, comp.h, p.radius || 0)" :fill="p.fill || '#14A39A'" :stroke="p.stroke || 'none'" :stroke-width="p.strokeWidth || 0" :stroke-dasharray="p.dash ? '18 12' : undefined" />
      <foreignObject v-if="p.label" x="0" y="0" :width="comp.w" :height="comp.h">
        <div class="pl-shape-label" :style="{ color: p.labelColor || '#fff', fontSize: (p.labelSize || 40) + 'px' }">{{ p.label }}</div>
      </foreignObject>
    </svg>

    <!-- Panah -->
    <svg v-else-if="comp.type === 'arrow'" :viewBox="`0 0 ${arrowPath.w} ${arrowPath.h}`" width="100%" height="100%" overflow="visible">
      <line :x1="p.head === 'both' ? arrowPath.head : 0" :y1="arrowPath.h / 2" :x2="arrowPath.w - arrowPath.head" :y2="arrowPath.h / 2" :stroke="p.color || '#13254B'" :stroke-width="arrowPath.sw" :stroke-dasharray="p.dash ? '20 14' : undefined" />
      <polygon :points="`${arrowPath.w},${arrowPath.h / 2} ${arrowPath.w - arrowPath.head},${arrowPath.h / 2 - arrowPath.head / 1.6} ${arrowPath.w - arrowPath.head},${arrowPath.h / 2 + arrowPath.head / 1.6}`" :fill="p.color || '#13254B'" />
      <polygon v-if="p.head === 'both'" :points="`0,${arrowPath.h / 2} ${arrowPath.head},${arrowPath.h / 2 - arrowPath.head / 1.6} ${arrowPath.head},${arrowPath.h / 2 + arrowPath.head / 1.6}`" :fill="p.color || '#13254B'" />
    </svg>

    <!-- Garis -->
    <svg v-else-if="comp.type === 'line'" :viewBox="`0 0 ${comp.w} ${comp.h}`" width="100%" height="100%" overflow="visible">
      <line x1="0" :y1="comp.h / 2" :x2="comp.w" :y2="comp.h / 2" :stroke="p.color || '#13254B'" :stroke-width="p.width || 8" stroke-linecap="round" :stroke-dasharray="p.dash ? '20 14' : undefined" />
    </svg>

    <!-- Gambar bebas (pena) -->
    <svg v-else-if="comp.type === 'drawing'" :viewBox="drawingVB" width="100%" height="100%" preserveAspectRatio="none" overflow="visible">
      <path v-for="(s, i) in p.paths || []" :key="i" :d="s.d" fill="none" :stroke="s.color" :stroke-width="s.width" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
    </svg>

    <!-- Tabel -->
    <div v-else-if="comp.type === 'table'" class="pl-table-wrap">
      <table class="pl-table" :style="{ fontSize: (p.fontSize || 30) + 'px', color: p.color || '#13254B', borderColor: p.border || '#9DB0CF' }">
        <tr v-for="(row, ri) in p.rows || []" :key="ri" :class="{ head: p.header && ri === 0 }" :style="p.header && ri === 0 ? { background: p.headBg || '#13254B', color: '#fff' } : {}">
          <td v-for="(cell, ci) in row" :key="ci" :style="{ borderColor: p.border || '#9DB0CF' }">{{ cell }}</td>
        </tr>
      </table>
    </div>

    <!-- Kartu (dapat dibalik) -->
    <div v-else-if="comp.type === 'card'" class="pl-card" :class="{ flipped, flippable: p.flip }" :style="{ background: flipped ? (p.backBg || '#13254B') : (p.bg || '#FFF4D6'), color: flipped ? '#fff' : (p.color || '#13254B'), borderRadius: (p.radius ?? 24) + 'px', fontSize: (p.fontSize || 34) + 'px' }" @click="play && p.flip && (flipped = !flipped)">
      <template v-if="!flipped">
        <div v-if="p.title" class="pl-card-title">{{ p.title }}</div>
        <div class="pl-card-body">{{ p.body }}</div>
        <div v-if="p.flip" class="pl-card-hint">Sentuh untuk membalik ↻</div>
      </template>
      <div v-else class="pl-card-body back">{{ p.back }}</div>
    </div>

    <!-- Hotspot -->
    <div v-else-if="comp.type === 'hotspot'" class="pl-hotspot" :class="{ pulse: play && !popup }" :style="{ background: p.color || 'rgba(255,212,94,.55)', borderColor: p.border || '#E2A021' }" @click="play && (popup = !popup)">
      <span class="pl-hotspot-label">{{ p.label || '?' }}</span>
      <div v-if="popup || (ctx.mode === 'edit' && p.showInEditor)" class="pl-hotspot-pop" :class="p.popSide || 'bottom'" @click.stop="popup = false">
        <div>{{ p.reveal }}</div>
        <button v-if="p.speak" class="pl-speak inline" @click.stop="speak(p.reveal || '')">🔊</button>
      </div>
    </div>

    <!-- Tombol -->
    <button v-else-if="comp.type === 'button'" class="pl-button" :style="{ background: p.bg || '#1769C2', color: p.color || '#fff', fontSize: (p.fontSize || 36) + 'px', borderRadius: (p.radius ?? 20) + 'px' }" @click="onButton">{{ p.label || 'Tombol' }}</button>

    <!-- Bacakan (TTS) -->
    <button v-else-if="comp.type === 'tts'" class="pl-button pl-tts" :style="{ background: p.bg || '#14A39A', color: p.color || '#fff', fontSize: (p.fontSize || 34) + 'px', borderRadius: (p.radius ?? 20) + 'px' }" @click="onTts">{{ p.label || '🔊 Bacakan' }}</button>

    <!-- Audio -->
    <AudioPlayer v-else-if="comp.type === 'audio'" :comp="comp" />

    <!-- Video -->
    <VideoPlayer v-else-if="comp.type === 'video'" :comp="comp" />

    <!-- Papan tulis -->
    <Whiteboard v-else-if="comp.type === 'whiteboard'" :comp="comp" />

    <!-- Aktivitas -->
    <ActivityView v-else-if="comp.type === 'activity'" :comp="comp" />
  </div>
</template>
