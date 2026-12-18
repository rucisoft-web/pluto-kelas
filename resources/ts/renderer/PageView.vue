<script setup lang="ts">
import { computed } from 'vue';
import type { PageData } from '@/types';
import CompView from './CompView.vue';
import { useRender } from './context';

const props = defineProps<{ page: PageData }>();
const ctx = useRender();

const bgStyle = computed(() => {
  const b = props.page.background || { color: '#fff', image: null, fit: 'cover' };
  const s: Record<string, string> = { backgroundColor: b.color || '#FFFFFF' };
  const layers: string[] = [];
  if (b.image) {
    const url = ctx.resolve(b.image);
    if (url) layers.push(`url("${url}")`);
  }
  if (b.gradient) layers.push(b.gradient);
  if (layers.length) {
    s.backgroundImage = layers.join(',');
    if (b.fit === 'tile') { s.backgroundRepeat = 'repeat'; s.backgroundSize = 'auto'; }
    else { s.backgroundRepeat = 'no-repeat'; s.backgroundPosition = 'center'; s.backgroundSize = b.fit === 'stretch' ? '100% 100%' : b.fit || 'cover'; }
  }
  return s;
});

const visible = computed(() => props.page.components.filter((c) => {
  if (ctx.mode === 'edit') return true;
  const t = ctx.state.toggled[c.id];
  return t === undefined ? !c.hidden : t;
}));
</script>

<template>
  <div class="pl-page" :style="bgStyle">
    <CompView v-for="(c, i) in visible" :key="c.id" :comp="c" :z="i + 1" />
    <slot />
  </div>
</template>
