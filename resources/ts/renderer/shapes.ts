/** Jalur SVG bentuk dalam kotak w×h. */
export function shapePath(shape: string, w: number, h: number, r = 0): string {
  const cx = w / 2, cy = h / 2;
  const poly = (pts: [number, number][]) => 'M' + pts.map((p) => p[0].toFixed(1) + ',' + p[1].toFixed(1)).join(' L') + ' Z';
  switch (shape) {
    case 'ellipse':
      return `M${cx},0 A${cx},${cy} 0 1,1 ${cx - 0.01},0 Z`;
    case 'triangle':
      return poly([[cx, 0], [w, h], [0, h]]);
    case 'right-triangle':
      return poly([[0, 0], [w, h], [0, h]]);
    case 'diamond':
      return poly([[cx, 0], [w, cy], [cx, h], [0, cy]]);
    case 'pentagon':
    case 'hexagon':
    case 'star': {
      const n = shape === 'pentagon' ? 5 : shape === 'hexagon' ? 6 : 5;
      const pts: [number, number][] = [];
      const steps = shape === 'star' ? n * 2 : n;
      for (let i = 0; i < steps; i++) {
        const a = -Math.PI / 2 + (i * 2 * Math.PI) / steps;
        const rr = shape === 'star' && i % 2 === 1 ? 0.45 : 1;
        pts.push([cx + Math.cos(a) * cx * rr, cy + Math.sin(a) * cy * rr]);
      }
      return poly(pts);
    }
    case 'heart':
      return `M${cx},${h * 0.9} C${-w * 0.1},${h * 0.45} ${w * 0.15},${-h * 0.15} ${cx},${h * 0.25} C${w * 0.85},${-h * 0.15} ${w * 1.1},${h * 0.45} ${cx},${h * 0.9} Z`;
    case 'speech':
      return `M${r},0 H${w - r} Q${w},0 ${w},${r} V${h * 0.72 - r} Q${w},${h * 0.72} ${w - r},${h * 0.72} H${w * 0.4} L${w * 0.22},${h} L${w * 0.26},${h * 0.72} H${r} Q0,${h * 0.72} 0,${h * 0.72 - r} V${r} Q0,0 ${r},0 Z`;
    case 'rect':
    default: {
      const rr = Math.min(r, w / 2, h / 2);
      return `M${rr},0 H${w - rr} Q${w},0 ${w},${rr} V${h - rr} Q${w},${h} ${w - rr},${h} H${rr} Q0,${h} 0,${h - rr} V${rr} Q0,0 ${rr},0 Z`;
    }
  }
}

export const SHAPES: Record<string, string> = {
  rect: 'Persegi panjang', ellipse: 'Lingkaran/elips', triangle: 'Segitiga', 'right-triangle': 'Segitiga siku-siku',
  diamond: 'Belah ketupat', pentagon: 'Segi lima', hexagon: 'Segi enam', star: 'Bintang', heart: 'Hati', speech: 'Balon kata',
};
