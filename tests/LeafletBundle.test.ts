import { expect, test } from 'bun:test';
import { readFileSync } from 'node:fs';
import { Window } from 'happy-dom';

const bundle = readFileSync(new URL('../assets/lib/leaflet/leaflet.js', import.meta.url), 'utf8');

test('bundled Leaflet 2 preserves the shared map factories and lifecycle', () => {
  const window = new Window({ url: 'https://fixture.test' });
  try {
    window.eval(bundle);
    const L = (window as any).L;
    expect(L.version).toBe('2.0.0-beta.5');
    const container = window.document.createElement('div');
    window.document.body.append(container);
    const map = L.map(container, { zoomAnimation: false }).setView([-6.2, 106.8], 13);
    expect(map.getCenter().lat).toBeCloseTo(-6.2);
    expect(map.dragging.enabled()).toBe(true);
    expect(map.keyboard.enabled()).toBe(true);
    expect(container.querySelector('.leaflet-control-zoom')).not.toBeNull();
    expect(container.querySelector('.leaflet-control-attribution')).not.toBeNull();
    const tiles = L.tileLayer('https://tiles.test/{z}/{x}/{y}.png').addTo(map);
    const circle = L.circle([-6.2, 106.8], { radius: 40000, fill: false }).addTo(map);
    const dot = L.circleMarker([-6.2, 106.8]).addTo(map);
    const line = L.polyline([
      [-6.2, 106.8],
      [-6.3, 106.9],
    ]).addTo(map);
    const marker = L.marker([-6.2, 106.8], {
      icon: L.divIcon({ html: '<span>Pin</span>' }),
    })
      .bindTooltip('Origin')
      .addTo(map);
    const defaultMarker = L.marker([-6.3, 106.9]).addTo(map);
    for (const layer of [tiles, circle, dot, line, marker, defaultMarker]) {
      expect(map.hasLayer(layer)).toBe(true);
    }
    expect(defaultMarker.getElement().getAttribute('src')).toStartWith('data:image/svg+xml');
    marker.openTooltip();
    expect(container.querySelector('.leaflet-tooltip')?.textContent).toBe('Origin');
    map.remove();
    expect(container.querySelector('.leaflet-map-pane')).toBeNull();
    expect(container.querySelector('.leaflet-control-container')).toBeNull();
    L.map(container).setView([0, 0], 1).remove();
  } finally {
    window.happyDOM.abort();
  }
});

test('Leaflet CSS is shipped from the pinned package and the runtime stays smaller than 1.9.4', () => {
  expect(readFileSync(new URL('../assets/lib/leaflet/leaflet.css', import.meta.url), 'utf8')).toBe(
    readFileSync(new URL('../node_modules/leaflet/dist/leaflet.css', import.meta.url), 'utf8'),
  );
  expect(Buffer.byteLength(bundle)).toBeLessThan(147552);
});
