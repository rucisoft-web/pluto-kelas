<script setup lang="ts">
import St from './St.vue';
import { hari, jam } from '../fmt';
defineProps<{ s: any }>();
</script>
<template>
  <RouterLink :to="'/sesi/' + s.id" class="sess-row">
    <div class="when">{{ hari(s.started_at) }}<small>{{ jam(s.started_at) }}–{{ jam(s.ended_at) }} · {{ s.duration_minutes ?? '-' }} mnt</small></div>
    <div class="what">
      <b>{{ s.plan_title || s.media_title || 'Sesi tanpa rencana' }}</b>
      <div class="small muted">{{ s.classroom?.name }} · {{ s.subject || 'Mapel belum dipilih' }} · {{ s.teacher?.name }} · {{ s.device }}</div>
    </div>
    <div class="tags">
      <St :v="s.status" />
      <St v-if="s.sync_state && s.sync_state !== 'tersinkron'" :v="s.sync_state" kind="sync" />
      <span v-if="s.open_conflicts" class="badge s-konflik">{{ s.open_conflicts }} konflik</span>
      <span v-if="s.duplicate_review === 'perlu_tinjau'" class="badge s-duplikat">Kemungkinan duplikat</span>
      <span v-if="s.clock_warning" class="badge s-dijeda">Jam perangkat berbeda</span>
    </div>
  </RouterLink>
</template>
