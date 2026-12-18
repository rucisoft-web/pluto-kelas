<script setup lang="ts">
import { onMounted, ref, shallowRef } from 'vue';
import { useRoute } from 'vue-router';
import { get, put } from '@/api';
import { me, session } from '../session';
import { size, tgl } from '../fmt';
import { toast, errMsg } from '../ui';
import { verifyPackage, loadPages, makeResolver } from '../../pluto/package';
import PlayerShell from '../../renderer/PlayerShell.vue';

const route = useRoute();
const u = me();
const v = ref<any>(null);
const err = ref('');
const preview = shallowRef<any>(null);
const loadingPrev = ref('');
onMounted(async () => { try { v.value = await get('media/versions/' + route.params.id); } catch (e: any) { err.value = e.message; } });
async function openPreview() {
  loadingPrev.value = 'Mengunduh paket…';
  try {
    const res = await fetch('/unduh/media/' + v.value.id, { credentials: 'same-origin' });
    if (!res.ok) throw new Error('Gagal mengunduh paket (' + res.status + ').');
    const blob = await res.blob();
    const m = await verifyPackage(blob, '', (msg) => (loadingPrev.value = msg));
    preview.value = { title: m.title, pages: await loadPages(m), resolve: makeResolver(m) };
  } catch (e) { toast(errMsg(e), 'err'); } finally { loadingPrev.value = ''; }
}
async function grant(status: string) {
  try { await put('media/' + v.value.media_pk + '/grant', { school_id: session.adminSchool, status }); toast('Hak pakai diperbarui.'); } catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div v-if="err" class="notice err">{{ err }}</div>
  <template v-if="v">
    <div class="crumbs"><RouterLink to="/media">Pustaka Media</RouterLink> › {{ v.title }}</div>
    <div class="proj-head">
      <div>
        <h1 style="margin: 0">{{ v.title }} <span class="badge">v{{ v.version }}</span></h1>
        <div class="muted">{{ v.page_count }} layar · {{ v.activity_count }} aktivitas · ±{{ v.duration_minutes }} menit · {{ size(v.size) }}</div>
        <div class="row wrap gap-top"><span v-for="c in v.coverage" :key="c.jenjang + c.grade" class="badge">{{ c.jenjang }} kelas {{ c.grade }} · {{ c.subject }}</span></div>
        <div class="mono small muted gap-top">{{ v.media_id }} · SHA-256 {{ v.sha256?.slice(0, 16) }}…</div>
      </div>
      <div class="row wrap">
        <button class="btn sm primary" :disabled="!!loadingPrev" @click="openPreview">▶ Pratinjau</button>
        <a class="btn sm" :href="'/unduh/media/' + v.id">⬇ Unduh .pluto</a>
        <template v-if="u.is_admin"><button class="btn sm" @click="grant('aktif')">Bagikan ke sekolah terpilih</button><button class="btn sm danger" @click="grant('dicabut')">Cabut hak sekolah</button></template>
        <RouterLink v-if="u.is_teacher" :to="'/rencana/baru?media_version_id=' + v.id" class="btn sm">＋ Rencana sesi</RouterLink>
      </div>
    </div>
    <div v-if="loadingPrev" class="notice">{{ loadingPrev }}</div>
    <div v-if="v.all_versions.length > 1" class="notice">Versi tersedia:
      <RouterLink v-for="x in v.all_versions" :key="x.id" :to="'/media/' + x.id" style="margin-right: 10px" :class="{ muted: x.id === v.id }">v{{ x.version }} ({{ tgl(x.created_at) }})</RouterLink>
      <div class="small">Rencana & sesi tetap memakai versi yang dipilih saat itu; versi baru tidak menimpa riwayat.</div>
    </div>
    <div class="grid2 gap-top">
      <div class="card"><h3 style="margin-top: 0">Tujuan pembelajaran</h3>
        <div v-for="o in v.objectives" :key="o.ref" class="obj"><code>{{ o.code }}</code> {{ o.text }}<div v-if="o.indicator" class="small muted">Indikator: {{ o.indicator }}</div></div>
        <p class="small muted">Dipakai di {{ v.plans }} rencana sesi sekolah.</p>
      </div>
      <div class="card"><h3 style="margin-top: 0">Layar dan aktivitas</h3>
        <div v-for="pg in v.pages" :key="pg.uid" class="small" style="padding: 3px 0"><b>{{ pg.no }}. {{ pg.title }}</b> <span class="muted">· {{ pg.kind }}</span>
          <div v-for="a in pg.activities" :key="a.key" style="padding-left: 18px">🧩 {{ a.label }}: {{ a.instruction }}</div>
        </div>
      </div>
    </div>
    <div v-if="preview" class="modal" style="padding: 0">
      <div style="position: fixed; inset: 0; background: #0B1530"><PlayerShell :title="preview.title" :pages="preview.pages" :resolve="preview.resolve" closable @close="preview = null" /></div>
    </div>
  </template>
</template>
