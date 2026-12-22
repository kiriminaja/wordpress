import { mount, unmount } from 'svelte';
import DeliveryPin from '../components/DeliveryPin.svelte';
import {
  createClassicPin,
  createPinPresentation,
  type ClassicPinController,
  type NativeAddress,
  type PinDestination,
} from '../state/classic-pin.svelte';
import { saveClassicPin, type ClassicPinTransportConfig } from '../api/checkout';
import { nativeAddress, placeNativePin } from './native-address';
import type { Point } from '../map/types';
import type { MapProviderInput } from '../types/pin';
import type { SelectorBridge } from '../types/selector';
import type * as Leaflet from '../../leaflet';

export interface ClassicPinConfig extends ClassicPinTransportConfig {
  savedPinDrafts?: Partial<Record<'billing' | 'shipping', Point | null>>;
  indonesiaStates?: Record<string, string>;
  enabled?: boolean;
  needsShipping?: boolean;
  savedDestination?: PinDestination | null;
  i18n?: Record<string, string>;
  map?: MapProviderInput;
}
interface JQueryEvents {
  on(
    events: string,
    callback: (event: { type: string; target?: EventTarget | null }) => unknown,
  ): JQueryEvents;
  on(
    events: string,
    selector: string,
    callback: (event: { type: string; target?: EventTarget | null }) => unknown,
  ): JQueryEvents;
  off(events: string): JQueryEvents;
  trigger(event: string): JQueryEvents;
}
export type ClassicPinWindow = Window & {
  kiriofClassicCheckoutConfig?: ClassicPinConfig;
  kiriofBuyerPin?: ClassicPinBridge;
  kiriofBuyerSelectors?: SelectorBridge;
  kiriofClassicDistrictMutation?: { active: boolean; pending: unknown; failed?: boolean };
  jQuery?: (node: Element) => JQueryEvents;
  L?: typeof Leaflet;
};

export interface ClassicPinBridge {
  controller: ClassicPinController;
  changed(): void;
  restore(): void;
  dispose(): void;
}

/** Focused Woo event/placement bridge. No district, payment or address values are changed. */
export function startClassicPin(
  root: ClassicPinWindow = window as ClassicPinWindow,
): ClassicPinBridge | undefined {
  if (root.kiriofBuyerPin) return root.kiriofBuyerPin;
  const config = root.kiriofClassicCheckoutConfig;
  const $ = root.jQuery;
  const form = root.document.querySelector<HTMLFormElement>(
    'form.checkout, form.woocommerce-checkout',
  );
  if (
    !config?.enabled ||
    !config.map?.enabled ||
    !$ ||
    !form ||
    root.document.querySelector('.wc-block-checkout')
  )
    return;
  const strings = { ...config.i18n, ...config.map.i18n };
  const native = nativeAddress(form, config.indonesiaStates);
  const panel = root.document.createElement('section');
  panel.className = 'kiriof-classic-pin form-row form-row-wide';
  const hidden = root.document.createElement('input');
  hidden.type = 'hidden';
  hidden.name = 'kiriof_buyer_destination_snapshot';
  form.append(hidden);
  let disposed = false,
    lastDistrict = '';
  let timer: ReturnType<typeof setTimeout> | undefined;
  let editing = false;
  let contactKey = '';
  const currentContactKey = () =>
    JSON.stringify(
      [
        'billing_first_name',
        'billing_last_name',
        'billing_phone',
        'shipping_first_name',
        'shipping_last_name',
        'shipping_phone',
        'ship_to_different_address',
      ].map((name) => {
        const field = form.querySelector<HTMLInputElement>(`[name="${name}"]`);
        return field?.type === 'checkbox' ? field.checked : field?.value || '';
      }),
    );
  const presentation = createPinPresentation();
  // Public contract with other checkout map integrations: docs/architecture/CHECKOUT-PIN-HOOKS.md.
  const announce = (name: 'kiriof:pin-ready' | 'kiriof:pin-changed') => {
    const { scope, point } = controller.getState();
    root.document.body.dispatchEvent(
      new (root as Window & typeof globalThis).CustomEvent(name, {
        detail: { scope, coordinates: point ? { ...point } : null },
      }),
    );
  };
  let announced = 'null';
  const place = () =>
    placeNativePin(
      form,
      panel,
      native.scope(),
      strings.contactInformation || 'Contact Information',
    );
  const render = () => {
    if (disposed) return;
    for (const snapshot of form.querySelectorAll('[name="kiriof_buyer_destination_snapshot"]'))
      if (snapshot !== hidden) snapshot.remove();
    if (hidden.parentElement !== form) form.append(hidden);
    for (const candidate of form.querySelectorAll('.kiriof-classic-pin'))
      if (candidate !== panel) candidate.remove();
    hidden.value = JSON.stringify(controller.getState().destination);
    presentation.visible =
      config.needsShipping !== false && native.address().country === 'ID' && !native.collection();
    panel.hidden = !presentation.visible;
    presentation.requirement = '';
    place();
    const point = JSON.stringify(controller.getState().point);
    if (point !== announced) {
      announced = point;
      announce('kiriof:pin-changed');
    }
  };
  const controller = createClassicPin({
    address: native.address(),
    scope: native.scope(),
    savedDestination: config.savedDestination,
    savedCoordinates: config.savedPinDrafts?.[native.scope()],
    send: async (snapshot) => {
      await saveClassicPin(
        snapshot,
        config,
        strings.pinSaveFailed || 'Could not save the delivery pin. Please retry.',
        root.fetch.bind(root),
      );
      if (!disposed) $(root.document.body).trigger('update_checkout');
    },
    onChange: render,
  });
  const instantStatus = root.document.createElement('div');
  instantStatus.className = 'kiriof-classic-instant-status';
  instantStatus.setAttribute('role', 'status');
  instantStatus.setAttribute('aria-live', 'polite');
  instantStatus.hidden = true;
  panel.append(instantStatus);
  const select = (next: Point | null, expected: NativeAddress) =>
    controller.selectPoint(next, expected);
  const receive = (event: Event) => {
    const detail = (event as CustomEvent).detail;
    if (!detail || typeof detail.coordinates !== 'object') return;
    const state = controller.getState();
    if (detail.scope && detail.scope !== state.scope) return;
    select(detail.coordinates, state.address);
  };
  function changed() {
    if (disposed) return;
    // Woo can replace native fields before the selector's queued refresh runs.
    root.kiriofBuyerSelectors?.refresh();
    controller.updateAddress(native.address(), native.scope());
    const selected = native.district();
    const id = selected?.id || '';
    if (id !== lastDistrict || (selected && !controller.getState().selection)) {
      lastDistrict = id;
      void controller.selectDistrict(selected);
    }
    render();
  }
  announced = JSON.stringify(controller.getState().point);
  contactKey = currentContactKey();
  const current = native.district();
  lastDistrict = current?.id || '';
  if (!current || controller.getState().selection?.id !== current.id)
    void controller.selectDistrict(current);
  place();
  render();
  const component = mount(DeliveryPin, {
    target: panel,
    props: {
      controller,
      config,
      root,
      strings,
      select,
      get visible() {
        return presentation.visible;
      },
      get requirement() {
        return presentation.requirement;
      },
    },
  });
  $(form).on('input.kiriofClassicPin change.kiriofClassicPin', 'input, select', (event) => {
    if (event.target === hidden) return;
    clearTimeout(timer);
    editing = event.type === 'input';
    if (editing) changed();
    timer = setTimeout(
      () => {
        editing = false;
        changed();
        const next = currentContactKey();
        if (next !== contactKey) {
          contactKey = next;
          $(root.document.body).trigger('update_checkout');
        }
        controller.flush();
      },
      editing ? 700 : 200,
    );
  });
  $(root.document.body)
    .on('update_checkout.kiriofClassicPin', () => {
      changed();
      contactKey = currentContactKey();
    })
    .on(
      'updated_checkout.kiriofClassicPin checkout_error.kiriofClassicPin kiriof:classic-district-synced.kiriofClassicPin',
      (event) => {
        changed();
        if (event.type === 'kiriof:classic-district-synced' && controller.getState().queue.error)
          void controller.retry();
        else controller.flush();
      },
    )
    .on('country_to_state_changed.kiriofClassicPin init_checkout.kiriofClassicPin', place);
  $(form).on('checkout_place_order.kiriofClassicPin', () => {
    changed();
    const state = controller.getState();
    const instant = form.querySelector(
      'input.shipping_method:checked[value^="kiriminaja-instant:"]',
    );
    const invalid = Boolean(
      instant && (!state.point || state.queue.pending || state.queue.inFlight || state.queue.error),
    );
    if (invalid)
      presentation.requirement = strings.pinRequirement || 'Please select a delivery pin.';
    return !invalid;
  });
  const observer = new MutationObserver(() => {
    if (!disposed) place();
  });
  form
    .querySelectorAll(
      '.woocommerce-billing-fields__field-wrapper, .woocommerce-shipping-fields__field-wrapper',
    )
    .forEach((wrapper) => observer.observe(wrapper, { childList: true }));
  const dispose = () => {
    if (disposed) return;
    disposed = true;
    observer.disconnect();
    root.document.body.removeEventListener('kiriof:set-pin', receive);
    clearTimeout(timer);
    controller.dispose();
    $(form).off('.kiriofClassicPin');
    $(root.document.body).off('.kiriofClassicPin');
    root.removeEventListener('pagehide', dispose);
    void unmount(component);
    panel.remove();
    hidden.remove();
    delete root.kiriofBuyerPin;
  };
  root.addEventListener('pagehide', dispose);
  if (controller.getState().point) void controller.sync();
  const restore = () => {
    if (disposed) return;
    if (
      !form.contains(hidden) ||
      !form.contains(panel) ||
      form.querySelector('[name="kiriof_buyer_destination_snapshot"]') !== hidden ||
      form.querySelector('.kiriof-classic-pin') !== panel
    )
      changed();
  };
  const bridge = { controller, changed, restore, dispose };
  root.kiriofBuyerPin = bridge;
  root.document.body.addEventListener('kiriof:set-pin', receive);
  announce('kiriof:pin-ready');
  return bridge;
}
