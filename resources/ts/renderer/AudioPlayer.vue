<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Comp } from '@/types';
import { useRender } from './context';

const props = defineProps<{ comp: Comp }>();
const ctx = useRender();
const el = ref<HTMLAudioElement | null>(null);
const playing = ref(false);
const progress = ref(0);
const showText = ref(false);
const src = computed(() => ctx.resolve(props.comp.props.asset));

function toggle() {
  if (ctx.mode !== 'play' || !el.value) return;
  if (el.value.paused) el.value.play().catch(() => ctx.notify('Audio tidak dapat diputar di perangkat ini.'));
  else el.value.pause();
}
</script>

<template>
  <div class="pl-audio" :style="{ background: comp.props.bg || '#EAF2FF', color: comp.props.color || '#13254B' }">
    <button class="pl-audio-btn" :aria-label="playing ? 'Jeda' : 'Putar'" @click="toggle">{{ playing ? '⏸' : '▶' }}</button>
    <div class="pl-audio-info">
      <div class="pl-audio-label">{{ comp.props.label || 'Audio' }}</div>
      <div class="pl-audio-bar"><div :style="{ width: progress + '%' }" /></div>
    </div>
    <button v-if="comp.props.transcript" class="pl-audio-cc" @click.stop="ctx.mode === 'play' && (showText = !showText)">Teks</button>
    <div v-if="showText" class="pl-transcript">{{ comp.props.transcript }}</div>
    <audio v-if="src && ctx.mode === 'play'" ref="el" :src="src" preload="metadata" :autoplay="comp.props.autoplay"
      @play="playing = true" @pause="playing = false" @ended="playing = false; progress = 100"
      @timeupdate="el && el.duration && (progress = (el.currentTime / el.duration) * 100)" />
  </div>
</template>
