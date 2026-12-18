<script setup lang="ts">
import { computed } from 'vue';
import { label } from '../session';
const p = defineProps<{ v: string | null | undefined; kind?: string; text?: string }>();
const t = computed(() => p.text ?? label(p.kind || 'status', p.v || ''));
</script>
<template><span class="badge" :class="'s-' + (v || 'belum')">{{ t }}</span></template>
