<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { me, loadMe, sp } from '../session';
import { qs } from '../fmt';
import ConflictCard from '../components/ConflictCard.vue';

const u = me();
const status = ref('terbuka');
const rows = ref<any[] | null>(null);
async function load() { rows.value = await get('conflicts' + qs(sp({ status: status.value }))); }
onMounted(load);
</script>
<template>
  <div class="page-head">
    <div><h1>Konflik sinkronisasi</h1><p>Muncul bila data yang sama diubah di dashboard dan di IFP sebelum keduanya tersinkron. Tidak ada nilai yang ditimpa diam-diam.</p></div>
    <select v-model="status" style="width: auto" @change="load"><option value="terbuka">Perlu keputusan</option><option value="selesai">Sudah diselesaikan</option><option value="semua">Semua</option></select>
  </div>
  <div v-if="rows && !rows.length" class="empty">Tidak ada konflik{{ status === 'terbuka' ? ' yang menunggu keputusan' : '' }}. 👍</div>
  <ConflictCard v-for="c in rows || []" :key="c.id" :c="c" :session-id="c.session.id" :can-edit="u.is_teacher" @done="load(); loadMe()" />
</template>
