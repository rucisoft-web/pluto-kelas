<script setup lang="ts">
defineProps<{ title: string; wide?: boolean }>();
const emit = defineEmits<{ close: [] }>();
</script>
<template>
  <div class="modal" @click.self="emit('close')">
    <div class="modal-box" :class="{ wide }">
      <div class="row between"><h3>{{ title }}</h3><button class="btn ghost sm" @click="emit('close')">✕</button></div>
      <slot />
    </div>
  </div>
</template>
