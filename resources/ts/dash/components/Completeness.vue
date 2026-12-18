<script setup lang="ts">
import { tgl } from '../fmt';
defineProps<{ c: any }>();
</script>
<template>
  <div v-if="c" class="complete" :class="{ ok: c.complete }">
    <h4>{{ c.complete ? '✓ Data periode ini lengkap' : '⚠ Data mungkin belum lengkap' }}</h4>
    <div class="small">
      Periode {{ tgl(c.period?.from) }} – {{ tgl(c.period?.to) }} · {{ c.synced_sessions }} sesi tersinkron ·
      sinkron terakhir {{ tgl(c.last_session_sync_at, true) }}
    </div>
    <ul v-if="c.warnings?.length" class="small">
      <li v-for="w in c.warnings" :key="w">{{ w }}</li>
    </ul>
    <div class="src">{{ c.source }} · Dibuat {{ tgl(c.generated_at, true) }}</div>
  </div>
</template>
