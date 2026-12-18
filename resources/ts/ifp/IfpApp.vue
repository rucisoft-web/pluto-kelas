<script setup lang="ts">
import { onMounted } from 'vue';
import { st, init } from './store';
import Pair from './Pair.vue';
import Login from './Login.vue';
import Lock from './Lock.vue';
import Home from './Home.vue';
import Session from './Session.vue';
import SyncCenter from './SyncCenter.vue';
import History from './History.vue';
import Storage from './Storage.vue';
onMounted(() => init().catch((e) => { st.toast = 'Gagal membuka penyimpanan IFP: ' + e.message; st.toastKind = 'err'; }));
</script>
<template>
  <div v-if="!st.ready" class="k-center"><div style="color: #fff; text-align: center"><div class="k-spin" />Membuka Pluto Kelas…</div></div>
  <template v-else>
    <Pair v-if="st.screen === 'pair'" />
    <Login v-else-if="st.screen === 'login'" />
    <Lock v-else-if="st.screen === 'lock' || !st.current" />
    <Home v-else-if="st.screen === 'home'" />
    <Session v-else-if="st.screen === 'session'" :key="st.activeId || ''" />
    <SyncCenter v-else-if="st.screen === 'sync'" />
    <History v-else-if="st.screen === 'history'" />
    <Storage v-else-if="st.screen === 'storage'" />
  </template>
  <div v-if="st.busy" class="k-busy"><div><div class="k-spin" />{{ st.busy }}</div></div>
  <div v-if="st.toast" class="k-toast" :class="st.toastKind">{{ st.toast }}</div>
</template>
