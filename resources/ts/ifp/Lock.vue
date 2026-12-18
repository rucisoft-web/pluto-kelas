<script setup lang="ts">
import { ref, computed } from 'vue';
import { st, unlock, activeSession, pendingCount } from './store';
import { since } from './util';
import PinPad from './PinPad.vue';
const sel = ref<number | null>(st.teachers.length === 1 ? st.teachers[0].id : null);
const err = ref('');
const act = computed(() => activeSession());
async function done(pin: string) {
  if (!sel.value) return;
  err.value = (await unlock(sel.value, pin)) || '';
}
const initials = (n: string) => n.split(/[ ,.]+/).filter((x) => x && x[0] === x[0].toUpperCase()).slice(0, 2).map((x) => x[0]).join('');
</script>
<template>
  <div class="k-center">
    <div class="k-panel" style="width: 860px">
      <div class="k-row between">
        <div class="k-row"><img src="/pluto-icon.svg" width="48" height="48" alt="" /><div><h1 style="font-size: 28px">Pluto Kelas</h1><div class="k-muted k-small">{{ st.device?.device_name }} · {{ st.device?.school.name }}</div></div></div>
        <div class="k-small" style="text-align: right">
          <span class="k-badge" :class="st.online ? 'b-tersinkron' : 'b-tersimpan_lokal'">{{ st.online ? '● Online' : '○ Offline' }}</span>
          <div class="k-muted">Sinkron {{ since(st.lastSyncAt) }}<span v-if="pendingCount()"> · {{ pendingCount() }} sesi menunggu</span></div>
        </div>
      </div>
      <div v-if="act" class="k-notice warn" style="margin-top: 14px">Sesi <b>{{ act.classroom_name }}</b> ({{ act.teacher_name }}) masih {{ act.status === 'dijeda' ? 'dijeda' : 'berjalan' }}. Masukkan PIN guru tersebut untuk melanjutkan.</div>
      <div v-if="!st.teachers.length" class="k-notice">Belum ada guru yang masuk di IFP ini.</div>
      <div class="k-teachers">
        <div v-for="t in st.teachers" :key="t.id" class="k-teacher" :class="{ on: sel === t.id }" @click="sel = t.id; err = ''">
          <div class="av">{{ initials(t.name) }}</div>{{ t.name }}
          <div v-if="t.needs_login || new Date(t.expires_at) < new Date()" class="k-small" style="color: #9B2121">Perlu masuk ulang</div>
        </div>
        <div class="k-teacher" @click="st.screen = 'login'"><div class="av" style="background: #0089C9">＋</div>Guru lain</div>
      </div>
      <PinPad v-if="sel" :error="err" @done="done" />
    </div>
  </div>
</template>
