/** Zona waktu tampilan: zona waktu sekolah (diatur saat data pengguna dimuat). */
export let TZ: string | undefined;
export function setTz(tz?: string | null) { TZ = tz || undefined; }
export function tgl(s: string | null | undefined, withTime = false): string {
  if (!s) return '-';
  const d = new Date(s);
  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: TZ }) + (withTime ? ' ' + jam(s) : '');
}
export function hari(s: string | null | undefined): string {
  if (!s) return '-';
  return new Date(s).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: TZ });
}
export function jam(s: string | null | undefined): string {
  if (!s) return '';
  return new Date(s).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', timeZone: TZ });
}
export function size(b: number | null | undefined): string {
  const n = Number(b || 0);
  if (n > 1024 * 1024 * 1024) return (n / 1024 / 1024 / 1024).toFixed(1).replace('.', ',') + ' GB';
  if (n > 1024 * 1024) return (n / 1024 / 1024).toFixed(1).replace('.', ',') + ' MB';
  if (n > 1024) return Math.round(n / 1024) + ' KB';
  return n + ' B';
}
export function since(s: string | null | undefined): string {
  if (!s) return 'belum pernah';
  const m = Math.round((Date.now() - new Date(s).getTime()) / 60000);
  if (m < 1) return 'baru saja';
  if (m < 60) return m + ' menit lalu';
  if (m < 1440) return Math.round(m / 60) + ' jam lalu';
  return Math.round(m / 1440) + ' hari lalu';
}
export function pct(n: number | null | undefined): string {
  return n === null || n === undefined ? '–' : String(n).replace('.', ',') + '%';
}
export function isoDate(d: Date): string {
  const z = (x: number) => String(x).padStart(2, '0');
  return d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate());
}
export function localInput(s: string | null | undefined): string {
  if (!s) return '';
  const d = new Date(s);
  const z = (x: number) => String(x).padStart(2, '0');
  return isoDate(d) + 'T' + z(d.getHours()) + ':' + z(d.getMinutes());
}
export function qs(o: Record<string, any>): string {
  const p = Object.entries(o).filter(([, v]) => v !== '' && v !== null && v !== undefined).map(([k, v]) => encodeURIComponent(k) + '=' + encodeURIComponent(String(v)));
  return p.length ? '?' + p.join('&') : '';
}
