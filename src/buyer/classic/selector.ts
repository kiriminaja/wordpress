import { mount, unmount } from 'svelte';
import BuyerCombobox from '../components/BuyerCombobox.svelte';
import { SelectorState } from '../state/selector-state.svelte';
import { searchSubdistrict } from '../api/subdistrict';
import type { SelectorBridge, SelectorConfig, SelectorOption } from '../types/selector';
import { syncDistrictAddress } from './district-address';
import { syncDistrictRequirement } from './district-requirement';
import { isFunnelKitCheckout, usesShippingAddress } from './address-scope';
import { clearFunnelKitLayout, syncFunnelKitLayout } from './funnelkit-layout';
import { syncClassicFieldStyle } from './field-style';

type JQueryField = {
  data: (key: string, value?: unknown) => unknown;
  selectWoo?: (action: string) => void;
  select2?: (action: string) => void;
  on: (events: string, callback: () => void) => void;
  off: (events: string) => void;
};
type DistrictChoice = { scope: string; value: string; label: string };
type ClassicWindow = Window & {
  kiriofBillingAddressConfig?: SelectorConfig;
  kiriofAccountShippingConfig?: SelectorConfig;
  kiriofAjax?: { nonce?: string; ajaxurl?: string };
  kiriofBuyerSelectors?: SelectorBridge;
  kiriofClassicChoices?: SelectorBridge;
  kiriofClassicDistrictMutation?: { ready?: boolean };
  jQuery?: (node: Element) => JQueryField;
  kiriofSetClassicDistrictLabel?: (field: JQueryField, label: string, separate: number) => void;
};
type RecordEntry = {
  select: HTMLSelectElement;
  wrapper: HTMLDivElement;
  component: ReturnType<typeof mount>;
  state: SelectorState;
  signature: string;
  scope: string;
  generation: number;
  recoveryAttempt?: string;
  recoveryFailed?: boolean;
  debounce?: ReturnType<typeof setTimeout>;
  deadline?: ReturnType<typeof setTimeout>;
  controller?: AbortController;
  change: EventListener;
  tabindex: string | null;
  ariaHidden: string | null;
};
const metadata = [
  'data-courier',
  'data-label',
  'data-price',
  'data-original-price',
  'data-savings',
  'data-note',
];

/** Native Woo fields retain form/save authority; this bridge owns presentation only. */
export function startClassicSelectors(
  root: ClassicWindow = window as ClassicWindow,
): SelectorBridge {
  if (root.kiriofBuyerSelectors) return root.kiriofBuyerSelectors;
  const document = root.document;
  const config = root.kiriofAccountShippingConfig || root.kiriofBillingAddressConfig || {};
  // wp_localize_script serializes top-level true as "1".
  const checkoutRecovery = config.isCheckout === true || config.isCheckout === '1';
  const strings = config.i18n || {};
  const districtKey = config.fieldKey || 'kiriof_destination_area';
  const records = new Map<HTMLSelectElement, RecordEntry>();
  const displays = new WeakMap<HTMLSelectElement, Map<string, (string | null)[]>>();
  const districtChoices = new Map<string, DistrictChoice>();
  const recovered = new Map<string, { rows: SelectorOption[]; value: string }>();
  const manualContexts = new Set<string>();
  const published = new Set<string>();
  let publishing = false;
  let stopped = false;
  let queued = false;
  let observer: MutationObserver | undefined;
  const accountForm = (select: Element) =>
    !!select.closest('form')?.querySelector('.kiriof-account-shipping');
  const active = () =>
    !stopped &&
    !!document.querySelector(
      'form.checkout, form.woocommerce-checkout, form .kiriof-account-shipping',
    ) &&
    !document.querySelector('.wc-block-checkout');
  const district = (select: HTMLSelectElement) =>
    select.name === districtKey || select.name === 'kiriof_shipping_destination_area';
  const shipping = (select: HTMLSelectElement) =>
    select.classList.contains('kiriof-classic-shipping-method-select');
  const eligible = (select: HTMLSelectElement) =>
    (accountForm(select) && select.id === 'shipping_state') ||
    (!!select.closest('form.checkout, form.woocommerce-checkout') &&
      (district(select) ||
        shipping(select) ||
        ['billing_state', 'shipping_state'].includes(select.id)));
  function addressScope(select: HTMLSelectElement) {
    if (checkoutRecovery && !accountForm(select) && select.form)
      syncDistrictAddress(select.form, config.indonesiaStates);
    const type =
      select.name === 'kiriof_shipping_destination_area' || accountForm(select)
        ? 'shipping'
        : 'billing';
    const country = document.getElementById(`${type}_country`) as HTMLSelectElement | null;
    const state = document.getElementById(`${type}_state`) as HTMLSelectElement | null;
    const postcode = document.getElementById(`${type}_postcode`) as HTMLInputElement | null;
    const separate = usesShippingAddress(select.form || document);
    return JSON.stringify([
      country?.value ?? config[`${type}Country`],
      state?.value ?? '',
      postcode?.value ?? '',
      separate,
    ]);
  }
  function preserve(select: HTMLSelectElement) {
    if (!shipping(select)) return;
    const saved = displays.get(select) || new Map();
    for (const option of select.options) {
      if (option.hasAttribute('data-label'))
        saved.set(
          option.value,
          metadata.map((key) => option.getAttribute(key)),
        );
      else if (saved.has(option.value))
        metadata.forEach((key, i) => {
          const value = saved.get(option.value)?.[i];
          if (value !== null && value !== undefined && option.getAttribute(key) !== value)
            option.setAttribute(key, value);
        });
    }
    displays.set(select, saved);
  }
  function options(select: HTMLSelectElement): SelectorOption[] {
    return Array.from(select.options, (option) => ({
      value: option.value,
      label: option.getAttribute('data-label') || option.text,
      disabled:
        option.disabled ||
        (option.parentElement?.tagName === 'OPTGROUP' &&
          (option.parentElement as HTMLOptGroupElement).disabled),
      courier: option.dataset.courier,
      price: option.dataset.price,
      originalPrice: option.dataset.originalPrice,
      savings: option.dataset.savings,
      note: option.dataset.note,
    }));
  }
  function destroyWoo(select: HTMLSelectElement) {
    const field = root.jQuery?.(select);
    const instance = field?.data('select2') || field?.data('selectWoo');
    if (field && instance) {
      // Invoke the plugin on this field, never on a global selector (countries
      // remain Woo-owned). A legacy initializer can run after our first mount.
      const destroy = field.data('select2')
        ? field.select2 || field.selectWoo
        : field.selectWoo || field.select2;
      destroy?.call(field, 'destroy');
    }
    // An old plugin may have lost its jQuery data before leaving its sibling
    // behind. Only remove a container whose ARIA IDs identify this exact select.
    const containerId = `select2-${select.id}-container`;
    const resultsId = `select2-${select.id}-results`;
    if (select.id) {
      const siblings = [select.previousElementSibling, select.nextElementSibling];
      if (select.parentElement?.classList.contains('kiriof-buyer-selector'))
        siblings.push(...select.parentElement.querySelectorAll('.select2-container'));
      for (const sibling of siblings) {
        if (!sibling?.classList.contains('select2-container')) continue;
        const owned = Array.from(
          sibling.querySelectorAll('[id], [aria-labelledby], [aria-controls], [aria-owns]'),
        ).some(
          (node) =>
            node.id === containerId ||
            ['aria-labelledby', 'aria-controls', 'aria-owns'].some((attribute) =>
              (node.getAttribute(attribute) || '')
                .split(/\s+/)
                .some((id) => id === containerId || id === resultsId),
            ),
        );
        if (owned) sibling.remove();
      }
    }
    select.classList.remove('select2-hidden-accessible');
    if (records.has(select)) {
      if (select.getAttribute('tabindex') !== '-1') select.setAttribute('tabindex', '-1');
      if (select.getAttribute('aria-hidden') !== 'true') select.setAttribute('aria-hidden', 'true');
    }
  }
  function signature(select: HTMLSelectElement) {
    return JSON.stringify([
      select.value,
      select.disabled,
      select.required,
      select.getAttribute('aria-required'),
      select.getAttribute('aria-invalid'),
      select.getAttribute('aria-describedby'),
      options(select),
    ]);
  }
  function choiceKey(select: HTMLSelectElement) {
    if (!district(select) || accountForm(select)) return null;
    return select.name === 'kiriof_shipping_destination_area' ? 'shipping' : 'billing';
  }
  function rememberChoice(select: HTMLSelectElement) {
    const key = choiceKey(select);
    if (key) {
      if (select.form) syncDistrictAddress(select.form, config.indonesiaStates, key);
      manualContexts.add(`${key}:${addressScope(select)}`);
      districtChoices.set(key, {
        scope: addressScope(select),
        value: select.value,
        label: select.value
          ? Array.from(select.options).find((option) => option.value === select.value)?.text || ''
          : '',
      });
    }
  }
  function synchronize(record: RecordEntry) {
    const { select, state } = record;
    const key = choiceKey(select);
    if (key) {
      // Checkout refreshes can replace both the field and its option list. Only
      // an explicit choice is replayed; initial/server defaults remain native-owned.
      const saved = districtChoices.get(key);
      if (saved && saved.scope !== addressScope(select)) districtChoices.delete(key);
      if (saved && saved.scope === addressScope(select)) {
        let option = Array.from(select.options).find((entry) => entry.value === saved.value);
        if (!option) {
          option = document.createElement('option');
          option.value = saved.value;
          option.text = saved.label;
          select.append(option);
        }
        if (saved.value && option.text !== saved.label) option.text = saved.label;
        if (select.value !== saved.value) select.value = saved.value;
      }
    }
    preserve(select);
    if (key && districtChoices.has(key)) syncLabel(record);
    const next = signature(select);
    if (next === record.signature) return;
    state.value = select.value;
    state.options = options(select);
    state.disabled = select.disabled;
    state.required = select.getAttribute('aria-required') ?? (select.required ? 'true' : undefined);
    state.invalid = select.getAttribute('aria-invalid') ?? undefined;
    state.describedBy = select.getAttribute('aria-describedby') ?? undefined;
    record.signature = next;
  }
  function cancel(record: RecordEntry) {
    record.generation++;
    clearTimeout(record.debounce);
    clearTimeout(record.deadline);
    record.controller?.abort();
    record.controller = undefined;
    record.state.loading = false;
  }
  function syncLabel(record: RecordEntry) {
    if (!district(record.select)) return;
    const label = record.select.value
      ? Array.from(record.select.options).find((option) => option.value === record.select.value)
          ?.text || ''
      : '';
    const field = root.jQuery?.(record.select);
    const name =
      record.select.name === 'kiriof_shipping_destination_area'
        ? 'kiriof_shipping_destination_area_name'
        : 'kiriof_destination_area_name';
    const hidden = document.querySelector<HTMLInputElement>(`[name="${name}"]`);
    const labelChanged = !hidden || hidden.value !== label;
    if (hidden && labelChanged) hidden.value = label;
    if (field) {
      field.data('kiriofSelectedDistrictText', label);
      if (labelChanged)
        root.kiriofSetClassicDistrictLabel?.(
          field,
          label,
          document.querySelectorAll('[name="ship_to_different_address"]:checked').length,
        );
    }
  }
  function recoveryKey(record: RecordEntry) {
    return `${choiceKey(record.select)}:${addressScope(record.select)}`;
  }
  function manualIntent(record: RecordEntry) {
    manualContexts.add(recoveryKey(record));
    record.recoveryFailed = false;
  }
  function recover(record: RecordEntry, retry = false) {
    const type = choiceKey(record.select);
    if (!checkoutRecovery || !type || accountForm(record.select) || !active()) return;
    const scope = addressScope(record.select);
    const key = recoveryKey(record);
    const [country, , postcode] = JSON.parse(scope) as [string, string, string, boolean];
    if (country?.toUpperCase() !== 'ID' || !/^[0-9]{5}$/.test(postcode)) return;
    if (manualContexts.has(key) || districtChoices.get(type)?.scope === scope) return;
    const publish = (value: string) => {
      const separate = usesShippingAddress(record.select.form || document);
      if (
        !value ||
        type !== (separate ? 'shipping' : 'billing') ||
        published.has(key) ||
        (root.kiriofClassicDistrictMutation && root.kiriofClassicDistrictMutation.ready !== true)
      )
        return;
      published.add(key);
      publishing = true;
      try {
        record.select.dispatchEvent(
          new CustomEvent('change', { bubbles: true, detail: { value } }),
        );
      } finally {
        publishing = false;
      }
    };
    const apply = (result: { rows: SelectorOption[]; value: string }) => {
      if (manualContexts.has(key)) return;
      const { select, state } = record;
      select.replaceChildren();
      const blank = document.createElement('option');
      blank.value = '';
      blank.text = strings.selectOption || 'Select Option';
      select.append(blank);
      for (const row of result.rows) {
        const option = document.createElement('option');
        option.value = row.value;
        option.text = row.label;
        select.append(option);
      }
      select.value = result.value;
      state.loading = false;
      state.error = false;
      state.status = result.rows.length ? '' : strings.noResults || 'No results found';
      record.signature = '';
      synchronize(record);
      syncLabel(record);
      publish(result.value);
    };
    const cached = recovered.get(key);
    if (cached) {
      // Only repair replacement fields, not every observer/checkout refresh.
      if (
        record.recoveryAttempt !== key ||
        record.select.value !== cached.value ||
        JSON.stringify(
          options(record.select)
            .filter((option) => option.value)
            .map((option) => [option.value, option.label]),
        ) !== JSON.stringify(cached.rows.map((option) => [option.value, option.label]))
      ) {
        record.recoveryAttempt = key;
        apply(cached);
      }
      syncLabel(record);
      publish(cached.value);
      return;
    }
    if (!retry && record.recoveryAttempt === key) return;
    cancel(record);
    record.recoveryAttempt = key;
    record.recoveryFailed = false;
    const generation = record.generation;
    const current = () =>
      active() &&
      record.select.isConnected &&
      generation === record.generation &&
      scope === addressScope(record.select) &&
      !manualContexts.has(key);
    const nativeValue = record.select.value;
    const configured = config[type === 'shipping' ? 'shippingDistrict' : 'billingDistrict'];
    const saved = config.savedDistrictByPostcode?.[postcode];
    const controller = new AbortController();
    record.controller = controller;
    record.state.error = false;
    record.state.loading = true;
    record.state.status = strings.searching || 'Searching…';
    const failed = () => {
      record.recoveryFailed = true;
      record.state.loading = false;
      record.state.error = true;
      record.state.status =
        strings.searchError ||
        strings.lookupError ||
        'Could not search subdistricts. Please try again.';
    };
    record.deadline = setTimeout(() => {
      if (!current()) return;
      cancel(record);
      failed();
    }, 10000);
    const ajax = root.kiriofAjax || {};
    void searchSubdistrict(
      ajax.ajaxurl || config.ajaxUrl || '',
      ajax.nonce || config.nonce || '',
      postcode,
      controller.signal,
    )
      .then((rows) => {
        if (!current()) return;
        const candidates = [nativeValue, configured?.id, saved?.destination_id];
        const matched = candidates
          .map((id) => rows.find((row) => row.value === String(id || '')))
          .find(Boolean);
        const result = { rows, value: matched?.value || (rows.length === 1 ? rows[0].value : '') };
        recovered.set(key, result);
        apply(result);
      })
      .catch(() => {
        if (current()) failed();
      })
      .finally(() => {
        if (generation !== record.generation) return;
        clearTimeout(record.deadline);
        record.controller = undefined;
        record.state.loading = false;
      });
  }
  function search(record: RecordEntry, value: string) {
    if (!district(record.select)) return;
    if (record.recoveryFailed && !value.trim()) {
      recover(record, true);
      return;
    }
    // Closing the dropdown reports a blank term, not a new buyer choice.
    if (!value.trim()) return;
    manualIntent(record);
    cancel(record);
    const term = value.trim();
    const state = record.state;
    state.term = term;
    state.error = false;
    // Lookup results are UI-only until the user explicitly chooses one.
    state.options = options(record.select).filter((option) => option.value === record.select.value);
    if (term.length < 3) {
      state.status = term ? strings.searchMinChars || 'Enter at least 3 characters' : '';
      return;
    }
    const generation = record.generation;
    const scope = addressScope(record.select);
    const current = () =>
      active() &&
      record.select.isConnected &&
      generation === record.generation &&
      scope === addressScope(record.select) &&
      term === state.term;
    const failed = () => {
      state.loading = false;
      state.error = true;
      state.status =
        strings.searchError ||
        strings.lookupError ||
        'Could not search subdistricts. Please try again.';
    };
    state.loading = true;
    state.status = strings.searching || 'Searching…';
    record.debounce = setTimeout(() => {
      if (!current()) return;
      const controller = new AbortController();
      record.controller = controller;
      record.deadline = setTimeout(() => {
        if (current()) {
          cancel(record);
          failed();
        }
      }, 10000);
      const ajax = root.kiriofAjax || {};
      searchSubdistrict(
        ajax.ajaxurl || config.ajaxUrl || '',
        ajax.nonce || config.nonce || '',
        term,
        controller.signal,
      )
        .then((rows) => {
          if (!current()) return;
          const results = rows.filter((row) => row.value !== record.select.value);
          state.options = [
            ...options(record.select).filter((option) => option.value === record.select.value),
            ...results,
          ];
          state.status = results.length ? '' : strings.noResults || 'No results found';
        })
        .catch(() => {
          if (current()) failed();
        })
        .finally(() => {
          if (generation === record.generation) {
            clearTimeout(record.deadline);
            record.controller = undefined;
            state.loading = false;
          }
        });
    }, 250);
  }
  function choose(record: RecordEntry, value: string, activated = false) {
    const select = record.select;
    if (!active() || !select.isConnected || select.disabled) return;
    if (select.value === value && !(activated && (shipping(select) || district(select)))) {
      if (district(select)) {
        manualIntent(record);
        cancel(record);
        rememberChoice(select);
      }
      return;
    }
    const option = record.state.options.find((entry) => entry.value === value);
    if (value && (!option || option.disabled)) {
      synchronize(record);
      return;
    }
    if (!Array.from(select.options).some((entry) => entry.value === value)) {
      const native = document.createElement('option');
      native.value = value;
      native.text = option?.label || strings.selectOption || 'Select Option';
      select.append(native);
    }
    manualIntent(record);
    cancel(record);
    select.value = value;
    record.state.value = value;
    record.state.term = '';
    record.state.status = '';
    record.state.error = false;
    syncLabel(record);
    rememberChoice(select);
    record.signature = '';
    synchronize(record);
    // Exactly one explicit native change: neither bind:value nor refresh emits writes.
    select.dispatchEvent(
      new CustomEvent('change', {
        bubbles: true,
        detail: { value, reviewedShipping: shipping(select) },
      }),
    );
  }
  function init(select: HTMLSelectElement) {
    if (!active() || !eligible(select)) return null;
    const existing = records.get(select);
    if (existing) return existing.state;
    preserve(select);
    destroyWoo(select);
    const label = Array.from(document.querySelectorAll<HTMLLabelElement>('label[for]')).find(
      (item) => item.htmlFor === select.id,
    );
    if (label && !label.id) label.id = `${select.id}-buyer-selector-label`;
    const state = new SelectorState();
    state.labelId = label?.id;
    state.label =
      select.getAttribute('aria-label') ||
      label?.textContent?.trim() ||
      strings.selectOption ||
      'Select Option';
    const wrapper = document.createElement('div');
    wrapper.className = 'kiriof-buyer-selector';
    if (!shipping(select)) {
      wrapper.classList.add('kiriof-classic-address-selector');
      syncClassicFieldStyle(select, wrapper);
    }
    const funnelkitRow =
      select.closest('.wfacp-form-control-wrapper') ||
      (select.closest('.wfacp_main_form, #wfacp_checkout_form, .wfacp_checkout_form')
        ? select.closest('.form-row')
        : null);
    funnelkitRow?.classList.add('kiriof-funnelkit-select-field');
    select.before(wrapper);
    wrapper.append(select);
    const target = document.createElement('div');
    target.className = 'kiriof-buyer-selector-ui';
    wrapper.append(target);
    const record: RecordEntry = {
      select,
      wrapper,
      state,
      component: {} as ReturnType<typeof mount>,
      signature: '',
      scope: addressScope(select),
      generation: 0,
      tabindex: select.getAttribute('tabindex'),
      ariaHidden: select.getAttribute('aria-hidden'),
      change: () => {
        if (publishing) return;
        manualIntent(record);
        cancel(record);
        state.term = '';
        state.status = '';
        state.error = false;
        syncLabel(record);
        rememberChoice(select);
        record.signature = '';
        synchronize(record);
        queueRefresh();
      },
    };
    records.set(select, record);
    synchronize(record);
    select.classList.add('kiriof-buyer-native-select');
    select.setAttribute('tabindex', '-1');
    select.setAttribute('aria-hidden', 'true');
    select.addEventListener('change', record.change, true);
    record.component = mount(BuyerCombobox, {
      target,
      props: {
        state,
        district: district(select),
        shipping: shipping(select),
        logos: config.courierLogos,
        strings,
        onChoose: (value: string, activated?: boolean) => choose(record, value, activated),
        onSearch: (term: string) => search(record, term),
      },
    });
    if (shipping(select)) {
      select.classList.add('kiriof-classic-shipping-method-select--enhanced');
      select
        .closest('.kiriof-classic-shipping-package, td')
        ?.classList.add('kiriof-shipping-methods-ready');
    }
    recover(record);
    return state;
  }
  function destroy(record: RecordEntry) {
    cancel(record);
    record.select.removeEventListener('change', record.change, true);
    void unmount(record.component);
    const connected = record.select.isConnected;
    // Woo may replace the original select with a select or a plain state input inside our wrapper.
    if (record.wrapper.parentNode) {
      for (const node of record.wrapper.querySelectorAll('input, select')) {
        if (node === record.select || (record.select.id && node.id === record.select.id))
          record.wrapper.before(node);
      }
    }
    record.wrapper.remove();
    if (!record.select.closest('.kiriof-buyer-selector'))
      record.select
        .closest('.kiriof-funnelkit-select-field')
        ?.classList.remove('kiriof-funnelkit-select-field');
    record.select.classList.remove(
      'kiriof-buyer-native-select',
      'kiriof-classic-shipping-method-select--enhanced',
    );
    for (const [name, value] of [
      ['tabindex', record.tabindex],
      ['aria-hidden', record.ariaHidden],
    ]) {
      if (value === null) record.select.removeAttribute(name as string);
      else record.select.setAttribute(name as string, value as string);
    }
    if (!connected) record.select.remove();
    records.delete(record.select);
  }
  function refresh() {
    if (stopped) return;
    document
      .querySelectorAll<HTMLFormElement>('form.checkout, form.woocommerce-checkout')
      .forEach((form) => {
        if (
          isFunnelKitCheckout(form) ||
          form.closest('.wfacp_main_form, #wfacp_checkout_form, .wfacp_checkout_form')
        )
          form.classList.add('kiriof-funnelkit-checkout');
      });
    if (checkoutRecovery)
      document
        .querySelectorAll<HTMLFormElement>('form.checkout, form.woocommerce-checkout')
        .forEach((form) => syncDistrictAddress(form, config.indonesiaStates));
    document
      .querySelectorAll<HTMLFormElement>('form.checkout, form.woocommerce-checkout')
      .forEach((form) =>
        syncDistrictRequirement(
          form,
          (root as { wc_address_i18n_params?: { i18n_optional_text?: string } })
            .wc_address_i18n_params?.i18n_optional_text,
          strings.districtMoreOptions,
        ),
      );
    for (const record of records.values()) {
      if (!active() || !record.select.isConnected || !eligible(record.select)) {
        destroy(record);
        continue;
      }
      destroyWoo(record.select);
      if (!shipping(record.select)) syncClassicFieldStyle(record.select, record.wrapper);
      const scope = addressScope(record.select);
      if (scope !== record.scope) {
        cancel(record);
        record.state.term = '';
        record.state.status = '';
        record.state.error = false;
        record.signature = '';
        record.scope = scope;
        record.recoveryAttempt = undefined;
        record.recoveryFailed = false;
      }
      synchronize(record);
      recover(record);
    }
    if (active()) document.querySelectorAll<HTMLSelectElement>('form select').forEach(init);
    document
      .querySelectorAll<HTMLFormElement>('form.kiriof-funnelkit-checkout')
      .forEach(syncFunnelKitLayout);
  }
  function queueRefresh() {
    if (queued || stopped) return;
    queued = true;
    queueMicrotask(() => {
      queued = false;
      refresh();
    });
  }
  function addressChange(event: Event) {
    if (publishing) return;
    const select = event.target;
    // Capture native changes even if Woo has just inserted an unmounted field.
    if (select instanceof HTMLSelectElement && eligible(select)) {
      rememberChoice(select);
      if (district(select)) manualContexts.add(`${choiceKey(select)}:${addressScope(select)}`);
    }
    if (
      (event.target as Element)?.matches?.(
        '#billing_country, #shipping_country, #billing_state, #shipping_state, #billing_postcode, #shipping_postcode, [name="ship_to_different_address"]',
      )
    ) {
      for (const record of records.values()) {
        if (!district(record.select)) continue;
        if (record.scope !== addressScope(record.select)) cancel(record);
        const key = choiceKey(record.select);
        if (key && districtChoices.get(key)?.scope !== addressScope(record.select))
          districtChoices.delete(key);
      }
    }
    queueRefresh();
  }
  function addressInput(event: Event) {
    if ((event.target as Element)?.matches?.('#billing_postcode, #shipping_postcode'))
      addressChange(event);
  }
  function start() {
    if (stopped) return;
    refresh();
    observer = new MutationObserver((mutations) => {
      const relevant = mutations.some((mutation) => {
        const target =
          mutation.target instanceof Element ? mutation.target : mutation.target.parentElement;
        if (['class', 'style', 'hidden'].includes(mutation.attributeName || ''))
          return Boolean(
            target?.matches(
              '[id^="billing_"][id$="_field"], [id^="shipping_"][id$="_field"], input[name^="billing_"], input[name^="shipping_"]',
            ),
          );
        if (target?.closest('select')) return true;
        if (mutation.type !== 'childList') return false;
        return [...mutation.addedNodes, ...mutation.removedNodes].some(
          (node) =>
            node instanceof Element &&
            (node.matches('select, input, form, .wc-block-checkout, .select2-container') ||
              !!node.querySelector('select, input, form, .wc-block-checkout')),
        );
      });
      if (relevant) queueRefresh();
    });
    observer.observe(document.body, {
      childList: true,
      subtree: true,
      attributes: true,
      characterData: true,
      attributeFilter: [
        'disabled',
        'required',
        'selected',
        'value',
        'aria-required',
        'aria-invalid',
        'aria-describedby',
        'class',
        'style',
        'hidden',
        ...metadata,
      ],
    });
    document.addEventListener('change', addressChange, true);
    document.addEventListener('input', addressInput, true);
    document.addEventListener('focusout', queueRefresh);
    document.body.addEventListener('updated_checkout', queueRefresh);
    document.body.addEventListener('kiriof:classic-district-ready', queueRefresh);
    document.body.addEventListener('country_to_state_changed', queueRefresh);
    root.addEventListener('resize', queueRefresh);
    root.addEventListener('load', queueRefresh);
    root
      .jQuery?.(document.body)
      .on(
        'update_checkout.kiriofBuyerSelectors updated_checkout.kiriofBuyerSelectors country_to_state_changed.kiriofBuyerSelectors',
        queueRefresh,
      );
  }
  const bridge: SelectorBridge = {
    active,
    districtPending: () => {
      if (!checkoutRecovery) return false;
      const separate = !!document.querySelector<HTMLInputElement>(
        '[name="ship_to_different_address"]',
      )?.checked;
      for (const record of records.values()) {
        if (choiceKey(record.select) !== (separate ? 'shipping' : 'billing')) continue;
        const key = recoveryKey(record);
        if (manualContexts.has(key)) continue;
        if (
          record.state.loading ||
          record.recoveryFailed ||
          (recovered.get(key)?.value && !published.has(key))
        )
          return true;
      }
      return false;
    },
    refresh,
    initDistrict: (select) => (district(select) ? init(select) : null),
    initShipping: (select) => (shipping(select) ? init(select) : null),
    dispose() {
      if (stopped) return;
      stopped = true;
      observer?.disconnect();
      document.removeEventListener('DOMContentLoaded', start);
      document.removeEventListener('change', addressChange, true);
      document.removeEventListener('input', addressInput, true);
      document.removeEventListener('focusout', queueRefresh);
      document.body.removeEventListener('updated_checkout', queueRefresh);
      document.body.removeEventListener('kiriof:classic-district-ready', queueRefresh);
      document.body.removeEventListener('country_to_state_changed', queueRefresh);
      root.removeEventListener('resize', queueRefresh);
      root.removeEventListener('load', queueRefresh);
      root.jQuery?.(document.body).off('.kiriofBuyerSelectors');
      root.removeEventListener('pagehide', bridge.dispose!);
      records.forEach(destroy);
      document
        .querySelectorAll<HTMLFormElement>('form.kiriof-funnelkit-checkout')
        .forEach(clearFunnelKitLayout);
      if (root.kiriofBuyerSelectors === bridge) delete root.kiriofBuyerSelectors;
      if (root.kiriofClassicChoices === bridge) delete root.kiriofClassicChoices;
    },
  };
  root.kiriofBuyerSelectors = bridge;
  root.kiriofClassicChoices = bridge; // Compatibility for guarded legacy Classic handlers only.
  root.addEventListener('pagehide', bridge.dispose!, { once: true });
  if (document.readyState === 'loading')
    document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
  return bridge;
}
