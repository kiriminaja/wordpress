// Keep the shared WordPress window.L contract while tree-shaking Leaflet 2.
import {
  Circle,
  CircleMarker,
  DivIcon,
  LeafletMap,
  Marker,
  Polyline,
  TileLayer,
  version,
} from 'leaflet';

export { version };
export type * from 'leaflet';
export const map = (...args: ConstructorParameters<typeof LeafletMap>) => new LeafletMap(...args);
export const tileLayer = (...args: ConstructorParameters<typeof TileLayer>) =>
  new TileLayer(...args);
export const circle = (...args: ConstructorParameters<typeof Circle>) => new Circle(...args);
export const circleMarker = (...args: ConstructorParameters<typeof CircleMarker>) =>
  new CircleMarker(...args);
export const marker = (...args: ConstructorParameters<typeof Marker>) => new Marker(...args);
export const divIcon = (...args: ConstructorParameters<typeof DivIcon>) => new DivIcon(...args);
export const polyline = (...args: ConstructorParameters<typeof Polyline>) => new Polyline(...args);
