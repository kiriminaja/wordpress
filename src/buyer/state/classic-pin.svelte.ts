import {
  createQueue,
  type QueueState,
  type QueueOptions,
  type QueueResult,
} from './checkout-queue';
import { normalizeDestination, type Destination } from './destination';
import { normalizePoint } from '../map/leaflet';
import type { Point, PointInput } from '../map/types';

export type AddressScope = 'billing' | 'shipping';
export const addressFields = [
  'address_1',
  'address_2',
  'city',
  'state',
  'postcode',
  'country',
] as const;
export type NativeAddress = Record<(typeof addressFields)[number], string>;
export interface District {
  id: string;
  label: string;
}
export type PinDestination = Omit<Destination, 'version'> & {
  version: 1 | 2;
  destination_latitude?: string;
  destination_longitude?: string;
  shipping_address?: NativeAddress;
};
export interface PinSnapshot {
  action: 'save_classic_coordinates';
  address_scope: AddressScope;
  country: string;
  coordinates: Point | null;
}
export interface ClassicPinView {
  address: NativeAddress;
  scope: AddressScope;
  selection: District | null;
  point: Point | null;
  destination: PinDestination;
  queue: QueueState<PinSnapshot>;
}
export function address(input: Partial<Record<keyof NativeAddress, unknown>> = {}): NativeAddress {
  const result = {} as NativeAddress;
  for (const key of addressFields)
    result[key] = String(input[key] || '')
      .trim()
      .replace(/\s+/g, ' ');
  result.country = result.country.toUpperCase();
  result.postcode = result.postcode.replace(/\s+/g, '').toUpperCase();
  return result;
}
export function sameAddress(
  first: Partial<NativeAddress> = {},
  second: Partial<NativeAddress> = {},
) {
  return JSON.stringify(address(first)) === JSON.stringify(address(second));
}
export interface ClassicPinOptions extends Pick<
  QueueOptions<PinSnapshot>,
  'send' | 'isBlocked' | 'setTimeout' | 'clearTimeout'
> {
  address?: Partial<NativeAddress>;
  scope?: AddressScope;
  savedDestination?: PinDestination | null;
  savedCoordinates?: PointInput | null;
  onChange?(view: ClassicPinView): void;
}
/** Pin state reads native Woo fields but never owns or writes their values. */
export function createClassicPin(options: ClassicPinOptions) {
  let current = address(options.address);
  let scope = options.scope || 'billing';
  let selection: District | null = null;
  let point: Point | null = null;
  let destroyed = false;
  const saved = options.savedDestination;
  if (
    saved &&
    saved.country === current.country &&
    saved.postcode === current.postcode &&
    saved.district_id
  ) {
    selection = { id: saved.district_id, label: saved.district_label };
    if (
      saved.version === 2 &&
      saved.shipping_address &&
      sameAddress(saved.shipping_address, current)
    )
      point = normalizePoint(saved.destination_latitude, saved.destination_longitude);
  }
  if (current.country === 'ID' && options.savedCoordinates)
    point = normalizePoint(options.savedCoordinates.latitude, options.savedCoordinates.longitude);
  function destination(): PinDestination {
    const hasPostcode = /^[0-9]{5}$/.test(current.postcode);
    const value = normalizeDestination({
      district_id: current.country === 'ID' && hasPostcode ? selection?.id : '',
      district_label: current.country === 'ID' && hasPostcode ? selection?.label : '',
      country: current.country,
      postcode: current.postcode,
      address_type: 'shipping',
    });
    return point && value.district_id
      ? {
          ...value,
          version: 2,
          destination_latitude: point.latitude,
          destination_longitude: point.longitude,
          shipping_address: address(current),
        }
      : value;
  }
  const queue = createQueue<PinSnapshot>({ ...options, onChange: () => notify() });
  const state = (): ClassicPinView => ({
    address: address(current),
    scope,
    selection,
    point,
    destination: destination(),
    queue: queue.getState(),
  });
  let view = $state.raw<ClassicPinView>(state());
  function notify() {
    if (!destroyed) {
      view = state();
      options.onChange?.(view);
    }
  }
  function sync() {
    return queue.update({
      action: 'save_classic_coordinates',
      address_scope: scope,
      country: current.country,
      coordinates: point,
    });
  }
  return {
    get view() {
      return view;
    },
    getState: state,
    updateAddress(input: Partial<NativeAddress>, nextScope: AddressScope) {
      const next = address(input);
      if (sameAddress(current, next) && scope === nextScope) return false;
      const changedCountryOrScope = current.country !== next.country || scope !== nextScope;
      if (changedCountryOrScope) selection = null;
      current = next;
      scope = nextScope;
      if (changedCountryOrScope) {
        const hadPoint = point !== null;
        point = null;
        notify();
        if (hadPoint) void sync();
        return true;
      }
      notify();
      return true;
    },
    selectDistrict(next: District | null): Promise<QueueResult<PinSnapshot>> {
      selection =
        next && /^[1-9][0-9]*$/.test(String(next.id)) && next.label
          ? { id: String(next.id), label: next.label }
          : null;
      notify();
      return Promise.resolve({ status: 'success', snapshot: null, error: null });
    },
    selectPoint(next: PointInput | null, expected?: NativeAddress) {
      if (current.country !== 'ID' || (expected && !sameAddress(expected, current))) return false;
      const normalized = next ? normalizePoint(next.latitude, next.longitude) : null;
      if (next && !normalized) return false;
      if (
        normalized?.latitude === point?.latitude &&
        normalized?.longitude === point?.longitude
      )
        return true;
      point = normalized;
      notify();
      void sync();
      return true;
    },
    sync,
    retry: () => queue.retry(),
    flush: () => queue.resume(),
    dispose() {
      destroyed = true;
      queue.dispose();
    },
  };
}
export type ClassicPinController = ReturnType<typeof createClassicPin>;
export function createPinPresentation() {
  const presentation = $state({ visible: true, requirement: '' });
  return presentation;
}
