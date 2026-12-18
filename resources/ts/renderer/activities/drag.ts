import { reactive } from 'vue';

/**
 * Seret dengan pointer events (jari, pena, mouse) di dalam stage yang diskalakan.
 * onDrop menerima nilai atribut data-drop dari elemen di bawah titik lepas.
 */
export function useDrag(onDrop: (key: string, drop: string | null) => void, enabled: () => boolean) {
  const st = reactive<{ key: string | null; dx: number; dy: number }>({ key: null, dx: 0, dy: 0 });
  let sx = 0, sy = 0, scale = 1, moved = false, el: HTMLElement | null = null;

  function down(e: PointerEvent, key: string) {
    if (!enabled()) return;
    el = e.currentTarget as HTMLElement;
    const r = el.getBoundingClientRect();
    scale = el.offsetWidth ? r.width / el.offsetWidth : 1;
    sx = e.clientX; sy = e.clientY; moved = false;
    st.key = key; st.dx = 0; st.dy = 0;
    el.setPointerCapture(e.pointerId);
    e.preventDefault();
  }
  function move(e: PointerEvent) {
    if (!st.key) return;
    st.dx = (e.clientX - sx) / scale;
    st.dy = (e.clientY - sy) / scale;
    if (Math.abs(st.dx) + Math.abs(st.dy) > 6) moved = true;
  }
  function up(e: PointerEvent): boolean {
    if (!st.key) return false;
    const key = st.key;
    st.key = null; st.dx = 0; st.dy = 0;
    if (!moved) return false; // ketukan, bukan seretan
    const prev = el?.style.pointerEvents;
    if (el) el.style.pointerEvents = 'none';
    const hit = document.elementsFromPoint(e.clientX, e.clientY).find((x) => (x as HTMLElement).dataset?.drop !== undefined) as HTMLElement | undefined;
    if (el) el.style.pointerEvents = prev || '';
    onDrop(key, hit ? hit.dataset.drop! : null);
    return true;
  }
  const style = (key: string) => (st.key === key ? { transform: `translate(${st.dx}px, ${st.dy}px)`, zIndex: '50' } : {});
  return { st, down, move, up, style };
}
