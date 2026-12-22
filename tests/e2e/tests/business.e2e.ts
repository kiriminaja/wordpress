import { script, classicCss } from '../fixtures/buyer-source';
import { test } from '@e2e-dev/web';
import { expect } from 'e2e';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

declare global {
  interface Window {
    __geoCalls: number;
    __maps: number;
    __checkoutUpdates: number;
    __allowGeo: boolean;
  }
}

const root = fileURLToPath(new URL('../../../', import.meta.url)).replace(/\/$/, '');
const binding = {
  address_1: 'Jalan Magelang 10',
  address_2: 'Unit 2',
  city: 'Sleman',
  state: 'YO',
  postcode: '55581',
  country: 'ID',
};

test('same-form fragment replacement keeps the saved pin and one submit snapshot', async ({ app, browser, screen }) => {
  const fixture = await checkout(app, browser, true);
  try {
    await screen.getByRole('button', 'Current location').tap();
    await expect.poll(() => browser.evaluate(() => !window.kiriofBuyerPin.controller.getState().queue.inFlight && !window.kiriofBuyerPin.controller.getState().queue.pending)).toBe(true);
    const writes = fixture.saves().length;
    await browser.evaluate(() => {
      const form = document.querySelector<HTMLFormElement>('form.checkout')!;
      for (const input of form.querySelectorAll('input')) input.setAttribute('value', input.value);
      form.replaceChildren(...Array.from(form.children, child => child.cloneNode(true)));
    });
    await expect.poll(() => browser.evaluate(() => {
      const form = document.querySelector('form.checkout')!;
      const fields = form.querySelectorAll<HTMLInputElement>('[name="kiriof_buyer_destination_snapshot"]');
      const snapshot = fields[0] ? JSON.parse(fields[0].value) : null;
      const row = form.querySelector('#kiriof_destination_area')?.closest('.form-row');
      return { panels: form.querySelectorAll('.kiriof-classic-pin').length, snapshots: fields.length, version: snapshot?.version, latitude: snapshot?.destination_latitude, district: !!row, next: row?.nextElementSibling?.className ?? null, scope: window.kiriofBuyerPin?.controller.getState().scope ?? null };
    })).toEqual({ panels: 1, snapshots: 1, version: 2, latitude: '-7.7000000', district: true, next: 'kiriof-classic-pin form-row form-row-wide', scope: 'billing' });
    await browser.evaluate(() => { document.querySelector('[name="kiriof_buyer_destination_snapshot"]')!.remove(); });
    await expect.poll(() => browser.evaluate(() => document.querySelectorAll('[name="kiriof_buyer_destination_snapshot"]').length)).toBe(1);
    expect(await browser.evaluate(() => jQuery('form.checkout').triggerHandler('checkout_place_order'))).not.toBe(false);
    expect(fixture.saves()).toHaveLength(writes);
    expect(fixture.unexpected).toEqual([]);
  } finally { await fixture.cleanup(); }
});

test('Classic explicit district survives theme replacement without resaving its acknowledged coordinates', async ({ app, browser, screen }) => {
  const fixture = await checkout(app, browser, true, { success: true, data: [district] }, false, false, true);
  await expect(screen.getByLabel('Delivery location map')).toBeVisible();
  expect(await browser.evaluate(() => window.__geoCalls)).toBe(0);
  await screen.getByRole('button', 'Current location').tap();
  await expect.poll(() => fixture.saves().length).toBeGreaterThan(0);
  await expect.poll(() => browser.evaluate(() => !window.kiriofBuyerPin.controller.getState().queue.pending && !window.kiriofBuyerPin.controller.getState().queue.inFlight)).toBe(true);
  await browser.evaluate(() => {
    const old = document.querySelector<HTMLSelectElement>('#kiriof_destination_area')!;
    const replacement = old.cloneNode(true) as HTMLSelectElement;
    old.replaceWith(replacement);
    jQuery(document.body).trigger('updated_checkout');
  });
  await browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox').tap();
  await browser.locator('.kiriof-buyer-combobox-input').fill('Sleman');
  await expect(screen.getByRole('option', district.text)).toBeVisible();
  const saves = fixture.saves().length;
  await screen.getByRole('option', district.text).tap();
  await expect.poll(() => fixture.districts().length).toBe(1);
  await browser.evaluate(() => {
    const old = document.querySelector<HTMLSelectElement>('#kiriof_destination_area')!;
    const replacement = old.cloneNode(false) as HTMLSelectElement;
    replacement.innerHTML = '<option value="123" selected>Stale server default</option>';
    old.replaceWith(replacement);
    jQuery(document.body).trigger('updated_checkout');
  });
  await expect.poll(() => browser.evaluate(() => ({
    id: document.querySelector<HTMLSelectElement>('#kiriof_destination_area')!.value,
    label: document.querySelector<HTMLInputElement>('#kiriof_destination_area_name')!.value,
    point: window.kiriofBuyerPin.controller.getState().point,
  }))).toEqual({ id: district.id, label: district.text, point: { latitude: '-7.7000000', longitude: '110.3000000' } });
  expect(fixture.saves().length).toBe(saves);
  expect(fixture.districts()[0].body.val).toBe(district.id);
  fixture.releaseDistrict();
  await expect.poll(() => browser.evaluate(() => ({
    error: window.kiriofBuyerPin.controller.getState().queue.error,
    pending: window.kiriofBuyerPin.controller.getState().queue.pending,
    inFlight: window.kiriofBuyerPin.controller.getState().queue.inFlight,
    id: document.querySelector<HTMLSelectElement>('#kiriof_destination_area')!.value,
  }))).toEqual({ error: null, pending: null, inFlight: null, id: district.id });
  const preserved = await browser.evaluate(() => {
    const before = window.kiriofBuyerPin.controller.getState().point;
    const old = document.querySelector<HTMLSelectElement>('#kiriof_destination_area')!;
    const replacement = old.cloneNode(false) as HTMLSelectElement;
    replacement.innerHTML = '<option value="123" selected>Stale refreshed district</option>';
    old.replaceWith(replacement);
    jQuery(document.body).trigger('updated_checkout');
    const after = window.kiriofBuyerPin.controller.getState();
    return { before, after: after.point, district: after.selection?.id };
  });
  expect(preserved.before).not.toBeNull();
  expect(preserved.after).toEqual(preserved.before);
  expect(preserved.district).toBe(district.id);
  expect(fixture.saves()).toHaveLength(saves);
  expect(fixture.unexpected).toEqual([]);
});
const district = { id: '4567', text: 'Sleman, Sleman, DI Yogyakarta, 55581' };

function php(name: string, input: unknown) {
  return JSON.parse(
    execFileSync('php', ['-d', 'error_reporting=24575', root + '/tests/fixtures/' + name, JSON.stringify(input)], {
      encoding: 'utf8',
    }),
  );
}

// Exact minimal WC Booster flex rules, upstream SVN revision 3729938:
// assets/build/css/style.css lines 124–141 and 216–233. No provider rates are fetched.
const boosterCss = `body.wc-booster-checkout-customization .woocommerce-checkout form.woocommerce-checkout .woocommerce-billing-fields__field-wrapper {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  margin: 0 -10px;
}
body.wc-booster-checkout-customization .woocommerce-checkout form.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row {
  flex: 0 0 33.33%;
  position: relative;
  padding-top: 26px;
  margin-bottom: 20px;
}
@media (max-width: 768px) {
  body.wc-booster-checkout-customization .woocommerce-checkout form.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row {
    max-width: 50%;
    flex: 0 0 50%;
  }
}
body.wc-booster-checkout-customization .woocommerce form .shipping_address .woocommerce-shipping-fields__field-wrapper {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  margin: 0;
}
body.wc-booster-checkout-customization .woocommerce form .shipping_address .woocommerce-shipping-fields__field-wrapper .form-row {
  flex: 0 0 33.33%;
  position: relative;
  padding-top: 26px;
  margin-bottom: 20px;
}
@media (max-width: 768px) {
  body.wc-booster-checkout-customization .woocommerce form .shipping_address .woocommerce-shipping-fields__field-wrapper .form-row {
    max-width: 50%;
    flex: 0 0 50%;
  }
}`;
const fixtureRates = [
  { id: 'kiriminaja-instant:1:gosend:instant', label: 'Fixture Instant courier', cost: 20000 },
  { id: 'kiriminaja-official:1:jne:reg', label: 'Fixture Regular courier', cost: 15000 },
];

for (const permissionState of ['denied', 'granted'] as const) {
  test(`Classic empty checkout renders immediately with ${permissionState} GPS permission without saving a pin`, async ({ app, browser, screen }) => {
    const fixture = await checkout(app, browser, true, { success: true, data: [district] }, true, false, false, { emptyAddress: true, billingPostcode: '', shippingPostcode: '', permissionState });
    await expect(screen.getByLabel('Delivery location map')).toBeVisible();
    await expect(browser.locator('.leaflet-control-zoom')).toBeVisible();
    await expect.poll(() => browser.evaluate(() => window.__geoCalls)).toBe(permissionState === 'granted' ? 1 : 0);
    expect(await browser.evaluate(() => ({
      street: (document.querySelector('#billing_address_1') as HTMLInputElement).value,
      postcode: (document.querySelector('#billing_postcode') as HTMLInputElement).value,
      point: window.kiriofBuyerPin.controller.getState().point,
      complete: document.querySelector('.kiriof-classic-pin-state')!.classList.contains('is-complete'),
      snapshot: JSON.parse((document.querySelector('[name="kiriof_buyer_destination_snapshot"]') as HTMLInputElement).value).version,
    }))).toEqual({ street: '', postcode: '', point: null, complete: false, snapshot: 1 });
    expect(fixture.saves()).toHaveLength(0);
    expect(fixture.unexpected).toEqual([]);
  });
}

type RecoverySettings = {
  singleField?: boolean;
  holdCoordinates?: boolean;
  emptyAddress?: boolean;
  permissionState?: 'prompt' | 'denied' | 'granted';
  billingDistrict?: { id: string; name: string };
  shippingDistrict?: { id: string; name: string };
  savedDistrictByPostcode?: Record<string, { destination_id: string; destination_name: string }>;
  billingPostcode?: string;
  shippingPostcode?: string;
  separate?: boolean;
};

test('FunnelKit single District and Zipcode derives removed native fields and renders its shipping pin', async ({ app, browser, screen }) => {
  const row = { id: '31554', text: 'Sari Harjo, Ngaglik, Sleman, DI Yogyakarta, 55581' };
  const fixture = await checkout(app, browser, true, { success: true, data: [row] }, false, false, true, { singleField: true, separate: true });
  try {
    await expect(screen.getByLabel('Delivery location map')).toBeVisible();
    await browser.locator('#kiriof_shipping_destination_area_field .kiriof-buyer-combobox-trigger').tap();
    await browser.locator('.kiriof-buyer-combobox-input').fill('Sari Harjo');
    await screen.getByRole('option', row.text).tap();
    await expect.poll(() => browser.evaluate(() => Object.fromEntries(['city', 'state', 'postcode'].map(key => {
      const field = document.querySelector<HTMLInputElement>('#shipping_' + key)!;
      return [key, { value: field.value, type: field.type, count: document.querySelectorAll('[name="shipping_' + key + '"]').length }];
    })))).toEqual({ city: { value: 'Sleman', type: 'hidden', count: 1 }, state: { value: 'YO', type: 'hidden', count: 1 }, postcode: { value: '55581', type: 'hidden', count: 1 } });
    await expect.poll(() => fixture.districts().length).toBe(1);
    expect(fixture.districts()[0].body.postcode).toBe('55581');
    fixture.releaseDistrict();
    await screen.getByRole('button', 'Current location').tap();
    await expect.poll(() => fixture.saves().length).toBe(1);
    expect(JSON.parse(fixture.saves()[0].body.data).address_scope).toBe('shipping');
    await expect.poll(() => browser.evaluate(() => !window.kiriofBuyerPin.controller.getState().queue.inFlight)).toBe(true);
    await browser.evaluate(() => { jQuery('#shipping_country').val('US').trigger('change'); return true; });
    await expect.poll(() => browser.evaluate(() => document.querySelectorAll('input[data-kiriof-derived-field="shipping"]').length)).toBe(0);
    await expect.poll(() => fixture.saves().length).toBe(2);
    expect(JSON.parse(fixture.saves()[1].body.data).coordinates).toBeNull();
    expect(fixture.unexpected).toEqual([]);
  } finally { await fixture.cleanup(); }
});

test('Classic coordinates save before address or district entry, wait for acknowledgment, and clear on country or scope changes', async ({ app, browser, screen }) => {
  const fixture = await checkout(app, browser, true, { success: true, data: [district] }, false, false, true, {
    emptyAddress: true, billingPostcode: '', shippingPostcode: '', holdCoordinates: true,
  });
  const point = { latitude: '-7.7000000', longitude: '110.3000000' };
  try {
    await expect(screen.getByLabel('Delivery location map')).toBeVisible();
    expect(fixture.saves()).toHaveLength(0);
    await screen.getByRole('button', 'Current location').tap();
    await expect.poll(() => fixture.saves().length).toBe(1);
    expect(JSON.parse(fixture.saves()[0].body.data)).toEqual({
      action: 'save_classic_coordinates', address_scope: 'billing', country: 'ID', coordinates: point,
    });
    expect(fixture.districts()).toHaveLength(0);
    expect(await recoverySelection(browser)).toEqual({
      kiriof_destination_area: { value: '', label: '' },
      kiriof_shipping_destination_area: { value: '', label: '' },
    });
    await screen.getByRole('button', 'Place order').tap();
    await expect(browser.locator('#outcome')).toContainText('blocked');
    fixture.releaseCoordinates();
    await expect.poll(() => browser.evaluate(() => {
      const queue = window.kiriofBuyerPin.controller.getState().queue;
      return !queue.pending && !queue.inFlight && !queue.error;
    })).toBe(true);
    await screen.getByRole('button', 'Place order').tap();
    await expect(browser.locator('#outcome')).toContainText('allowed');
    expect(await browser.evaluate(() => (document.querySelector('#billing_address_1') as HTMLInputElement).value)).toBe('');

    await screen.getByLabel('Ship to a different address?').tap();
    await expect.poll(() => fixture.saves().length).toBe(2);
    expect(JSON.parse(fixture.saves()[1].body.data)).toEqual({
      action: 'save_classic_coordinates', address_scope: 'shipping', country: 'ID', coordinates: null,
    });
    fixture.releaseCoordinates();
    await expect.poll(() => browser.evaluate(() => !window.kiriofBuyerPin.controller.getState().queue.inFlight)).toBe(true);
    expect(await browser.evaluate(() => window.kiriofBuyerPin.controller.getState().point)).toBeNull();
    await screen.getByRole('button', 'Current location').tap();
    await expect.poll(() => fixture.saves().length).toBe(3);
    fixture.releaseCoordinates();
    await expect.poll(() => browser.evaluate(() => !window.kiriofBuyerPin.controller.getState().queue.inFlight)).toBe(true);
    await browser.evaluate(() => {
      jQuery('#shipping_country').val('US').trigger('change');
      return true;
    });
    await expect.poll(() => fixture.saves().length).toBe(4);
    expect(JSON.parse(fixture.saves()[3].body.data)).toEqual({
      action: 'save_classic_coordinates', address_scope: 'shipping', country: 'US', coordinates: null,
    });
    fixture.releaseCoordinates();
    await expect.poll(() => browser.evaluate(() => !window.kiriofBuyerPin.controller.getState().queue.inFlight)).toBe(true);
    expect(await browser.evaluate(() => window.kiriofBuyerPin.controller.getState().point)).toBeNull();
    expect(fixture.districts()).toHaveLength(0);
    await browser.evaluate(() => {
      const rate = document.querySelector<HTMLInputElement>('input.shipping_method')!;
      rate.value = 'kiriminaja-official:1:jne:reg';
      jQuery(rate).trigger('change');
      return true;
    });
    await screen.getByRole('button', 'Place order').tap();
    await expect(browser.locator('#outcome')).toContainText('allowed');
    expect(fixture.saves()).toHaveLength(4);
    expect(fixture.unexpected).toEqual([]);
  } finally { await fixture.cleanup(); }
});

function html(enabled: boolean, geometry = false, shipping: false | 'enhanced' | 'native' | 'no-select2' = false, districtWrites = false, recovery?: RecoverySettings) {
  const src = script;
  const dependency = (file: string) =>
    readFileSync(new URL('../node_modules/' + file, import.meta.url), 'utf8');
  const addressFields = (scope: string) =>
    Object.entries(binding)
      .map(
        ([key, value], index) => `
		<p class="form-row form-row-wide" id="${scope}_${key}_field" data-priority="${70 + index * 10}">
			<label for="${scope}_${key}">${scope} ${key}</label>
			${key === 'country' ? `<select class="country_to_state country_select" id="${scope}_${key}" name="${scope}_${key}"><option value="ID" selected>Indonesia</option><option value="US">United States</option><option value="GB">United Kingdom</option><option value="AQ">Antarctica</option></select>` : key === 'state' ? `<select class="state_select" required aria-required="true" id="${scope}_${key}" name="${scope}_${key}"><option value="">Select a state</option><option value="YO" selected>DI Yogyakarta</option><option value="JT">Jawa Tengah</option></select>` : `<input id="${scope}_${key}" name="${scope}_${key}" value="${key === 'postcode' ? recovery?.[`${scope}Postcode` as 'billingPostcode' | 'shippingPostcode'] ?? value : value}">`}
		</p>`,
      )
      .join('');
  const districtFields = (scope: string) => {
    const id = scope === 'billing' ? 'kiriof_destination_area' : 'kiriof_shipping_destination_area';
    const saved = recovery?.[scope === 'billing' ? 'billingDistrict' : 'shippingDistrict'];
    const options = recovery
      ? `<option value="" selected></option>${saved ? `<option value="${saved.id}">${saved.name}</option>` : ''}`
      : '<option value=""></option><option value="123" selected>Fixture district</option>';
    return `<p class="form-row form-row-wide" id="${id}_field" data-priority="60">
			<label for="${id}">${scope === 'billing' ? 'Subdistrict' : 'Shipping subdistrict'}</label>
			<select id="${id}" name="${id}">${options}</select>
			<input type="hidden" id="${id}_name" name="${id}_name" value="${recovery ? '' : 'Fixture district'}">
		</p>`;
  };
  const scripts = [
    ...(geometry ? [readFileSync(root + '/assets/lib/leaflet/leaflet.js', 'utf8')] : []),
    dependency('jquery/dist/jquery.min.js'),
    dependency('select2/dist/js/select2.full.min.js'),
    `jQuery.fn.selectWoo = jQuery.fn.select2;
    window.wc_country_select_params = { countries: JSON.stringify({ ID: { YO: 'DI Yogyakarta', JT: 'Jawa Tengah' }, US: { CA: 'California', NY: 'New York' }, AQ: {} }), i18n_select_state_text: 'Select a state', i18n_searching: 'Searching…', i18n_no_matches: 'No matches found' };`,
    readFileSync(new URL('../fixtures/country-select.js', import.meta.url), 'utf8'),
    `window.__geoCalls = 0; window.__maps = 0; window.__checkoutUpdates = 0; window.__allowGeo = true;
    ${recovery?.singleField ? `document.querySelector('form.checkout').insertAdjacentHTML('afterbegin','<input type="hidden" name="_wfacp_post_id" value="1248"><input type="hidden" name="wfacp_billing_same_as_shipping" value="0">');for(const scope of ['billing','shipping'])for(const key of ['city','state','postcode'])document.getElementById(scope+'_'+key+'_field').remove();` : ''}
    Object.defineProperty(navigator,'permissions',{configurable:true,value:{query:async()=>({state:${JSON.stringify(recovery?.permissionState || 'prompt')}})}});
    ${recovery?.emptyAddress ? `for(const scope of ['billing','shipping'])for(const field of ['address_1','address_2','city','postcode'])document.getElementById(scope+'_'+field).value='';` : ''}
		window.kiriofClassicCheckoutConfig = ${JSON.stringify({
      enabled,
      ownsDistrict: false,
      needsShipping: true,
      ajaxUrl: '/admin-ajax.php',
      nonce: 'fixture-pin-nonce',
      indonesiaStates: { YO: 'Daerah Istimewa Yogyakarta', JT: 'Jawa Tengah' },
      map: {
        enabled: true,
        tiles: 'https://tiles.fixture.test/{z}/{x}/{y}.png',
        attribution: 'Fixture tiles',
        coverage: { origin: { latitude: -7.7, longitude: 110.3 }, radiusMeters: 40000 },
      },
    })};
		window.kiriofBillingAddressConfig = {
			indonesiaStates: { YO: 'Daerah Istimewa Yogyakarta', JT: 'Jawa Tengah' },
			...${JSON.stringify(recovery ? { isCheckout: '1', ...recovery } : {})},
			isCart: false, fieldKey: 'kiriof_destination_area',
			ajaxUrl: '/admin-ajax.php', nonce: 'fixture-search-nonce',
			courierLogos: { jne: '/assets/buyer/img/couriers/jne.png', gosend: '/assets/buyer/img/couriers/gosend.png', lion: '/assets/buyer/img/couriers/lion.png' },
			i18n: { selectOption: 'Select Option'${recovery ? ", searchError: 'Gagal mencari kecamatan. Silakan coba lagi.', retry: 'Coba lagi'" : ''} }
		};
		// Only the production district module is bootstrapped, not the legacy
		// entry/ready hooks (which also initialize shipping/payment side effects).
		window.kiriofIsBlockCheckoutContext = function() { return false; };
		Object.defineProperty(navigator, 'geolocation', { value: {
			getCurrentPosition(ok) {
				window.__geoCalls++;
				if (window.__allowGeo) ok({ coords: { latitude: -7.7, longitude: 110.3 } });
			}
		} });
		${
      geometry
        ? `const nativeMap = L.map; L.map = function(...args) { window.__maps++; return nativeMap.apply(this, args); };`
        : `window.L = {
			map() {
				window.__maps++;
				const map = {
					setView() { return map; }, on() { return map; }, invalidateSize() {},
					getCenter() { return { lat: -7.7, lng: 110.3 }; }, remove() {}
				};
				return map;
			},
			tileLayer() { return { addTo() { return this; }, on() {} }; }
		};`
    }
		jQuery(document.body).on('update_checkout', () => {
			window.__checkoutUpdates++;
			setTimeout(() => jQuery(document.body).trigger('updated_checkout'), 0);
		});`,
    src('checkout/state.js'),
    src('checkout/classic-district.js'),
    src('kiriof-checkout-session.js'),
    ...(shipping === 'native' ? [] : [src('checkout/choices-controls.js')]),
    'getSearchAreaKelurahan();',

    src('kiriof-classic-checkout.js'),
    ...(districtWrites ? [
      `jQuery.fn.block = jQuery.fn.unblock = function() { return this; };
      kiriofGetClassicInsuranceValue = function() { return 0; };
      kiriofCodInsurance = function() {};
      changeDistrict();`,
    ] : []),
    ...(shipping ? [
      src('checkout/shipping-payment.js'),
      `// Woo's delegated native shipping change boundary; never run COD/network ready hooks.
      window.__shippingUpdates = [];
      kiriofCodInsurance = function() { throw new Error('Unexpected COD fixture call'); };
      // Test-only rates above render via the real PHP template; they are not provider quotes.
      jQuery(document.body).on('change.fixtureWoo', 'input.shipping_method', function() {
        window.__shippingUpdates.push({ id: this.value, name: this.name, checked: this.checked });
        jQuery(document.body).trigger('update_checkout', { update_shipping_method: true });
      });
      ${shipping === 'native' || shipping === 'no-select2' ? 'jQuery.fn.select2 = undefined; jQuery.fn.selectWoo = undefined;' : ''}
      kiriofScheduleClassicShippingMethodSelectInit();`,
    ] : []),
    `document.getElementById('submit').onclick = () => {
			document.getElementById('outcome').textContent =
				jQuery('form.checkout').triggerHandler('checkout_place_order') === false ? 'blocked' : 'allowed';
		};`,
  ];
  return `<!DOCTYPE html><html><head>
		<style>${dependency('select2/dist/css/select2.min.css')}
			${classicCss()}
      ${readFileSync(root + '/assets/buyer/css/kiriof-classic-choices.css', 'utf8')}
      body { font-family: sans-serif; } form { max-width: 600px; margin: 24px; }
      .woocommerce form.checkout input { font: 700 21px Georgia; padding: 25px; border: 5px solid purple; background: pink; }
			.form-row { margin: 12px 0; } label { display: block; }
			.kiriof-classic-map { height: 100px; } [hidden] { display: none !important; }
		</style>
    ${
      geometry
        ? `<style>${readFileSync(root + '/assets/lib/leaflet/leaflet.css', 'utf8')}</style>
    <style>${readFileSync(root + '/assets/buyer/css/kiriof-classic-checkout.css', 'utf8')}</style>
    <style>
      /* Adverse Woo/theme rules deliberately follow the plugin styles. */
      .woocommerce button.button { min-width: 125px; width: 145px; height: 50px;
        padding: 15px 24px; background: #00a632; color: white; font-size: 14px; }
      .woocommerce form.checkout .form-row { float: left; width: 48%; overflow: hidden; }
      ${boosterCss}
      .woocommerce a { text-decoration: underline; }
      body { margin: 0; } form.checkout { margin: 24px; width: calc(100% - 48px); }
    </style>`
        : ''
    }
    ${shipping ? `<style>${readFileSync(root + '/assets/buyer/css/kj-wp-style.css', 'utf8')}</style>` : ''}
    </head><body class="woocommerce${geometry ? ' wc-booster-checkout-customization' : ''}"><main class="woocommerce-checkout"><form class="checkout woocommerce-checkout">
		<div class="woocommerce-billing-fields">
			<h3>Billing details</h3>
			<div class="woocommerce-billing-fields__field-wrapper">
				<p class="form-row form-row-wide" id="billing_email_field" data-priority="110">
					<label for="billing_email">Email address</label>
					<input type="email" id="billing_email" name="billing_email" value="buyer@example.test">
				</p>
				${districtFields('billing')}${addressFields('billing')}
			</div>
		</div>
		<div class="woocommerce-shipping-fields">
			<h3><label for="ship-to-different-address-checkbox">Ship to a different address?</label></h3>
			<input id="ship-to-different-address-checkbox" type="checkbox" name="ship_to_different_address"${recovery?.separate ? ' checked' : ''}>
			<div class="shipping_address"${recovery?.separate ? '' : ' hidden'}>
				<div class="woocommerce-shipping-fields__field-wrapper">
					${districtFields('shipping')}${addressFields('shipping')}
				</div>
			</div>
		</div>
        ${shipping ? `<div id="order_review"><table class="shop_table woocommerce-checkout-review-order-table"><tbody>${php('classic-shipping-presentation-runtime.php', { rates: fixtureRates, chosen: fixtureRates[0].id }).html}</tbody></table></div>` : '<input class="shipping_method" name="shipping_method[0]" type="radio" value="kiriminaja-instant:1:gosend:instant" checked>'}
		<button type="button" id="submit">Place order</button>
		<output id="outcome" role="status"></output>
	</form></main><script>${scripts.join('\n').replaceAll('</script', '<\\/script')}</script>
	<script>jQuery('#ship-to-different-address-checkbox').on('change', function() {
		document.querySelector('.shipping_address').hidden = !this.checked;
	});</script></body></html>`;
}

// Every request, including unexpected third-party URLs, is intercepted. Never
// fall through to a server, WordPress installation, tile provider or live API.
async function checkout(
  app: any,
  browser: any,
  enabled: boolean,
  searchResponse: unknown = { success: true, data: [district] },
  geometry = false,
  shipping: false | 'enhanced' | 'native' | 'no-select2' = false,
  districtWrites = false,
  recovery?: RecoverySettings,
) {
  // Surface missing built assets or PHP fixture errors directly, rather than
  // throwing inside a route callback and reporting an aborted navigation.
  const documentHtml = html(enabled, geometry, shipping, districtWrites, recovery);
  const requests: { url: string; method: string; body: Record<string, string> }[] = [];
  const unexpected: string[] = [];
  const events: string[] = [];
  const districtReleases = new Set<() => void>();
  const coordinateReleases = new Set<() => void>();
  let closing = false;
  await browser.route('**/*', async (route: any) => {
    const url = new URL(route.request.url);
    if (
      url.origin === 'https://fixture.test' &&
      url.pathname === '/checkout' &&
      route.request.method === 'GET'
    ) {
      await route.fulfill({ contentType: 'text/html', body: documentHtml });
      return;
    }
    if (url.origin === 'https://fixture.test' && /^\/assets\/buyer\/img\/couriers\/(jne|gosend|lion)\.png$/.test(url.pathname)) {
      await route.fulfill({ contentType: 'image/png', path: root + url.pathname });
      return;
    }
    if (geometry && url.origin === 'https://tiles.fixture.test' && route.request.method === 'GET') {
      await route.fulfill({
        contentType: 'image/svg+xml',
        body: '<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"><rect width="256" height="256" fill="#edf2ee"/><path d="M0 128H256M128 0V256" stroke="#cbd5ce"/></svg>',
      });
      return;
    }
    if (
      url.origin === 'https://fixture.test' &&
      url.pathname === '/admin-ajax.php' &&
      route.request.method === 'POST'
    ) {
      const body = Object.fromEntries(new URLSearchParams(route.request.postData));
      requests.push({ url: route.request.url, method: route.request.method, body });
      if (districtWrites && body.action === 'kiriof_get_destination_area') {
        events.push('district-save');
        if (!closing) await new Promise<void>(resolve => { districtReleases.add(resolve); });
        events.push('district-ack');
        await route.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data: { code: 200 } }) });
        return;
      }
      if (
        body.action === 'kiriminaja_subdistrict_search' ||
        body.action === 'kiriof-session-save'
      ) {
        if (body.action === 'kiriof-session-save') {
          const pin = JSON.parse(body.data);
          expect(Object.keys(pin).sort()).toEqual(['action', 'address_scope', 'coordinates', 'country']);
          expect(pin.action).toBe('save_classic_coordinates');
          events.push('pin-save');
          if (recovery?.holdCoordinates && !closing) await new Promise<void>(resolve => { coordinateReleases.add(resolve); });
        }
        await route.fulfill({
          contentType: 'application/json',
          body: JSON.stringify(
            body.action === 'kiriminaja_subdistrict_search' ? (typeof searchResponse === 'function' ? await searchResponse(body) : searchResponse) : { success: true, data: { coordinates_saved: true } },
          ),
        });
        return;
      }
    }
    unexpected.push(route.request.url);
    await route.fulfill({ status: 404, body: 'Unexpected fixture request' });
  });
  await app.open('/checkout');
  return {
    requests,
    unexpected,
    searches: () =>
      requests.filter((request) => request.body.action === 'kiriminaja_subdistrict_search'),
    saves: () => requests.filter((request) => request.body.action === 'kiriof-session-save'),
    districts: () => requests.filter((request) => request.body.action === 'kiriof_get_destination_area'),
    events,
    releaseCoordinates: () => {
      coordinateReleases.forEach(release => release());
      coordinateReleases.clear();
    },
    releaseDistrict: () => {
      districtReleases.forEach(release => release());
      districtReleases.clear();
    },
    cleanup: async () => {
      closing = true;
      districtReleases.forEach(release => release());
      districtReleases.clear();
      coordinateReleases.forEach(release => release());
      coordinateReleases.clear();
      await browser.evaluate(() => {
        window.kiriofBuyerSelectors?.dispose?.();
        window.kiriofBuyerPin?.dispose();
      });
    },
  };
}

// Recovery starts from genuinely blank native fields, not a selected saved
// option. Only the authoritative postcode response may select/canonicalize it.
async function recoverySelection(browser: any) {
  return browser.evaluate(() => Object.fromEntries(
    ['kiriof_destination_area', 'kiriof_shipping_destination_area'].map(id => [id, {
      value: document.querySelector<HTMLSelectElement>('#' + id)!.value,
      label: document.querySelector<HTMLInputElement>('#' + id + '_name')!.value,
    }]),
  ));
}

async function acknowledgeRecovery(fixture: Awaited<ReturnType<typeof checkout>>, browser: any, id: string, scope: string) {
  await expect.poll(() => fixture.districts().length).toBe(1);
  expect(fixture.districts()[0].body.val).toBe(id);
  expect(fixture.districts()[0].body.different_address).toBe(scope === 'shipping' ? '1' : '0');
  // District recovery must not invent a coordinate selection or null save.
  expect(fixture.saves()).toHaveLength(0);
  expect(await browser.evaluate(() => window.__checkoutUpdates)).toBe(0);
  fixture.releaseDistrict();
  await expect.poll(() => browser.evaluate(() => ({
    pending: window.kiriofBuyerPin.controller.getState().queue.pending,
    inFlight: window.kiriofBuyerPin.controller.getState().queue.inFlight,
    error: window.kiriofBuyerPin.controller.getState().queue.error,
    updates: window.__checkoutUpdates,
  }))).toEqual({ pending: null, inFlight: null, error: null, updates: 1 });
  expect(fixture.saves()).toHaveLength(0);
  expect(fixture.events).toEqual(['district-save', 'district-ack']);
  expect(fixture.unexpected).toEqual([]);
}

const otherDistrict = { id: '8910', text: 'Mlati, Sleman, DI Yogyakarta, 55284' };

test('Classic autofill recovers a saved config ID from postcode rows without saving unselected coordinates', async ({ app, browser }) => {
  const fixture = await checkout(app, browser, true, { success: true, data: [otherDistrict, district] }, false, false, true, {
    billingDistrict: { id: district.id, name: 'Outdated saved billing label' },
    shippingPostcode: '',
  });
  try {
    await expect.poll(() => recoverySelection(browser)).toEqual({
      kiriof_destination_area: { value: district.id, label: district.text },
      kiriof_shipping_destination_area: { value: '', label: '' },
    });
    expect(fixture.searches().map(request => request.body.term)).toEqual(['55581']);
    expect(fixture.districts()[0].body.text).toBe(district.text);
    await acknowledgeRecovery(fixture, browser, district.id, 'billing');
    // Repeated Woo refreshes must not publish the recovered district again.
    await browser.evaluate(() => { jQuery(document.body).trigger('updated_checkout'); return true; });
    await expect.poll(() => recoverySelection(browser)).toEqual({
      kiriof_destination_area: { value: district.id, label: district.text },
      kiriof_shipping_destination_area: { value: '', label: '' },
    });
    expect(fixture.districts()).toHaveLength(1);
    expect(fixture.saves()).toHaveLength(0);
  } finally { await fixture.cleanup(); }
});

test('Classic autofill recovers distinct billing and saved-postcode shipping fields but writes only the active shipping scope', async ({ app, browser }) => {
  const fixture = await checkout(app, browser, true, (body: Record<string, string>) => ({
    success: true, data: body.term === '55284' ? [district, otherDistrict] : [otherDistrict, district],
  }), false, false, true, {
    billingDistrict: { id: district.id, name: 'Old billing label' },
    savedDistrictByPostcode: { '55284': { destination_id: otherDistrict.id, destination_name: 'Old shipping label' } },
    shippingPostcode: '55284', separate: true,
  });
  try {
    await expect.poll(() => recoverySelection(browser)).toEqual({
      kiriof_destination_area: { value: district.id, label: district.text },
      kiriof_shipping_destination_area: { value: otherDistrict.id, label: otherDistrict.text },
    });
    expect(fixture.searches().map(request => request.body.term).sort()).toEqual(['55284', '55581']);
    expect(fixture.districts()[0].body.text).toBe(otherDistrict.text);
    expect(fixture.districts()[0].body.postcode).toBe('55284');
    await acknowledgeRecovery(fixture, browser, otherDistrict.id, 'shipping');
  } finally { await fixture.cleanup(); }
});

test('Classic autofill leaves ambiguous postcode rows unselected rather than choosing the first result', async ({ app, browser, screen }) => {
  const fixture = await checkout(app, browser, true, { success: true, data: [district, otherDistrict] }, false, false, true, {
    billingDistrict: { id: '99999', name: 'Saved district absent from authoritative rows' }, shippingPostcode: '',
  });
  try {
    await browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox-trigger').tap();
    await expect(screen.getByRole('option', district.text)).toBeVisible();
    await expect(screen.getByRole('option', otherDistrict.text)).toBeVisible();
    expect(await recoverySelection(browser)).toEqual({
      kiriof_destination_area: { value: '', label: '' },
      kiriof_shipping_destination_area: { value: '', label: '' },
    });
    expect(fixture.districts()).toHaveLength(0);
    expect(fixture.saves()).toHaveLength(0);
    expect(fixture.unexpected).toEqual([]);
  } finally { await fixture.cleanup(); }
});

test('Classic autofill exposes a localized read failure and Retry recovers through the real district writer', async ({ app, browser, screen }) => {
  let reads = 0;
  const fixture = await checkout(app, browser, true, () => ++reads === 1
    ? { success: false, data: { message: 'Lookup unavailable' } }
    : { success: true, data: [district] }, false, false, true, { shippingPostcode: '' });
  try {
    await expect(browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox-status')).toContainText('Gagal mencari kecamatan. Silakan coba lagi.');
    expect(fixture.districts()).toHaveLength(0);
    expect(fixture.saves()).toHaveLength(0);
    await browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox-trigger').tap();
    await expect(screen.getByRole('button', 'Coba lagi')).toBeVisible();
    await screen.getByRole('button', 'Coba lagi').tap();
    await expect.poll(() => recoverySelection(browser)).toEqual({
      kiriof_destination_area: { value: district.id, label: district.text },
      kiriof_shipping_destination_area: { value: '', label: '' },
    });
    expect(fixture.searches().map(request => request.body.term)).toEqual(['55581', '55581']);
    await acknowledgeRecovery(fixture, browser, district.id, 'billing');
  } finally { await fixture.cleanup(); }
});

test('Classic autofill continues when the buyer closes an untouched dropdown during lookup', async ({ app, browser }) => {
  let releaseRead!: () => void;
  const heldRead = new Promise<void>(resolve => { releaseRead = resolve; });
  const fixture = await checkout(app, browser, true, async () => {
    await heldRead;
    return { success: true, data: [district] };
  }, false, false, true, { shippingPostcode: '' });
  try {
    await expect.poll(() => fixture.searches().length).toBe(1);
    await browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox-trigger').tap();
    await browser.keyboard.press('Escape');
    releaseRead();
    await expect.poll(() => recoverySelection(browser)).toEqual({
      kiriof_destination_area: { value: district.id, label: district.text },
      kiriof_shipping_destination_area: { value: '', label: '' },
    });
    await acknowledgeRecovery(fixture, browser, district.id, 'billing');
    expect(fixture.searches()).toHaveLength(1);
  } finally {
    releaseRead();
    await fixture.cleanup();
  }
});

test('Classic autofill ignores a slow postcode response after the buyer manually chooses another district', async ({ app, browser, screen }) => {
  let releaseRead!: () => void;
  const heldRead = new Promise<void>(resolve => { releaseRead = resolve; });
  const fixture = await checkout(app, browser, true, async (body: Record<string, string>) => {
    if (body.term === '55581') {
      await heldRead;
      return { success: true, data: [district] };
    }
    return { success: true, data: [otherDistrict] };
  }, false, false, true, {
    billingDistrict: { id: district.id, name: 'Saved district' }, shippingPostcode: '',
  });
  try {
    await expect.poll(() => fixture.searches().length).toBe(1);
    await browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox-trigger').tap();
    await browser.locator('.kiriof-buyer-combobox-input').fill('Mlati');
    await expect(screen.getByRole('option', otherDistrict.text)).toBeVisible();
    await screen.getByRole('option', otherDistrict.text).tap();
    await expect.poll(() => fixture.districts().length).toBe(1);
    releaseRead();
    await acknowledgeRecovery(fixture, browser, otherDistrict.id, 'billing');
    await expect.poll(() => recoverySelection(browser)).toEqual({
      kiriof_destination_area: { value: otherDistrict.id, label: otherDistrict.text },
      kiriof_shipping_destination_area: { value: '', label: '' },
    });
    expect(fixture.districts()).toHaveLength(1);
    expect(fixture.searches().map(request => request.body.term)).toEqual(['55581', 'Mlati']);
  } finally {
    releaseRead();
    await fixture.cleanup();
  }
});

async function placement(browser: any) {
  return browser.evaluate(() => {
    const panel = document.querySelector('.kiriof-classic-pin');
    const shipping = (
      document.querySelector('#ship-to-different-address-checkbox') as HTMLInputElement
    ).checked;
    const row = document.querySelector(
      shipping ? '#kiriof_shipping_destination_area_field' : '#kiriof_destination_area_field',
    );
    const billing = document.querySelector('.woocommerce-billing-fields');
    const contact = document.querySelector('.kiriof-classic-contact');
    const email = document.querySelector('#billing_email') as HTMLInputElement;
    return {
      underDistrict: row.nextElementSibling === panel,
      priority: panel.getAttribute('data-priority'),
      panels: document.querySelectorAll('.kiriof-classic-pin').length,
      contacts: document.querySelectorAll('.kiriof-classic-contact').length,
      contactFirst: billing.firstElementChild === contact,
      billingHeading: contact.nextElementSibling.textContent,
      emailInContact: contact.contains(email),
      emailValue: email.value,
      emailName: email.name,
    };
  });
}

const expectedPlacement = {
  underDistrict: true,
  priority: '60.5',
  panels: 1,
  contacts: 1,
  contactFirst: true,
  billingHeading: 'Billing details',
  emailInContact: true,
  emailValue: 'buyer@example.test',
  emailName: 'billing_email',
};

test('seller-disabled Instant does not alter Classic district or ask for location', async ({
  app,
  browser,
  screen,
}) => {
  const fixture = await checkout(app, browser, false);
  await expect(browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox')).toBeVisible();
  await expect(screen.getByLabel('Email address')).toHaveValue('buyer@example.test');
  expect(
    await browser.evaluate(() => ({
      geo: window.__geoCalls,
      maps: window.__maps,
      pin: document.querySelectorAll('.kiriof-classic-pin').length,
      contact: document.querySelectorAll('.kiriof-classic-contact').length,
      district: (document.querySelector('#kiriof_destination_area') as HTMLSelectElement).value,
      emailInNativeWrapper: document
        .querySelector('.woocommerce-billing-fields__field-wrapper')
        .contains(document.querySelector('#billing_email')),
    })),
  ).toEqual({ geo: 0, maps: 0, pin: 0, contact: 0, district: '123', emailInNativeWrapper: true });
  expect(fixture.requests).toHaveLength(0);
  expect(fixture.unexpected).toEqual([]);
});

test('Classic pin saves only coordinates context and preserves its point after a street edit', async ({
  app,
  browser,
  screen,
}) => {
  const fixture = await checkout(app, browser, true);
  await expect(screen.getByLabel('Delivery location map')).toBeVisible();
  await expect(browser.locator('.kiriof-classic-pin-state')).toContainText('Need Pin Location');
  expect(await browser.evaluate(() => window.__geoCalls)).toBe(0);
  expect(await browser.evaluate(() => window.kiriofBuyerPin.controller.getState().point)).toBeNull();
  await screen.getByRole('button', 'Current location').tap();
  await expect
    .poll(() =>
      browser.evaluate(() =>
        document.querySelector('.kiriof-classic-pin-state').classList.contains('is-complete'),
      ),
    )
    .toBe(true);
  await expect(browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox')).toBeVisible();

  const request = fixture.saves().at(-1);
  expect(request.body.action).toBe('kiriof-session-save');
  expect(request.body.nonce).toBe('fixture-pin-nonce');
  const data = JSON.parse(request.body.data);
  expect(data.action).toBe('save_classic_coordinates');
  expect(data.address_scope).toBe('billing');
  expect(data.country).toBe('ID');
  expect(data.coordinates).toEqual({ latitude: '-7.7000000', longitude: '110.3000000' });
  expect(Object.keys(data).sort()).toEqual([
    'action',
    'address_scope',
    'coordinates',
    'country',
  ]);

  await screen.getByRole('button', 'Place order').tap();
  await expect(browser.locator('#outcome')).toContainText('allowed');
  const saves = fixture.saves().length;
  await browser.evaluate(() => {
    window.__allowGeo = false;
    return true;
  });
  await screen.getByLabel('billing address_1').fill('Jalan Kaliurang 20');
  await screen.getByRole('button', 'Place order').tap();
  await expect(browser.locator('#outcome')).toContainText('allowed');
  await expect(browser.locator('.kiriof-classic-pin-state')).toContainText('Pin Location');
  expect(await browser.evaluate(() => window.kiriofBuyerPin.controller.getState().point)).toEqual(data.coordinates);
  expect(fixture.saves()).toHaveLength(saves);
  expect(fixture.searches()).toHaveLength(0);
  expect(fixture.unexpected).toEqual([]);
});

test('Classic placement survives separate shipping toggles and Woo native row reordering without an observer loop', async ({
  app,
  browser,
  screen,
}) => {
  const fixture = await checkout(app, browser, true);
  await expect(screen.getByRole('heading', 'Contact Information')).toBeVisible();
  await expect.poll(() => placement(browser)).toEqual(expectedPlacement);
  const locate = screen.getByRole('button', 'Current location');
  await expect(locate).toBeVisible();
  expect(
    await browser.evaluate(() => ({
      text: document.querySelector('.kiriof-classic-map-locate').textContent,
      svg: document.querySelectorAll('.kiriof-classic-map-locate svg').length,
      badgeInViewport: !!document.querySelector(
        '.kiriof-classic-map-viewport > .kiriof-classic-map-indicator > .kiriof-classic-pin-state[role="status"]',
      ),
      pinHeading: document.querySelectorAll('.kiriof-classic-pin h3').length,
    })),
  ).toEqual({ text: '', svg: 1, badgeInViewport: true, pinHeading: 0 });
  expect(await browser.evaluate(() => window.__geoCalls)).toBe(0);
  await locate.tap();
  await expect
    .poll(() =>
      browser.evaluate(() =>
        document.querySelector('.kiriof-classic-pin-state').classList.contains('is-complete'),
      ),
    )
    .toBe(true);
  const geoBefore = await browser.evaluate(() => window.__geoCalls);
  await locate.tap();
  await expect.poll(() => browser.evaluate(() => window.__geoCalls)).toBeGreaterThan(geoBefore);
  await screen.getByLabel('Email address').fill('edited@example.test');
  const editedPlacement = { ...expectedPlacement, emailValue: 'edited@example.test' };

  for (const separate of [true, false, true, false]) {
    await screen.getByLabel('Ship to a different address?').tap();
    await expect
      .poll(() =>
        browser.evaluate(
          () =>
            (document.querySelector('#ship-to-different-address-checkbox') as HTMLInputElement)
              .checked,
        ),
      )
      .toBe(separate);
    await expect.poll(() => placement(browser)).toEqual(editedPlacement);
    // Woo's country/locale sorter operates on data-priority and may put the
    // pin elsewhere; themes can also return the email to its native wrapper.
    await browser.evaluate(() => {
      const panel = document.querySelector('.kiriof-classic-pin');
      const wrapper = panel.parentElement;
      const rows = Array.from(wrapper.children).filter((row) => row.classList.contains('form-row'));
      rows.sort(
        (a, b) => Number(b.getAttribute('data-priority')) - Number(a.getAttribute('data-priority')),
      );
      rows.forEach((row) => wrapper.append(row));
      document
        .querySelector('.woocommerce-billing-fields__field-wrapper')
        .append(document.querySelector('#billing_email_field'));
      return true;
    });
    await expect.poll(() => placement(browser)).toEqual(editedPlacement);
  }

  // Observe an idle window after the repair. A self-triggering childList loop
  // would starve this timer (and fail the Chromium test timeout).
  const idle = await browser.evaluate(async () => {
    let mutations = 0;
    const observer = new MutationObserver((records) => {
      mutations += records.length;
    });
    observer.observe(document.querySelector('form.checkout'), { childList: true, subtree: true });
    await new Promise((resolve) => setTimeout(resolve, 400));
    mutations = 0;
    const maps = window.__maps;
    const updates = window.__checkoutUpdates;
    await new Promise((resolve) => setTimeout(resolve, 400));
    observer.disconnect();
    return {
      mutations,
      extraMaps: window.__maps - maps,
      extraUpdates: window.__checkoutUpdates - updates,
    };
  });
  expect(idle).toEqual({ mutations: 0, extraMaps: 0, extraUpdates: 0 });
  expect(fixture.searches()).toHaveLength(0);
  expect(fixture.unexpected).toEqual([]);
});

// Real bundled Leaflet is used only here: the interaction fixtures above keep
// their small mock, while geometry must exercise Leaflet's actual control DOM.
async function mapGeometry(browser: any) {
  return browser.evaluate(() => {
    const rect = (selector: string) => {
      const r = document.querySelector(selector).getBoundingClientRect();
      return {
        left: r.left,
        right: r.right,
        top: r.top,
        bottom: r.bottom,
        width: r.width,
        height: r.height,
      };
    };
    const viewport = rect('.kiriof-classic-map-viewport');
    const map = rect('.kiriof-classic-map');
    const locate = rect('.kiriof-classic-map-locate');
    const badge = rect('.kiriof-classic-pin-state');
    const attribution = rect('.leaflet-control-attribution');
    const zoom = rect('.leaflet-control-zoom');
    const marker = rect('.kiriof-classic-map-indicator svg');
    const contained = (r: typeof map) =>
      r.width > 0 &&
      r.height > 0 &&
      r.left >= map.left &&
      r.right <= map.right &&
      r.top >= map.top &&
      r.bottom <= map.bottom;
    const disjoint = (a: typeof map, b: typeof map) =>
      a.right <= b.left || b.right <= a.left || a.bottom <= b.top || b.bottom <= a.top;
    return {
      panelFullWidth:
        Math.abs(
          rect('.kiriof-classic-pin').width -
            document.querySelector('.kiriof-classic-pin').parentElement.getBoundingClientRect()
              .width,
        ) < 1,
      addressGrid: getComputedStyle(document.querySelector('.kiriof-classic-pin').parentElement).display,
      districtFullWidth: (() => {
        const panel = document.querySelector('.kiriof-classic-pin');
        const districtRow = panel.previousElementSibling;
        return Math.abs(districtRow.getBoundingClientRect().width - panel.parentElement.getBoundingClientRect().width) < 1;
      })(),
      panelFloat: getComputedStyle(document.querySelector('.kiriof-classic-pin')).cssFloat,
      viewportHeight: viewport.height,
      mapHeight: map.height,
      mapWidth: map.width,
      viewportWidth: viewport.width,
      locateWidth: locate.width,
      locateHeight: locate.height,
      locateContained: contained(locate),
      locateTopRight:
        Math.abs(map.right - locate.right - 12) < 1 && Math.abs(locate.top - map.top - 12) < 1,
      locateBackground: getComputedStyle(document.querySelector('.kiriof-classic-map-locate'))
        .backgroundColor,
      locateHovered: document.querySelector('.kiriof-classic-map-locate').matches(':hover'),
      badgeContained: contained(badge),
      controlsContained: contained(zoom) && contained(attribution),
      badgeNoOverlap:
        disjoint(badge, locate) && disjoint(badge, attribution) && disjoint(badge, zoom),
      zoomDecorations: Array.from(document.querySelectorAll('.leaflet-control-zoom a')).map(
        (a) => getComputedStyle(a).textDecorationLine,
      ),
      markerCentered:
        (()=>{
          const svg=document.querySelector('.kiriof-classic-map-indicator svg') as SVGSVGElement;
          const tip=svg.createSVGPoint();tip.x=16;tip.y=44;
          const rendered=tip.matrixTransform(svg.getScreenCTM()!);
          return Math.abs(rendered.x-(map.left+map.right)/2)<1 && Math.abs(rendered.y-(map.top+map.bottom)/2)<1;
        })(),
      coverageDottedUnfilled: (()=>{
        const boundary=document.querySelector('.leaflet-overlay-pane path') as SVGPathElement;
        if(!boundary)return false;
        const css=getComputedStyle(boundary);
        return css.fill==='none' && boundary.getAttribute('stroke-dasharray')==='1 6' && boundary.getAttribute('stroke-linecap')==='round';
      })(),
      markerVisible:
        contained(marker) &&
        getComputedStyle(document.querySelector('.kiriof-classic-map-indicator')).display !==
          'none',
      noHorizontalOverflow: document.documentElement.scrollWidth <= window.innerWidth,
    };
  });
}

for (const width of [1200, 390]) {
  test(`Choices label resolution after native clear does not call Select2 on an unowned field at ${width}px`, async ({ app, browser }) => {
    await browser.setViewport({width,height:1000});const fixture=await checkout(app,browser,false);
    const result=await browser.evaluate(()=>{
      const $=(window as any).jQuery;const select=document.getElementById('kiriof_destination_area');
      $(select).removeData('kiriofSelectedDistrictText');
      const errors:string[]=[];const original=console.error;console.error=(...args:any[])=>{errors.push(args.join(' '));};
      let label='';try {label=(window as any).kiriofGetClassicDistrictLabel($(select));}finally{console.error=original;}
      return {label,errors,select2:Boolean($(select).data('select2'))};
    });
    expect(result).toEqual({label:'Fixture district',errors:[],select2:false});
    await browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox-trigger').tap();
    await expect(browser.locator('.kiriof-buyer-combobox-content')).toBeVisible();
    expect(fixture.unexpected).toEqual([]);
  });
  test(`Classic real Leaflet map resists adverse theme geometry at ${width}px`, async ({
    app,
    browser,
    screen,
  }) => {
    await browser.setViewport({ width, height: 1000 });
    const fixture = await checkout(app, browser, true, { success: true, data: [district] }, true);
    await expect(browser.locator('.leaflet-control-zoom')).toBeVisible();
    expect(await browser.evaluate(() => window.__geoCalls)).toBe(0);
    expect(await browser.evaluate(() => window.kiriofBuyerPin.controller.getState().point)).toBeNull();
    await screen.getByRole('button', 'Current location').tap();
    await expect.poll(() => fixture.saves().length).toBeGreaterThan(0);
    await expect
      .poll(() =>
        browser.evaluate(() =>
          document.querySelector('.kiriof-classic-pin-state').classList.contains('is-complete'),
        ),
      )
      .toBe(true);
    await expect
      .poll(() =>
        browser.evaluate(() =>
          Array.from(document.querySelectorAll('.leaflet-tile')).some(
            (tile) =>
              (tile as HTMLImageElement).complete && (tile as HTMLImageElement).naturalWidth > 0,
          ),
        ),
      )
      .toBe(true);
    const assertGeometry = async () => {
      const geometry = await mapGeometry(browser);
      expect(geometry.panelFullWidth).toBe(true);
      expect(geometry.panelFloat).toBe('none');
      expect(geometry.addressGrid).toBe('grid');
      expect(geometry.districtFullWidth).toBe(true);
      expect(geometry.viewportHeight).toBe(320);
      expect(geometry.mapHeight).toBe(318);
      expect(geometry.mapWidth).toBe(geometry.viewportWidth - 2);
      expect(geometry.locateWidth).toBe(44);
      expect(geometry.locateHeight).toBe(44);
      expect(geometry.locateBackground).toBe(geometry.locateHovered ? 'rgb(248, 250, 252)' : 'rgb(255, 255, 255)');
      expect(geometry.zoomDecorations).toEqual(['none', 'none']);
      for (const key of [
        'locateContained',
        'locateTopRight',
        'badgeContained',
        'controlsContained',
        'badgeNoOverlap',
        'markerCentered',
        'markerVisible',
        'coverageDottedUnfilled',
        'noHorizontalOverflow',
      ]) {
        expect(geometry[key]).toBe(true);
      }
      const { locateBackground, locateHovered, ...stableGeometry } = geometry;
      return stableGeometry;
    };
    // Capture evidence even when geometry assertions expose a CSS regression.
    await app.screenshot(`classic-map-${width}`);
    const initial = await assertGeometry();
    // Successful appearance must follow a real intercepted production save,
    // not a fixture assigning the badge or coordinates directly.
    expect(JSON.parse(fixture.saves().at(-1).body.data).coordinates.latitude).toBe(
      '-7.7000000',
    );
    await screen.getByRole('button', 'Current location').tap();
    for (const separate of [true, false, true, false]) {
      await screen.getByLabel('Ship to a different address?').tap();
      await expect.poll(() => placement(browser)).toEqual(expectedPlacement);
      await screen.getByRole('button', 'Current location').tap();
      await expect
        .poll(() =>
          browser.evaluate(() =>
            document.querySelector('.kiriof-classic-pin-state').classList.contains('is-complete'),
          ),
        )
        .toBe(true);
      expect(await assertGeometry()).toEqual(initial);
    }
    // Wait for Leaflet's own size timer and tile loads before measuring idle
    // child-list changes; a checkout observer loop would starve this timer.
    const idle = await browser.evaluate(async () => {
      await new Promise((resolve) => setTimeout(resolve, 400));
      let mutations = 0;
      const observer = new MutationObserver((records) => {
        mutations += records.length;
      });
      observer.observe(document.querySelector('form.checkout'), { childList: true, subtree: true });
      const maps = window.__maps;
      const updates = window.__checkoutUpdates;
      const viewport = document.querySelector('.kiriof-classic-map-viewport');
      const before = viewport.getBoundingClientRect().toJSON();
      await new Promise((resolve) => setTimeout(resolve, 400));
      observer.disconnect();
      return {
        mutations,
        maps: window.__maps - maps,
        updates: window.__checkoutUpdates - updates,
        stable:
          JSON.stringify(before) === JSON.stringify(viewport.getBoundingClientRect().toJSON()),
      };
    });
    expect(idle).toEqual({ mutations: 0, maps: 0, updates: 0, stable: true });
    expect(fixture.unexpected).toEqual([]);
  });
  test(`Classic Choices selected text is single-line and clicking text focuses search at ${width}px`, async ({ app, browser }) => {
    await browser.setViewport({ width, height: 1000 });
    const fixture = await checkout(app, browser, false);
    await browser.evaluate(() => {
      for (const id of ['kiriof_destination_area', 'billing_state']) {
        const select = document.getElementById(id) as HTMLSelectElement;
        select.selectedOptions[0].textContent = 'Sari Harjo, Ngaglik, Sleman, Daerah Istimewa Yogyakarta, 55581 ' .repeat(3);
      }
      (window as any).kiriofClassicChoices.refresh();
      return true;
    });
    for (const id of ['kiriof_destination_area', 'billing_state']) {
      const prefix = `#${id}_field`;
      const geometry = await browser.evaluate((selector: string) => {
        const item = document.querySelector(`${selector} .kiriof-buyer-combobox-trigger > span:first-child`)!;
        const inner = document.querySelector(`${selector} .kiriof-buyer-combobox-trigger`)!;
        const reference = document.querySelector('input[name="billing_address_1"]')!;
        const css = getComputedStyle(item);
        return { nowrap: css.whiteSpace, overflow: css.overflow, ellipsis: css.textOverflow, clipped: item.scrollWidth > item.clientWidth, lineHeight: css.lineHeight, controlHeight: inner.getBoundingClientRect().height, nativeHeight: reference.getBoundingClientRect().height, nativeLineHeight: getComputedStyle(reference).lineHeight };
      }, prefix);
      expect({ nowrap: geometry.nowrap, overflow: geometry.overflow, ellipsis: geometry.ellipsis, clipped: geometry.clipped }).toEqual({ nowrap: 'nowrap', overflow: 'hidden', ellipsis: 'ellipsis', clipped: true });
      expect(geometry.controlHeight).toBe(geometry.nativeHeight);
      expect(geometry.lineHeight).toBe(geometry.nativeLineHeight);
      await browser.locator(`${prefix} .kiriof-buyer-combobox-trigger`).tap();
      await expect(browser.locator(`.kiriof-buyer-combobox-content`)).toBeVisible();
      await expect.poll(() => browser.evaluate((selector: string) => document.activeElement === document.querySelector(`.kiriof-buyer-combobox-input`), prefix)).toBe(true);
      await browser.keyboard.press('Escape');
      await browser.locator(`${prefix} .kiriof-buyer-combobox-trigger`).tap();
      await expect(browser.locator(`.kiriof-buyer-combobox-content`)).toBeVisible();
      await browser.keyboard.press('Escape');
    }
    expect(fixture.unexpected).toEqual([]);
  });
}

const rows = [district, null, { text: 'No identifier' }, { id: '9999' }];
for (const [envelope, response] of [
  ['WordPress data array', { success: true, data: rows }],
  ['legacy root array', rows],
  ['nested data.results', { success: true, data: { results: rows } }],
] as const) {
  test(`Classic Choices searches and selects backend district from ${envelope}`, async ({
    app,
    browser,
    screen,
  }) => {
    const fixture = await checkout(app, browser, true, response);
    await browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox').tap();
    const search = browser.locator('.kiriof-buyer-combobox-input');
    await search.fill('Sl');
    await browser.evaluate(
      () => new Promise<boolean>((resolve) => setTimeout(() => resolve(true), 350)),
    );
    expect(fixture.searches()).toHaveLength(0);
    await search.fill('Sleman');
    await expect(screen.getByRole('option', district.text)).toBeVisible();
    expect(fixture.searches()).toHaveLength(1);
    expect(fixture.searches()[0]).toEqual({
      url: 'https://fixture.test/admin-ajax.php',
      method: 'POST',
      body: {
        'data[term]': 'Sleman',
        'data[search]': 'Sleman',
        term: 'Sleman',
        nonce: 'fixture-search-nonce',
        action: 'kiriminaja_subdistrict_search',
      },
    });
    expect(
      await browser.evaluate(
        () => document.querySelectorAll('.kiriof-buyer-combobox-option:not([data-value=""]):not([data-value="123"])').length,
      ),
    ).toBe(1);
    await screen.getByRole('option', district.text).tap();
    await expect
      .poll(() =>
        browser.evaluate(() => ({
          id: (document.querySelector('#kiriof_destination_area') as HTMLSelectElement).value,
          name: (document.querySelector('#kiriof_destination_area_name') as HTMLInputElement).value,
          label: document.querySelector('#kiriof_destination_area option:checked').textContent,
        })),
      )
      .toEqual({ id: district.id, name: district.text, label: district.text });
    expect(fixture.saves()).toHaveLength(0);
    expect(await browser.evaluate(() => window.kiriofBuyerPin.controller.getState().point)).toBeNull();
    await expect.poll(() => placement(browser)).toEqual(expectedPlacement);
    expect(fixture.unexpected).toEqual([]);
  });
}

for (const [envelope, response] of [
  ['malformed data object', { success: true, data: { message: 'No rows' } }],
  ['explicit failure with misleading rows', { success: false, data: [district] }],
  ['over-depth envelope', { data: { data: { data: { data: { data: { data: [district] } } } } } }],
] as const) {
  test(`Classic Choices rejects ${envelope} without fabricating a district`, async ({
    app,
    browser,
  }) => {
    const fixture = await checkout(app, browser, true, response);
    await browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox').tap();
    await browser.locator('.kiriof-buyer-combobox-input').fill('Sleman');
    await expect(browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox-status')).toContainText('Could not search subdistricts');
    expect(fixture.searches()).toHaveLength(1);
    expect(fixture.searches()[0].body.term).toBe('Sleman');
    expect(
      await browser.evaluate(() => ({
        options: document.querySelectorAll('.kiriof-buyer-combobox-option:not([data-value=""]):not([data-value="123"])').length,
        value: (document.querySelector('#kiriof_destination_area') as HTMLSelectElement).value,
        fabricated: !!document.querySelector('#kiriof_destination_area option[value="4567"]'),
      })),
    ).toEqual({ options: 0, value: '123', fabricated: false });
    expect(fixture.unexpected).toEqual([]);
  });
}

test('business: acknowledged QRIS booking confirms once and duplicate attempts never book again', async () => {
  const result = php('instant-dispatch-runtime.php', {
    working_sample: true,
    row: { service_name: 'instant' },
    price_service: 'instant',
    retry: true,
  });
  expect(result.dispatch.rows[0].status).toBe('booked');
  expect(result.rows[0].instant_payment_status).toBe('unpaid');
  expect(result.rows[0].instant_status_code).toBe(110);
  expect(result.books).toHaveLength(1);
  expect(Boolean(result.retry_error)).toBe(true);
  expect(result.books[0].payment_method).toBe('qris');
  expect(result.dispatch.payments[0].status).toBe('unpaid');
  expect(result.rows[0].instant_payment_id).toBe(result.dispatch.payments[0].id);
  expect(result.claims).toEqual(['KA-1']);
  expect(result.releases).toEqual([]);
  expect(result.payments_called).toBe(0);
  expect(result.woo[1].completions).toBe(0);
});

test('business: uncertain booking stays guarded and is not automatically resubmitted', async () => {
  const result = php('instant-dispatch-runtime.php', { timeout: true, new_retry: true });
  expect(result.dispatch.rows[0].status).toBe('unknown');
  expect(result.rows[0].status).toBe('pending');
  expect(result.books).toHaveLength(1);
  expect(Boolean(result.new_retry_error)).toBe(true);
  expect(result.dispatch.rows[0].retryable).toBe(false);
  expect(result.dispatch.payments).toEqual([]);
  expect(result.claims).toEqual(['KA-1']);
  expect(result.releases).toEqual([]);
  expect(result.payments_called).toBe(0);
  expect(result.woo[1].completions).toBe(0);
  expect(JSON.parse(result.rows[0].shipping_info)._kiriof_instant_prepared.version).toBe(1);
});

for (const width of [1200, 390]) {
  test(`Classic full district and courier visibility under WC Booster at ${width}px`, async ({ app, browser, screen }) => {
    await browser.setViewport({ width, height: 1000 });
    const fixture = await checkout(app, browser, true, [district], true, 'enhanced');
    const courier = browser.locator('.kiriof-classic-shipping-method-select-wrap .kiriof-buyer-combobox-trigger');
    await expect(courier).toBeVisible();
    expect(await browser.evaluate(() => Array.from(document.querySelectorAll('.select2-container')).every(node => !!node.closest('#billing_country_field, #shipping_country_field')))).toBe(true);
    await courier.tap();
    expect(await browser.evaluate(() => {
      const $ = (window as any).jQuery;
      const select = $('.kiriof-classic-shipping-method-select');
      const instance = (window as any).kiriofClassicChoices.initShipping(select[0]);
      const dropdown = document.querySelector('.kiriof-buyer-combobox-content');
      $(document.body).trigger('updated_checkout');
      return instance === (window as any).kiriofClassicChoices.initShipping(select[0]) && dropdown === document.querySelector('.kiriof-buyer-combobox-content');
    })).toBe(true);
    const updatesBefore = await browser.evaluate(() => window.__checkoutUpdates);
    await browser.locator('.kiriof-buyer-combobox-option').filter({ hasText: 'Fixture Regular courier' }).tap();
    expect(await browser.evaluate(() => ({
      chosen: (document.querySelector('input.shipping_method:checked') as HTMLInputElement).value,
      events: (window as any).__shippingUpdates,
    }))).toEqual({ chosen: fixtureRates[1].id, events: [{ id: fixtureRates[1].id, name: 'shipping_method[0]', checked: true }] });
    await expect.poll(() => browser.evaluate(() => window.__checkoutUpdates)).toBe(updatesBefore + 1);
    expect(await browser.evaluate(() => {
      const controls = [...document.querySelectorAll<HTMLElement>('#shipping_method > li > input.kiriof-shipping-method-input, #shipping_method > li > label.kiriof-shipping-method-label')];
      return { count: controls.length, hidden: controls.every(node => node.getClientRects().length === 0) };
    })).toEqual({ count: fixtureRates.length * 2, hidden: true });
    for (let cycle = 0; cycle < 3; cycle++) {
      for (const scope of ['billing', 'shipping']) {
        if (scope === 'shipping') await screen.getByLabel('Ship to a different address?').tap();
        const id = scope === 'billing' ? 'kiriof_destination_area' : 'kiriof_shipping_destination_area';
        await browser.locator(`#${id}_field .kiriof-buyer-combobox`).tap();
        await expect(browser.locator('.kiriof-buyer-combobox-content')).toBeVisible();
        expect(await browser.evaluate(() => {
          const $ = (window as any).jQuery;
          const outer = document.querySelector('.kiriof-buyer-combobox.is-open');
          const dropdown = document.querySelector('.kiriof-buyer-combobox-content');
          $(document.body).trigger('updated_checkout');
          (window as any).getSearchAreaKelurahan();
          return outer.isConnected && dropdown === document.querySelector('.kiriof-buyer-combobox-content') && document.querySelectorAll('.kiriof-buyer-combobox.is-open').length === 1;
        })).toBe(true);
        await browser.locator('.kiriof-buyer-combobox-input').fill('Sleman');
        await expect(screen.getByRole('option', district.text)).toBeVisible();
        expect(await browser.evaluate(() => {
          const option = document.querySelector('.kiriof-buyer-combobox-option');
          const r = option.getBoundingClientRect();
          return r.width > 100 && r.left >= 0 && r.right <= innerWidth && option.contains(document.elementFromPoint((r.left + r.right) / 2, (r.top + r.bottom) / 2));
        })).toBe(true);
        await screen.getByRole('option', district.text).tap();
        await expect(browser.locator(`#${id}`)).toHaveValue(district.id);
        await expect(browser.locator(`#${id}_name`)).toHaveValue(district.text);
        await expect.poll(() => placement(browser)).toEqual(expectedPlacement);
        if (scope === 'shipping') await screen.getByLabel('Ship to a different address?').tap();
      }
    }
    await app.screenshot(`classic-full-visibility-${width}`);
    const idle = await browser.evaluate(async () => {
      await new Promise(resolve => setTimeout(resolve, 1000));
      let mutations = 0;
      const observer = new MutationObserver(records => { mutations += records.length; });
      observer.observe(document.body, { childList: true, subtree: true });
      const updates = window.__checkoutUpdates;
      const maps = window.__maps;
      await new Promise(resolve => setTimeout(resolve, 400));
      observer.disconnect();
      return { mutations, updates: window.__checkoutUpdates - updates, maps: window.__maps - maps };
    });
    expect(idle).toEqual({ mutations: 0, updates: 0, maps: 0 });
    expect(fixture.searches().length).toBeGreaterThanOrEqual(2);
    expect(fixture.searches().length).toBeLessThanOrEqual(6); // Cached native rows can satisfy an open before its debounce fires.
    expect(fixture.unexpected).toEqual([]);
  });
}

test('Classic courier radios remain selectable when Choices is unavailable', async ({ app, browser }) => {
  const fixture = await checkout(app, browser, true, [district], true, 'native');
  await expect(browser.locator('#shipping_method')).toBeVisible();
  const radio = browser.locator(`input.shipping_method[value="${fixtureRates[1].id}"]`);
  await expect(radio).toBeVisible();
  await radio.tap();
  expect(await browser.evaluate(() => ({
    ready: !!document.querySelector('.kiriof-shipping-methods-ready'),
    chosen: (document.querySelector('input.shipping_method:checked') as HTMLInputElement).value,
    events: (window as any).__shippingUpdates,
  }))).toEqual({ ready: false, chosen: fixtureRates[1].id, events: [{ id: fixtureRates[1].id, name: 'shipping_method[0]', checked: true }] });
  expect(fixture.unexpected).toEqual([]);
});

test('Classic Choices uses PHP unified Sariharjo results, cancels stale searches and keeps selection without a clear button', async ({ app, browser, screen }) => {
  const unified = php('subdistrict-sdk-runtime.php', {});
  const result = unified.sari.response.data[0];
  let release: (() => void) | undefined;
  const fixture = await checkout(app, browser, false, async (body: Record<string, string>) => {
    if (body.term === 'old query') {
      await new Promise<void>(resolve => { release = resolve; });
      return { success: true, data: [{ id: '9876', text: 'Stale district' }] };
    }
    return { success: true, data: unified.sari.response };
  });
  const outer = browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox');
  await outer.tap();
  const search = browser.locator('.kiriof-buyer-combobox-input');
  await search.fill('old query');
  await expect.poll(() => fixture.searches().length).toBe(1);
  // Instrument the real fetch cancellation signal, not a mocked Choices instance.
  await browser.evaluate(() => {
    (window as any).__aborted = 0;
    (window as any).__changes = [];
    const abort = AbortController.prototype.abort;
    AbortController.prototype.abort = function() { (window as any).__aborted++; return abort.call(this); };
    document.getElementById('kiriof_destination_area').addEventListener('change', () => {
      (window as any).__changes.push({ id: (document.getElementById('kiriof_destination_area') as HTMLSelectElement).value, label: (document.getElementById('kiriof_destination_area_name') as HTMLInputElement).value });
    });
    return true;
  });
  await search.fill('sari harjo');
  await expect(screen.getByRole('option', result.text)).toBeVisible();
  release?.();
  await browser.evaluate(() => new Promise(resolve => setTimeout(() => resolve(true), 350)));
  expect(await browser.evaluate(() => ({ aborted: (window as any).__aborted, stale: !!document.querySelector('option[value="9876"]') }))).toEqual({ aborted: 1, stale: false });
  expect(fixture.searches()[1].body).toEqual({ action: 'kiriminaja_subdistrict_search', nonce: 'fixture-search-nonce', term: 'sari harjo', 'data[term]': 'sari harjo', 'data[search]': 'sari harjo' });
  await screen.getByRole('option', result.text).tap();
  await expect(browser.locator('#kiriof_destination_area')).toHaveValue(String(result.id));
  await expect(browser.locator('#kiriof_destination_area_name')).toHaveValue(result.text);
  expect(await browser.evaluate(() => ({
    clear: !!document.querySelector('#kiriof_destination_area_field .kiriof-buyer-combobox-clear'),
    search: !!document.querySelector('#kiriof_destination_area_field svg.kiriof-buyer-combobox-search'),
  }))).toEqual({ clear: false, search: true });
  expect(await browser.evaluate(() => (window as any).__changes)).toEqual([{ id: String(result.id), label: result.text }]);
  expect(fixture.unexpected).toEqual([]);
});

test('Classic Choices pending, lookup failure and empty results have distinct accessible statuses', async ({ app, browser }) => {
  let release: (() => void) | undefined;
  const fixture = await checkout(app, browser, false, async (body: Record<string, string>) => {
    if (body.term === 'pending') {
      await new Promise<void>(resolve => { release = resolve; });
      return { success: false, data: [] };
    }
    return { success: true, data: [] };
  });
  await browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox').tap();
  const search = browser.locator('.kiriof-buyer-combobox-input');
  const status = browser.locator('#kiriof_destination_area_field .kiriof-buyer-combobox-status');
  await search.fill('pending');
  await expect.poll(() => fixture.searches().length).toBe(1);
  await expect(status).toContainText('Searching');
  release?.();
  await expect(status).toContainText('Could not search subdistricts');
  await search.fill('empty');
  await expect(status).toContainText('No results found');
  await expect(browser.locator('#kiriof_destination_area')).toHaveValue('123');
  expect(fixture.unexpected).toEqual([]);
});

test('Woo country-select owns native state options and select/text/hidden transitions without duplicate Choices', async ({ app, browser, screen }) => {
  const fixture = await checkout(app, browser, false);
  await expect(browser.locator('#billing_country_field .select2-container')).toBeVisible();
  await expect(browser.locator('#billing_state_field .kiriof-buyer-combobox')).toBeVisible();
  expect(await browser.evaluate(() => {
    const outer = document.querySelector('#billing_state_field .kiriof-buyer-combobox-trigger');
    const select = document.getElementById('billing_state') as HTMLSelectElement;
    return { required: select.required, aria: outer.getAttribute('aria-required'), labelled: outer.getAttribute('aria-labelledby'), label: document.querySelector('label[for="billing_state"]').id };
  })).toEqual({ required: true, aria: 'true', labelled: 'billing_state-buyer-selector-label', label: 'billing_state-buyer-selector-label' });
  // Native authoritative options change before Woo's published integration event.
  await browser.evaluate(() => {
    const $ = (window as any).jQuery;
    $('#billing_state').html('<option value="JT" selected>Jawa Tengah updated</option>');
    $(document.body).trigger('country_to_state_changed', ['ID']);
    return true;
  });
  await expect(browser.locator('#billing_state_field .kiriof-buyer-combobox-trigger')).toContainText('Jawa Tengah updated');
  for (const country of ['US', 'GB', 'ID', 'AQ', 'ID', 'US', 'ID']) {
    await browser.evaluate((value: string) => { (window as any).jQuery('#billing_country').val(value).trigger('change'); return true; }, country);
    const kind = country === 'GB' ? 'text' : country === 'AQ' ? 'hidden' : 'select-one';
    await expect.poll(() => browser.evaluate(() => ({ type: (document.getElementById('billing_state') as HTMLInputElement).type, wrappers: document.querySelectorAll('#billing_state_field .kiriof-buyer-combobox').length, nested: document.querySelectorAll('.kiriof-buyer-combobox .kiriof-buyer-combobox').length }))).toEqual({ type: kind, wrappers: kind === 'select-one' ? 1 : 0, nested: 0 });
    if (country === 'US') {
      await browser.locator('#billing_state_field .kiriof-buyer-combobox').tap();
      await browser.locator('.kiriof-buyer-combobox-input').fill('New');
      await browser.locator('.kiriof-buyer-combobox-option').filter({ hasText: 'New York' }).tap();
      await expect(browser.locator('#billing_state')).toHaveValue('NY');
    }
    if (country === 'GB') await screen.getByLabel('billing state').fill('London');
  }
  expect(await browser.evaluate(() => Array.from((document.getElementById('billing_state') as HTMLSelectElement).options).map(option => option.value))).toEqual(['', 'YO', 'JT']);
  await expect(browser.locator('#billing_country_field .select2-container')).toBeVisible();
  expect(fixture.unexpected).toEqual([]);
});

for (const width of [1200, 390]) {
  test(`Classic Choices district and province have identical typography and keyboard search at ${width}px`, async ({ app, browser, screen }) => {
    await browser.setViewport({ width, height: 1000 });
    const fixture = await checkout(app, browser, false);
    expect(await browser.evaluate(() => {
      const style = (selector: string) => {
        const node = document.querySelector(selector);
        const css = getComputedStyle(node);
        return { height: node.getBoundingClientRect().height, font: css.font, paddingTop: css.paddingTop, paddingLeft: css.paddingLeft, border: css.border, background: css.backgroundColor };
      };
      return { district: style('#kiriof_destination_area_field .kiriof-buyer-combobox-trigger'), province: style('#billing_state_field .kiriof-buyer-combobox-trigger') };
    })).toEqual(await browser.evaluate(() => {
      const node = document.querySelector('#billing_state_field .kiriof-buyer-combobox-trigger');
      const css = getComputedStyle(node);
      const style = { height: node.getBoundingClientRect().height, font: css.font, paddingTop: css.paddingTop, paddingLeft: css.paddingLeft, border: css.border, background: css.backgroundColor };
      return { district: style, province: style };
    }));
    await browser.locator('#billing_state_field .kiriof-buyer-combobox').tap();
    await expect(browser.locator('.kiriof-buyer-combobox-content')).toBeVisible();
    await browser.keyboard.press('Escape');
    await expect(browser.locator('.kiriof-buyer-combobox-content')).not.toBeVisible();
    await browser.keyboard.press('Enter');
    await expect(browser.locator('.kiriof-buyer-combobox-content')).toBeVisible();
    await browser.locator('.kiriof-buyer-combobox-input').fill('Jawa');
    await browser.locator('.kiriof-buyer-combobox-option').filter({ hasText: 'Jawa Tengah' }).tap();
    await expect(browser.locator('#billing_state')).toHaveValue('JT');
    await app.screenshot(`classic-choices-identity-${width}`);
    expect(fixture.unexpected).toEqual([]);
  });
}

test('Classic courier Choices is independent of Select2', async ({ app, browser }) => {
  const fixture = await checkout(app, browser, true, [district], true, 'no-select2');
  await expect(browser.locator('.kiriof-classic-shipping-method-select-wrap .kiriof-buyer-combobox-trigger')).toBeVisible();
  expect(await browser.evaluate(() => {
      const controls = [...document.querySelectorAll<HTMLElement>('#shipping_method > li > input.kiriof-shipping-method-input, #shipping_method > li > label.kiriof-shipping-method-label')];
      return { count: controls.length, hidden: controls.every(node => node.getClientRects().length === 0) };
    })).toEqual({ count: fixtureRates.length * 2, hidden: true });
  await browser.locator('.kiriof-classic-shipping-method-select-wrap .kiriof-buyer-combobox-trigger').click();
  await browser.locator('.kiriof-buyer-combobox-option').filter({ hasText: 'Fixture Regular courier' }).click();
  expect(await browser.evaluate(() => ({
    chosen: document.querySelector<HTMLInputElement>('input.shipping_method:checked')!.value,
    events: (window as any).__shippingUpdates,
    select2: typeof (window as any).jQuery.fn.select2,
  }))).toEqual({ chosen: fixtureRates[1].id, events: [{ id: fixtureRates[1].id, name: 'shipping_method[0]', checked: true }], select2: 'undefined' });
  expect(fixture.unexpected).toEqual([]);
});
