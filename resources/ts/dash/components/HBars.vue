<script setup lang="ts">
import { computed } from 'vue';
const p = defineProps<{ data: any; color?: string; suffix?: string }>();
const rows = computed(() => {
  const r = Array.isArray(p.data) ? p.data : Object.entries(p.data || {}).map(([label, value]) => ({ label, value }));
  return r;
});
const max = computed(() => Math.max(1, ...rows.value.map((r) => r.value)));
</script>
<template>
  <div class="hbars">
    <div v-for="r in rows" :key="r.label" class="hbar">
      <span>{{ r.label }}</span>
      <div class="track"><div class="fill" :class="color" :style="{ width: (r.value / max) * 100 + '%' }" /></div>
      <b>{{ r.value }}{{ suffix || '' }}</b>
    </div>
    <div v-if="!rows.length" class="muted small">Belum ada data.</div>
  </div>
</template>
