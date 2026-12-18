<script setup lang="ts">
import { computed, ref } from 'vue';
import { useDrag } from './drag';
import { useRender } from '../context';
import { shuffle } from '../util';

const props = defineProps<{ params: any; play: boolean; teacher: boolean }>();
const emit = defineEmits(['changed']);
const ctx = useRender();
const items = computed<{ id: string; label: string; image?: string; target: string }[]>(() => props.params.items || []);
const targets = computed<{ id: string; label: string; color?: string }[]>(() => props.params.targets || []);
const placed = ref<Record<string, string>>({}); // itemId -> targetId
const selected = ref<string | null>(null);
const result = ref<Record<string, boolean> | null>(null);
const trayOrder = ref(shuffle(items.value.map((i) => i.id)));

const drag = useDrag((key, drop) => place(key, drop === '__tray' ? null : drop), () => props.play);

function place(itemId: string, targetId: string | null) {
  if (targetId) placed.value[itemId] = targetId;
  else delete placed.value[itemId];
  result.value = null;
  selected.value = null;
  emit('changed');
}
function tapItem(id: string) {
  if (!props.play) return;
  selected.value = selected.value === id ? null : id;
}
function tapTarget(tid: string) {
  if (selected.value) place(selected.value, tid);
}
function onUp(e: PointerEvent, id: string) {
  if (!drag.up(e)) tapItem(id);
}
const tray = computed(() => trayOrder.value.map((id) => items.value.find((i) => i.id === id)).filter((i) => i && !placed.value[i.id]) as typeof items.value);
const inTarget = (tid: string) => items.value.filter((i) => placed.value[i.id] === tid);

defineExpose({
  check() {
    const r: Record<string, boolean> = {};
    items.value.forEach((i) => (r[i.id] = placed.value[i.id] === i.target));
    result.value = r;
    return { correct: Object.values(r).filter(Boolean).length, total: items.value.length, placed: { ...placed.value } };
  },
  reset() { placed.value = {}; result.value = null; selected.value = null; trayOrder.value = shuffle(items.value.map((i) => i.id)); },
  reveal() { const m: Record<string, string> = {}; items.value.forEach((i) => (m[i.id] = i.target)); placed.value = m; result.value = null; },
});
</script>

<template>
  <div class="act-dd">
    <div class="dd-tray" data-drop="__tray" @click="selected && place(selected, null)">
      <div v-for="it in tray" :key="it.id" class="chip" :class="{ sel: selected === it.id }" :style="drag.style(it.id)"
        @pointerdown="drag.down($event, it.id)" @pointermove="drag.move" @pointerup="onUp($event, it.id)" @click.stop>
        <img v-if="it.image && ctx.resolve(it.image)" :src="ctx.resolve(it.image) || ''" alt="" draggable="false" />
        <span>{{ it.label }}</span>
      </div>
      <div v-if="!tray.length" class="dd-empty">Semua objek sudah ditempatkan</div>
    </div>
    <div class="dd-targets" :style="{ gridTemplateColumns: `repeat(${Math.min(targets.length, 4)}, 1fr)` }">
      <div v-for="t in targets" :key="t.id" class="dd-target" :class="{ armed: !!selected }" :data-drop="t.id" :style="{ borderColor: t.color || '#1769C2' }" @click="tapTarget(t.id)">
        <div class="dd-target-label" :style="{ background: t.color || '#1769C2' }">{{ t.label }}</div>
        <div class="dd-target-items">
          <div v-for="it in inTarget(t.id)" :key="it.id" class="chip placed" :class="{ ok: result && result[it.id], no: result && !result[it.id], sel: selected === it.id }" :style="drag.style(it.id)"
            @pointerdown.stop="drag.down($event, it.id)" @pointermove="drag.move" @pointerup="onUp($event, it.id)" @click.stop>
            <img v-if="it.image && ctx.resolve(it.image)" :src="ctx.resolve(it.image) || ''" alt="" draggable="false" />
            <span>{{ it.label }}</span>
            <b v-if="result">{{ result[it.id] ? '✔' : '✘' }}</b>
          </div>
        </div>
      </div>
    </div>
    <div class="act-tip">Seret objek ke kotak yang tepat, atau sentuh objek lalu sentuh kotaknya.</div>
  </div>
</template>
