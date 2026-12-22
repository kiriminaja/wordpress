import { expect, test } from 'bun:test';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
async function fixture(savedDestination?: any, selectedDistrict = false, provider = 'leaflet') {
  const window = new happy.Window({ url: 'https://fixture.test', settings: { disableJavaScriptFileLoading: true, enableJavaScriptEvaluation: false, handleDisabledFileLoadingAsSuccess: true } });
  const directory = mkdtempSync(join(root, 'node_modules', '.buyer-pin-runtime-'));
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const maps: any[] = [], requests: any[] = [], handlers = new Map<Element, any[]>();
  let location: any, failSave = false;
  const html = (scope: string) => `<div class="woocommerce-${scope}-fields__field-wrapper">${['address_1','address_2','city','state','postcode','country'].map((key, i) => `<input id="${scope}_${key}" value="${['Street','','City','JK','12345','ID'][i]}">`).join('')}<p class="form-row"><select id="${scope === 'billing' ? 'kiriof_destination_area' : 'kiriof_shipping_destination_area'}"><option value="">Choose</option><option value="12">District</option></select></p></div>`;
  window.document.body.innerHTML = `<form class="checkout"><div class="woocommerce-billing-fields"><h3>Billing</h3><p class="form-row"><input id="billing_email" value="buyer@test.test"></p>${html('billing')}</div>${html('shipping')}<input type="checkbox" id="ship-to-different-address-checkbox"><input type="radio" class="shipping_method" checked value="kiriminaja-instant:1"></form>`;
  if (selectedDistrict) window.document.querySelector<HTMLSelectElement>('#kiriof_destination_area')!.value = '12';
  const L = { map(node: any) { const events: Record<string, any> = {}; const map = { node, events, removed: false, center: {lat: -6.2,lng:106.8}, setView() {return this;}, on(name: string, cb: any) {events[name] = cb; return this;}, getCenter() {return this.center;}, invalidateSize() {}, remove() {this.removed = true;} }; maps.push(map); return map; }, tileLayer() {return { addTo() {return this;}, on() {return this;} };} };
  (window as any).L = L;
  Object.defineProperty(window.navigator, 'geolocation', { configurable: true, value: { getCurrentPosition(ok: any) { location = ok; } } });
  (window as any).fetch = async (_url: any, options: any) => { requests.push(JSON.parse(new URLSearchParams(options.body).get('data')!)); return { ok: true, json: async () => failSave ? {success:true,data:{coordinates_saved:false,code:'mismatch',message:'unsafe'}} : {success:true,data:{coordinates_saved:true}} }; };
  (window as any).kiriofClassicCheckoutConfig = {enabled:true, ajaxUrl:'/ajax', nonce:'nonce', savedDestination, map:{enabled:true, provider, ...(provider === 'google' ? { apiKey: 'fixture-google-key' } : {})}, pinErrors:{mismatch:'Localized mismatch'}};
  const loadGoogle = () => {
    const script = window.document.querySelector<HTMLScriptElement>('script[data-kiriminaja-google-maps]');
    if (!script) throw new Error('Google runtime was not requested');
    (window as any).google = { maps: {
      Map: class {
        center: any;
        events: Record<string, any> = {};
        removed = false;
        constructor(public node: HTMLElement, options: any) { this.center = options.center; maps.push(this); }
        getCenter() { return {lat: () => this.center.lat, lng: () => this.center.lng}; }
        setCenter(point: any) { this.center = point; }
        setZoom() {}
        addListener(name: string, callback: any) { this.events[name] = callback; return {remove: () => { delete this.events[name]; }}; }
      },
      event: {trigger() {}, clearInstanceListeners(map: any) { map.removed = true; }},
    } };
    const callback = new URL(script.src).searchParams.get('callback')!;
    (window as any)[callback]();
  };
  const trigger = (node: Element, name: string, target?: Element) => { for (const h of handlers.get(node) || []) if (h.names.some((v: string) => v.split('.')[0] === name)) h.cb({type:name,target}); };
  (window as any).jQuery = (node: Element) => { const api = { on(names: string, selector: any, cb?: any) {const list = handlers.get(node) || []; list.push({names:names.split(' '),cb:cb || selector}); handlers.set(node,list); return api;}, off() {handlers.delete(node); return api;}, trigger(name: string) {trigger(node,name);return api;} }; return api; };
  const globals: Record<string, any> = {window, document:window.document,navigator:window.navigator,MutationObserver:window.MutationObserver,getComputedStyle:window.getComputedStyle.bind(window)};
  for (const key of ['Node','Element','HTMLElement','HTMLInputElement','HTMLSelectElement','SVGElement','DocumentFragment','Text','Comment','Event']) globals[key] = (window as any)[key];
  for (const [key,value] of Object.entries(globals)) { saved.set(key,Object.getOwnPropertyDescriptor(globalThis,key)); Object.defineProperty(globalThis,key,{value,configurable:true,writable:true}); }
  writeFileSync(join(directory,'entry.ts'), `export {startClassicPin} from ${JSON.stringify(join(root,'src/buyer/classic/pin.ts'))}; export {flushSync} from 'svelte';`);
  const result = await Bun.build({entrypoints:[join(directory,'entry.ts')],outdir:directory,naming:'runtime.js',target:'browser',conditions:['browser'],plugins:[{name:'svelte',setup(builder) {
    builder.onResolve({filter:/^svelte$/},()=>({path:join(root,'node_modules/svelte/src/index-client.js')}));
    builder.onLoad({filter:/\.svelte$/},({path})=>({contents:compile(readFileSync(path,'utf8'),{filename:path,generate:'client'}).js.code,loader:'js'}));
    builder.onLoad({filter:/\.svelte\.ts$/},async({path})=> {const plain = await Bun.Transpiler.prototype.transform.call(new Bun.Transpiler({loader:'ts'}),readFileSync(path,'utf8'));return {contents:compileModule(plain,{filename:path,generate:'client'}).js.code,loader:'js'};});
  }}]});
  if (!result.success) throw new Error(result.logs.join('\n'));
  const runtime = await import(join(directory,'runtime.js'));
  const bridge = runtime.startClassicPin(window)!;
  const settle = async () => {for (let i=0;i<8;i++) {await new Promise(r=>setTimeout(r,3)); runtime.flushSync();}};
  await settle();
  return { window, maps, requests, bridge, settle, trigger, loadGoogle, fail:()=>{failSave=true;}, location:()=>location({coords:{latitude:-6.2,longitude:106.8}}), async cleanup() {bridge.dispose();await settle();window.happyDOM.abort();for(const [key,value] of saved) {if(value) Object.defineProperty(globalThis,key,value);else delete (globalThis as any)[key];}rmSync(directory,{recursive:true,force:true});} };
}

test('compiled pin mounts without geolocation, accepts suggestions before district, saves localized failures, retains map on queue changes and cleans up', async () => {
  const h = await fixture(); try {
    expect(h.maps).toHaveLength(1); expect(h.requests).toHaveLength(0); h.window.document.querySelector<HTMLButtonElement>('.kiriof-classic-map-locate')!.click(); h.location(); await h.settle(); expect(h.maps).toHaveLength(1);
    expect(h.bridge.controller.getState().point).not.toBeNull();
    h.trigger(h.window.document.body,'updated_checkout'); await h.settle();
    const district = h.window.document.querySelector<HTMLSelectElement>('#kiriof_destination_area')!; district.value='12'; h.bridge.changed(); await h.settle();
    expect(h.bridge.controller.getState().point).not.toBeNull(); expect(h.maps).toHaveLength(1);
    expect(h.requests.at(-1).action).toBe('save_classic_coordinates'); expect(h.requests.at(-1).coordinates).toEqual({latitude:'-6.2000000',longitude:'106.8000000'});
    h.trigger(h.window.document.body,'updated_checkout'); await h.settle();
    h.fail(); h.maps[0].events.movestart(); await h.settle(); expect(h.window.document.querySelector('.kiriof-classic-pin-state')?.hidden).toBe(true);
    h.maps[0].center={lat:-6.3,lng:106.9};h.maps[0].events.moveend(); await h.settle();
    expect(h.window.document.body.textContent).toContain('Localized mismatch');expect(h.window.document.body.textContent).not.toContain('unsafe');expect(h.maps).toHaveLength(1);
    const checkbox=h.window.document.querySelector<HTMLInputElement>('#ship-to-different-address-checkbox')!; checkbox.checked=true; h.bridge.changed();await h.settle();
    expect(h.maps[0].removed).toBe(true);expect(h.bridge.controller.getState().point).toBeNull();
    expect(h.window.document.querySelector('#billing_address_1')?.getAttribute('value')).toBe('Street');
  } finally {await h.cleanup();}
});

test('another integration can read and set the pin through body events', async () => {
  const h = await fixture(); try {
    const body = h.window.document.body;
    const seen: any[] = [];
    body.addEventListener('kiriof:pin-changed', (event: any) => seen.push(event.detail));
    const set = async (detail: any) => { body.dispatchEvent(new h.window.CustomEvent('kiriof:set-pin', { detail })); await h.settle(); };
    const point = { latitude: '-6.2500000', longitude: '106.8500000' };

    const views: any[] = [];
    h.maps[0].setView = function (center: any) { views.push(center); return this; };

    await set({ coordinates: point });
    expect(views).toEqual([[-6.25, 106.85]]);
    expect(seen).toEqual([{ scope: 'billing', coordinates: point }]);
    expect(h.requests.map(request => request.coordinates)).toEqual([point]);

    await set({ coordinates: point });
    await set({ coordinates: { latitude: '91', longitude: '0' } });
    await set({ coordinates: {} });
    await set({});
    await set({ scope: 'shipping', coordinates: null });
    expect(h.requests).toHaveLength(1);
    expect(h.bridge.controller.getState().point).toEqual(point);

    await set({ coordinates: null });
    expect(seen.at(-1)).toEqual({ scope: 'billing', coordinates: null });
    expect(h.requests.at(-1).coordinates).toBeNull();
    expect(h.maps).toHaveLength(1);
  } finally { await h.cleanup(); }
});

test('a pin received while Google Maps loads is where the map opens', async () => {
  const h = await fixture(undefined, false, 'google'); try {
    h.window.document.body.dispatchEvent(new h.window.CustomEvent('kiriof:set-pin', { detail: { coordinates: { latitude: '-6.2500000', longitude: '106.8500000' } } }));
    await h.settle();
    h.loadGoogle(); await h.settle();
    expect(h.maps[0].center).toEqual({ lat: -6.25, lng: 106.85 });
  } finally { await h.cleanup(); }
});

test('country and pickup hide and dispose the map without mutating native controls', async()=> {
  const h=await fixture();try {
    const method=h.window.document.querySelector<HTMLInputElement>('.shipping_method')!;method.value='local_pickup:1';h.bridge.changed();await h.settle();
    expect(h.window.document.querySelector<HTMLElement>('.kiriof-classic-pin')?.hidden).toBe(true);expect(h.maps[0].removed).toBe(true);
    method.value='kiriminaja-instant:1';const country=h.window.document.querySelector<HTMLInputElement>('#billing_country')!;country.value='US';h.bridge.changed();await h.settle();
    expect(h.window.document.querySelector<HTMLElement>('.kiriof-classic-pin')?.hidden).toBe(true);expect(country.value).toBe('US');
  }finally{await h.cleanup();}
});


test('saved version-two pin is restored only when all six native address fields match', async () => {
  const saved = {version:2,district_id:'12',district_label:'District',country:'ID',postcode:'12345',address_type:'shipping',destination_latitude:'-6.2',destination_longitude:'106.8',shipping_address:{address_1:'Street',address_2:'',city:'City',state:'JK',postcode:'12345',country:'ID'}};
  const h = await fixture(saved, true); try {
    expect(h.bridge.controller.getState().point).toEqual({latitude:'-6.2000000',longitude:'106.8000000'});
    expect(h.maps).toHaveLength(1);
  } finally { await h.cleanup(); }
  const mismatch = await fixture({...saved, shipping_address:{...saved.shipping_address, address_2:'Other'}}, true); try {
    expect(mismatch.bridge.controller.getState().point).toBeNull();
    expect(mismatch.maps).toHaveLength(1);
  } finally { await mismatch.cleanup(); }
});


test('Google pin loads without permission and rejects stale loading generations before constructing a map', async () => {
  const h = await fixture(undefined, true, 'google');
  try {
    expect(h.window.document.querySelector('script[data-kiriminaja-google-maps]')).not.toBeNull();
    expect(h.maps).toHaveLength(0);
    const address = h.window.document.querySelector<HTMLInputElement>('#billing_address_1')!;
    address.value = 'Changed street'; h.bridge.changed(); await h.settle();
    h.loadGoogle(); await h.settle();
    expect(h.bridge.controller.getState().point).toBeNull();
    expect(h.maps).toHaveLength(1);
    expect(h.bridge.controller.getState().address.address_1).toBe('Changed street');
    expect(h.bridge.controller.getState().point).toBeNull();
    expect(JSON.stringify(h.requests)).not.toContain('fixture-google-key');
  } finally { await h.cleanup(); }
});

test('pin saves while district commits are pending or failed without resaving on district changes', async () => {
  const h = await fixture(undefined, true);
  try {
    h.maps[0].events.click({latlng:{lat:0,lng:0}}); await h.settle();
    h.trigger(h.window.document.body, 'updated_checkout'); await h.settle();
    const before = h.requests.length;
    const mutation = { active: true, pending: null, failed: false };
    (h.window as any).kiriofClassicDistrictMutation = mutation;
    const district = h.window.document.querySelector<HTMLSelectElement>('#kiriof_destination_area')!;
    const option = h.window.document.createElement('option');
    option.value = '13'; option.text = 'Newest district'; district.append(option);
    district.value = '13'; h.bridge.changed(); await h.settle();
    h.trigger(h.window.document.body, 'updated_checkout'); await h.settle();
    expect(h.requests).toHaveLength(before);
    expect(h.bridge.controller.getState().selection?.id).toBe('13');
    expect(h.bridge.controller.getState().queue.pending).toBeNull();
    expect(h.bridge.controller.getState().queue.error).toBeNull();

    mutation.active = false; mutation.failed = true;
    h.trigger(h.window.document.body, 'updated_checkout'); await h.settle();
    h.maps[0].events.click({latlng:{lat:-7,lng:110}}); await h.settle();
    expect(h.requests).toHaveLength(before + 1);
    expect(h.requests.at(-1).coordinates).toEqual({latitude:'-7.0000000',longitude:'110.0000000'});

    mutation.failed = false;
    h.trigger(h.window.document.body, 'kiriof:classic-district-synced'); await h.settle();
    expect(h.requests).toHaveLength(before + 1);
    expect(h.requests.at(-1).action).toBe('save_classic_coordinates');
    expect(h.bridge.controller.getState().queue.error).toBeNull();
  } finally { await h.cleanup(); }
});

test('Google pending runtime is discarded on hidden/unmounted checkout without a late map', async () => {
  const h = await fixture(undefined, false, 'google');
  try {
    h.window.document.querySelector<HTMLInputElement>('.shipping_method')!.value = 'local_pickup:1';
    h.bridge.changed(); await h.settle();
    h.loadGoogle(); await h.settle();
    expect(h.maps).toHaveLength(0);
    expect(h.requests.some(request => request.coordinates)).toBe(false);
  } finally { await h.cleanup(); }
});
