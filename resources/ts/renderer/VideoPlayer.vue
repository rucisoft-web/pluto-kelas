<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Comp } from '@/types';
import { useRender } from './context';

const props = defineProps<{ comp: Comp }>();
const ctx = useRender();
const el = ref<HTMLVideoElement | null>(null);
const src = computed(() => ctx.resolve(props.comp.props.asset));
const poster = computed(() => (props.comp.props.poster ? ctx.resolve(props.comp.props.poster) : undefined) || undefined);
const cues = computed<{ time: number; kind: string; text: string }[]>(() => (props.comp.props.cues || []).slice().sort((a: any, b: any) => a.time - b.time));
const done = ref<Set<number>>(new Set());
const active = ref<{ time: number; kind: string; text: string } | null>(null);
const showText = ref(false);

function onTime() {
  if (!el.value) return;
  const t = el.value.currentTime;
  for (const c of cues.value) {
    if (!done.value.has(c.time) && t >= c.time && t < c.time + 1.2) {
      done.value.add(c.time);
      el.value.pause();
      active.value = c;
      break;
    }
  }
}
function resume() {
  active.value = null;
  el.value?.play();
}
function onSeek() {
  if (!el.value) return;
  const t = el.value.currentTime;
  done.value = new Set(cues.value.filter((c) => c.time < t - 0.5).map((c) => c.time));
}
</script>

<template>
  <div class="pl-video">
    <video v-if="src && ctx.mode === 'play'" ref="el" :src="src" :poster="poster" controls playsinline preload="metadata" @timeupdate="onTime" @seeked="onSeek" />
    <div v-else class="pl-placeholder dark">
      <img v-if="poster" :src="poster" alt="" />
      <span>🎬 {{ comp.props.label || 'Video' }}<small v-if="cues.length"> · {{ cues.length }} penanda</small></span>
    </div>
    <div v-if="active" class="pl-cue">
      <div class="pl-cue-kind">{{ active.kind === 'question' ? '❓ Pertanyaan' : '⏸ Jeda sejenak' }}</div>
      <div class="pl-cue-text">{{ active.text }}</div>
      <button class="pl-button small" @click="resume">Lanjutkan video ▶</button>
    </div>
    <button v-if="comp.props.transcript && ctx.mode === 'play'" class="pl-audio-cc video" @click="showText = !showText">Transkrip</button>
    <div v-if="showText" class="pl-transcript video">{{ comp.props.transcript }}</div>
  </div>
</template>
