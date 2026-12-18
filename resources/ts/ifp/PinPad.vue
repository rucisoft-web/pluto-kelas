<script setup lang="ts">
import { ref } from 'vue';
const props = withDefaults(defineProps<{ len?: number; error?: string }>(), { len: 6, error: '' });
const emit = defineEmits<{ done: [string] }>();
const v = ref('');
function press(k: string) {
  if (k === '⌫') v.value = v.value.slice(0, -1);
  else if (k === 'OK') { if (v.value.length >= 4) { emit('done', v.value); v.value = ''; } }
  else if (v.value.length < 8) v.value += k;
}
defineExpose({ clear: () => (v.value = '') });
void props;
</script>
<template>
  <div>
    <div class="k-pin"><span v-for="i in Math.max(len, v.length, 4)" :key="i" :class="{ f: i <= v.length }" /></div>
    <div v-if="error" class="k-notice err" style="text-align: center">{{ error }}</div>
    <div class="k-pad">
      <button v-for="k in ['1', '2', '3', '4', '5', '6', '7', '8', '9', '⌫', '0', 'OK']" :key="k" :style="k === 'OK' ? 'background:#0089C9;color:#fff;border-color:#0089C9' : ''" @click="press(k)">{{ k }}</button>
    </div>
  </div>
</template>
