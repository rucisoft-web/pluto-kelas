<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = withDefaults(defineProps<{ zoom?: number | null }>(), { zoom: null });
const wrap = ref<HTMLElement | null>(null);
const scale = ref(0.5);
let ro: ResizeObserver | null = null;

function fit() {
  if (!wrap.value) return;
  if (props.zoom) { scale.value = props.zoom; return; }
  const r = wrap.value.getBoundingClientRect();
  scale.value = Math.max(0.05, Math.min(r.width / 1920, r.height / 1080));
}
onMounted(() => { fit(); ro = new ResizeObserver(fit); if (wrap.value) ro.observe(wrap.value); });
onBeforeUnmount(() => ro?.disconnect());
defineExpose({ scale, fit });
</script>

<template>
  <div ref="wrap" class="pl-stage-wrap">
    <div class="pl-stage-box" :style="{ width: 1920 * (zoom || scale) + 'px', height: 1080 * (zoom || scale) + 'px' }">
      <div class="pl-stage" :style="{ transform: `scale(${zoom || scale})` }">
        <slot :scale="zoom || scale" />
      </div>
    </div>
  </div>
</template>
