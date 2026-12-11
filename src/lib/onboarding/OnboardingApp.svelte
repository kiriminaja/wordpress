<script lang="ts">
  import { RefreshCw as WoopifyRefresh } from '@lucide/svelte';
  import { LocateFixed as WoopifyCurrentLocation } from '@lucide/svelte';
  import { ChevronRight as WoopifyChevronRight } from '@lucide/svelte';
  import { ChevronLeft as WoopifyChevronLeft } from '@lucide/svelte';
  import {
    Box,
    Button,
    Divider,
    PasswordField,
    Spinner,
    Stack,
    Text,
    TextArea,
    TextField,
    Tooltip,
  } from '@yan-ad/woopify';
  import { onDestroy, onMount, untrack, type Snippet } from 'svelte';
  import type * as L from '../../leaflet';
  import { preloadedLeaflet } from '../transaction-detail/instant-route-map';
  import { resolveMapConfig } from '../../buyer/map/config';
  import type { MapSession } from '../../buyer/map/types';
  import { Banner } from '@yan-ad/woopify';
  import { CircleAlert, CircleCheck, Circle, MapPin, Plug, Truck, Package } from '@lucide/svelte';
  import { Badge } from '@yan-ad/woopify';
  import { Icon, Section } from '@yan-ad/woopify';

  import {
    initializeSelection,
    hasSelection,
    selectionPayload,
    type CourierPayload,
    type SelectionState,
  } from '$lib/couriers/selection';
  import DeferredStep from './DeferredStep.svelte';

  import { IconExternalLink } from '@tabler/icons-svelte';
  import type { OnboardingBootstrap, OnboardingCourier, OnboardingStep } from './types';

  type Step = OnboardingStep;
  type Area = { id: string | number; text?: string; label?: string };
  const loadProductEditor = () => import('./ProductEditor.svelte');
  let productDrafts = $state<Record<number, Partial<Record<'weight' | 'length' | 'width' | 'height', string>>>>({});
  const loadCourierPicker = () => import('../couriers/CourierServicePicker.svelte');
  const loadSubdistrictCombobox = () => import('./SubdistrictCombobox.svelte');

  let {
    bootstrap,
    active = true,
    onprogress,
    onfinish,
    embedded = false,
    actions = $bindable(),
  }: {
    bootstrap: OnboardingBootstrap;
    active?: boolean;
    onprogress?: (steps: OnboardingBootstrap['steps']) => void;
    onfinish?: () => void;
    embedded?: boolean;
    actions?: Snippet;
  } = $props();

  function getInitialState(): { current: Step; done: Record<string, boolean> } {
    return {
      current: bootstrap.initialStep === 'products' ? 'shipping' : bootstrap.initialStep,
      done: Object.fromEntries(bootstrap.steps.map((step) => [step.key, step.done])),
    };
  }

  $effect(() => {
    onprogress?.(bootstrap.steps.map((step) => ({ ...step, done: Boolean(done[step.key]) })));
  });

  const initial = getInitialState();
  let current = $state<Step>(initial.current);
  let done = $state<Record<string, boolean>>(initial.done);
  let error = $state('');
  let success = $state('');
  let busy = $state(false);
  let setupKey = $state('');

  function getInitialAddress(): Record<string, string> {
    return { ...bootstrap.address.values };
  }

  function getInitialAccount(): OnboardingBootstrap['account'] {
    return structuredClone(bootstrap.account);
  }

  let address = $state(getInitialAddress());
  let account = $state(getInitialAccount());
  let couriers = $state<OnboardingCourier[]>([]);
  let courierState = $state<SelectionState>({ selection: {}, remembered: {} });
  const prefix = $props.id();
  let courierSearch = $state('');
  let courierLoadError = $state('');
  let couriersLoading = $state(false);
  let courierLoaded = $state(false);
  let courierLoadGeneration = 0;
  let courierLoadController: AbortController | undefined;
  let subdistrictQuery = $state('');
  let subdistricts = $state<Area[]>([]);
  let subdistrictLoading = $state(false);
  let mapElement = $state<HTMLDivElement>();
  let map: L.Map | undefined;
  let marker: L.CircleMarker | undefined;
  let googleSession: MapSession | undefined;
  let mapGeneration = 0;
  let mapReady = $state(false);
  let googleMap = $state(false);
  let searchTimer: ReturnType<typeof setTimeout> | undefined;

  const order: Step[] = ['account', 'address', 'couriers', 'shipping', 'complete'];
  let products = $state(untrack(() => bootstrap.products ? structuredClone(bootstrap.products) : undefined));
  const currentIndex = $derived(order.indexOf(current));
  const accountReady = $derived(Boolean(account.connected || done.account));
  const canSubmitAccount = $derived(Boolean(accountReady || setupKey.trim()));
  const stepTitle = $derived.by(() => {
    switch (current) {
      case 'account':
        return account.title;
      case 'address':
        return bootstrap.address.title;
      case 'couriers':
        return bootstrap.couriers.title;
      case 'shipping':
        return bootstrap.i18n.optionalTitle || 'Additional configuration';
      case 'products':
        return products?.title || '';
      case 'complete':
        return bootstrap.i18n.completeTitle || "You're done";
      default:
        return '';
    }
  });

  const stepDescription = $derived.by(() => {
    switch (current) {
      case 'account':
        return account.description;
      case 'address':
        return bootstrap.address.description;
      case 'couriers':
        return bootstrap.couriers.description;
      case 'shipping':
        return bootstrap.i18n.optionalDescription || 'Optional settings you can review now or manage later.';
      case 'products':
        return products?.description || '';
      case 'complete':
        return bootstrap.i18n.completeDescription || 'KiriminAja is configured. You can now manage shipments from your WordPress dashboard.';
      default:
        return '';
    }
  });

  async function post<T>(
    action: string,
    values: Record<string, string> = {},
    signal?: AbortSignal,
  ): Promise<T> {
    const body = new URLSearchParams({
      action,
      nonce: bootstrap.nonce,
      'data[nonce]': bootstrap.nonce,
    });
    Object.entries(values).forEach(([key, value]) => {
      body.set(key, value);
      body.set(`data[${key}]`, value);
    });
    const response = await fetch(bootstrap.ajaxUrl, {
      method: 'POST',
      signal,
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
      },
      body,
    });
    const payload = (await response.json()) as {
      success?: boolean;
      data?: T & { status?: number; message?: string };
    };
    const raw = payload.data;
    const result =
      raw && typeof raw === 'object' && 'status' in raw && 'data' in raw
        ? (raw as { data: T }).data
        : (raw as T);
    const status =
      raw && typeof raw === 'object' && 'status' in raw
        ? Number((raw as { status?: number }).status)
        : 200;
    if (!response.ok || payload.success === false || !result || status !== 200) {
      const message =
        raw && typeof raw === 'object' && 'message' in raw
          ? String((raw as { message?: string }).message ?? '')
          : '';
      throw new Error(message || bootstrap.i18n.networkError);
    }
    return result;
  }

  function setMessage(message: string, isSuccess = false): void {
    error = isSuccess ? '' : message;
    success = isSuccess ? message : '';
  }

  function canVisit(step: Step): boolean {
    if (step === 'account') return true;
    if (!done.account) return false;
    if (step === 'couriers') return Boolean(done.account);
    if (step === 'shipping') return Boolean(done.address && done.couriers);
    if (step === 'products') return Boolean(done.shipping);
    if (step === 'complete') return Boolean(done.account && done.address && done.couriers);
    return true;
  }

  function go(step: Step): void {
    if (busy) return;
    if (!canVisit(step)) {
      setMessage(
        !done.account ? bootstrap.i18n.accountRequired : bootstrap.i18n.shippingPrerequisite,
      );
      current = !done.account ? 'account' : 'address';
      return;
    }
    if (current === 'address' && step !== 'address') disposeMap();
    current = step;
    setMessage('');
    if (step === 'couriers') void loadCouriers();
  }

  function next(): void {
    if (current === 'complete') return;
    const nextStep = order[Math.min(currentIndex + 1, order.length - 1)];
    go(nextStep);
  }

  function previous(): void {
    if (currentIndex <= 0) return;
    go(order[Math.max(currentIndex - 1, 0)]);
  }

  async function saveAccount(): Promise<void> {
    if (busy) return;
    const key = setupKey.trim();
    if (done.account && !key) {
      next();
      return;
    }
    if (!key) {
      setMessage('Setup key is required.');
      return;
    }
    busy = true;
    resetCouriers();
    try {
      const result = await post<{
        connected?: boolean;
        profile?: OnboardingBootstrap['account']['profile'];
        profileError?: boolean;
      }>('kiriof_store_integration_data', { setup_key: key });
      account = {
        ...account,
        connected: result.connected ?? true,
        profile: result.profile ?? null,
        profileError: result.profileError ?? !result.profile,
      };
      done.account = true;
      setMessage(bootstrap.i18n.accountConnected, true);
      setupKey = '';
      busy = false;
      next();
    } catch (requestError) {
      setMessage(requestError instanceof Error ? requestError.message : bootstrap.i18n.saveFailed);
    } finally {
      busy = false;
    }
  }

  async function disconnect(): Promise<void> {
    if (busy) return;
    if (!window.confirm(bootstrap.i18n.disconnectConfirm)) return;
    busy = true;
    resetCouriers();
    try {
      await post('kiriof_disconnect_integration');
      done.account = false;
      account = { ...account, connected: false, profile: null };
      window.location.reload();
    } catch (requestError) {
      setMessage(
        requestError instanceof Error ? requestError.message : bootstrap.i18n.disconnectFailed,
      );
      busy = false;
    }
  }

  async function searchSubdistrict(value: string): Promise<void> {
    subdistrictQuery = value;
    if (searchTimer) clearTimeout(searchTimer);
    if (value.trim().length < 3) {
      subdistricts = [];
      return;
    }
    searchTimer = setTimeout(async () => {
      subdistrictLoading = true;
      try {
        const body = new URLSearchParams({
          action: 'kiriminaja_subdistrict_search',
          nonce: bootstrap.nonce,
          term: value,
          'data[term]': value,
          'data[search]': value,
        });
        const response = await fetch(bootstrap.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
          },
          body,
        });
        const payload = (await response.json()) as {
          success?: boolean;
          data?: Area[];
        };
        if (!response.ok || payload.success === false) {
          throw new Error(bootstrap.i18n.subdistrictSearchFailed);
        }
        subdistricts = payload.data ?? [];
      } catch (requestError) {
        setMessage(
          requestError instanceof Error
            ? requestError.message
            : bootstrap.i18n.subdistrictSearchFailed,
        );
      } finally {
        subdistrictLoading = false;
      }
    }, 250);
  }

  function selectSubdistrict(area: Area): void {
    const id = String(area.id);
    const label = String(area.text ?? area.label ?? '');
    address.origin_sub_district_id = id;
    address.origin_sub_district_name = label;
    subdistrictQuery = label;
  }

  async function saveAddress(): Promise<void> {
    if (busy) return;
    if (
      Object.values({
        ...address,
        origin_sub_district_name: address.origin_sub_district_name ?? '',
      }).some((value) => !String(value ?? '').trim())
    ) {
      setMessage(bootstrap.i18n.shippingAddressRequired);
      return;
    }
    busy = true;
    try {
      await post('kiriof_store_origin_data', address as Record<string, string>);
      done.address = true;
      setMessage(bootstrap.i18n.addressSaved, true);
      busy = false;
      next();
    } catch (requestError) {
      setMessage(requestError instanceof Error ? requestError.message : bootstrap.i18n.saveFailed);
    } finally {
      busy = false;
    }
  }

  function invalidateCourierCompletion(): void {
    done.couriers = false;
    done.shipping = false;
  }

  function resetCouriers(): void {
    courierLoadController?.abort();
    courierLoadGeneration += 1;
    couriers = [];
    courierState = { selection: {}, remembered: {} };
    courierLoaded = false;
    couriersLoading = false;
    courierLoadError = '';
    invalidateCourierCompletion();
  }

  function changeCourierSelection(next: SelectionState): void {
    if (busy || couriersLoading || !courierLoaded || courierLoadError) return;
    courierState = next;
    invalidateCourierCompletion();
    setMessage('');
  }

  async function loadCouriers(): Promise<void> {
    if (busy || !done.account || couriersLoading || courierLoaded) return;
    const generation = ++courierLoadGeneration;
    courierLoadController?.abort();
    courierLoadController = new AbortController();
    couriersLoading = true;
    courierLoadError = '';
    try {
      const result = await post<CourierPayload>(
        'kiriof_get_courier_whitelist',
        {},
        courierLoadController.signal,
      );
      if (generation !== courierLoadGeneration) return;
      if (!Array.isArray(result.couriers)) throw new Error(bootstrap.i18n.networkError);
      const loaded = initializeSelection(result);
      couriers = loaded.couriers;
      courierState = loaded.state;
      courierLoaded = true;
      setMessage('');
    } catch (requestError) {
      if (generation !== courierLoadGeneration) return;
      courierLoaded = false;
      invalidateCourierCompletion();
      courierLoadError =
        requestError instanceof Error ? requestError.message : bootstrap.i18n.networkError;
      setMessage(courierLoadError);
    } finally {
      if (generation === courierLoadGeneration) couriersLoading = false;
    }
  }

  async function saveCouriers(): Promise<void> {
    if (busy || couriersLoading || !courierLoaded || courierLoadError) return;
    if (!hasSelection(courierState.selection)) {
      setMessage(bootstrap.i18n.courierRequired);
      return;
    }
    busy = true;
    try {
      await post(
        'kiriof_store_courier_whitelist',
        selectionPayload(courierState.selection, couriers),
      );
      done.couriers = true;
      setMessage(bootstrap.i18n.couriersSaved, true);
      busy = false;
      next();
    } catch (requestError) {
      setMessage(requestError instanceof Error ? requestError.message : bootstrap.i18n.saveFailed);
    } finally {
      busy = false;
    }
  }

  async function enableShipping(): Promise<void> {
    if (busy) return;
    if (!done.address || !done.couriers) {
      setMessage(bootstrap.i18n.shippingPrerequisite);
      return;
    }
    busy = true;
    try {
      const result = await post<{ locations_ready?: boolean }>('kiriof_enable_shipping_method');
      if (!result.locations_ready) {
        done.shipping = false;
        setMessage(bootstrap.i18n.shippingLocationsRequired);
        return;
      }
      done.shipping = true;
      setMessage(bootstrap.i18n.shippingChecked || 'Shipping settings checked.', true);
    } catch (requestError) {
      setMessage(requestError instanceof Error ? requestError.message : bootstrap.i18n.saveFailed);
    } finally {
      busy = false;
    }
  }

  async function checkProducts(): Promise<void> {
    if (busy || !products) return;
    busy = true;
    setMessage('');
    try {
      const result = await post<{ ready: boolean; total: number; incomplete: number }>('kiriof_onboarding_product_readiness', {});
      products = { ...products, ...result };
      done.products = result.ready;
    } catch (requestError) {
      setMessage(requestError instanceof Error ? requestError.message : bootstrap.i18n.networkError);
    } finally {
      busy = false;
    }
  }

  async function finishSetup(): Promise<void> {
    if (busy) return;
    busy = true;
    setMessage('');
    try {
      const changed = Object.entries(productDrafts).map(([id, values]) => ({ id: Number(id), values }));
      for (let offset = 0; offset < changed.length; offset += 50) {
        const batch = changed.slice(offset, offset + 50);
        await post('kiriof_onboarding_save_products', { rows: JSON.stringify(batch) });
        const remaining = { ...productDrafts };
        for (const row of batch) delete remaining[row.id];
        productDrafts = remaining;
      }
      await post('kiriof_finish_onboarding', {});
      done.shipping = true;
      done.products = true;
      busy = false;
      go('complete');
    } catch (requestError) {
      setMessage(requestError instanceof Error ? requestError.message : bootstrap.i18n.saveFailed);
    } finally {
      busy = false;
    }
  }

  function disposeMap(): void {
    mapGeneration++;
    mapReady = false;
    googleSession?.dispose();
    googleSession = undefined;
    map?.off();
    map?.remove();
    map = undefined;
    marker = undefined;
  }

  function locate(): void {
    if (googleSession) {
      googleSession.locate();
      return;
    }
    if (!navigator.geolocation) {
      setMessage(bootstrap.i18n.currentLocationUnavailable);
      return;
    }
    const generation = mapGeneration;
    navigator.geolocation.getCurrentPosition(
      (position) => {
        if (generation !== mapGeneration || !map) return;
        const point = {
          lat: position.coords.latitude,
          lng: position.coords.longitude,
        };
        marker?.setLatLng(point);
        map.setView(point, 16);
        address.origin_latitude = point.lat.toFixed(7);
        address.origin_longitude = point.lng.toFixed(7);
        address = { ...address };
      },
      () => {
        if (generation === mapGeneration) setMessage(bootstrap.i18n.currentLocationFailed);
      },
    );
  }

  async function initMap(): Promise<void> {
    disposeMap();
    if (!active || !mapElement || current !== 'address') return;
    const generation = mapGeneration;
    const element = mapElement;
    const latValue = Number(address.origin_latitude);
    const lngValue = Number(address.origin_longitude);
    const lat = address.origin_latitude && Number.isFinite(latValue) ? latValue : -6.2088;
    const lng = address.origin_longitude && Number.isFinite(lngValue) ? lngValue : 106.8456;
    const savedPoint =
      address.origin_latitude &&
      address.origin_longitude &&
      Number.isFinite(latValue) &&
      Number.isFinite(lngValue) &&
      Math.abs(latValue) <= 90 &&
      Math.abs(lngValue) <= 180
        ? { latitude: latValue, longitude: lngValue }
        : null;
    try {
      if (bootstrap.map?.enabled === false) throw new Error('Map unavailable');
      const config = resolveMapConfig(bootstrap.map);
      googleMap = config.provider === 'google';
      if (config.provider === 'google') {
        const [{ loadGoogleMaps }, { createProviderMapSession }] = await Promise.all([
          import('../../buyer/map/google-loader'),
          import('../../buyer/map/providers'),
        ]);
        if (generation !== mapGeneration || element !== mapElement || current !== 'address') return;
        const google = await loadGoogleMaps(config.apiKey);
        if (generation !== mapGeneration || element !== mapElement || current !== 'address') return;
        const session = await createProviderMapSession({
          ...config,
          google,
          node: element,
          defaultCenter: [lat, lng],
          initial: savedPoint,
          geolocation: navigator.geolocation,
          onSelect: (point) => {
            if (generation !== mapGeneration || !point) return false;
            address.origin_latitude = point.latitude;
            address.origin_longitude = point.longitude;
            address = { ...address };
          },
          onError: (code) => {
            if (generation === mapGeneration)
              setMessage(
                code === 'permission'
                  ? bootstrap.i18n.currentLocationUnavailable
                  : code === 'location'
                    ? bootstrap.i18n.currentLocationFailed
                    : bootstrap.i18n.networkError,
              );
          },
        });
        if (generation !== mapGeneration || element !== mapElement || current !== 'address') {
          session.dispose();
          return;
        }
        googleSession = session;
        mapReady = session.isAvailable();
        return;
      }
      const L = preloadedLeaflet();
      if (!L) throw new Error('Map unavailable');
      map = L.map(element).setView([lat, lng], 15);
      L.tileLayer(config.tiles, {
        maxZoom: 19,
        attribution: config.attribution,
      }).addTo(map);
      marker = L.circleMarker([lat, lng], {
        radius: 8,
        color: 'var(--primary)',
        fillColor: 'var(--primary)',
        fillOpacity: 0.85,
      }).addTo(map);
      map.on('click', (event) => {
        if (generation !== mapGeneration) return;
        marker?.setLatLng(event.latlng);
        map?.setView(event.latlng, 16);
        address.origin_latitude = event.latlng.lat.toFixed(7);
        address.origin_longitude = event.latlng.lng.toFixed(7);
        address = { ...address };
      });
      address.origin_latitude = lat.toFixed(7);
      address.origin_longitude = lng.toFixed(7);
      address = { ...address };
      mapReady = true;
      setTimeout(() => {
        if (generation === mapGeneration) map?.invalidateSize();
      }, 150);
    } catch {
      if (generation === mapGeneration) setMessage(bootstrap.i18n.networkError);
    }
  }

  $effect(() => {
    if (active && current === 'address' && mapElement) {
      const timer = setTimeout(initMap, 50);
      return () => { clearTimeout(timer); disposeMap(); };
    }
  });

  $effect(() => { actions = navigationActions; });

  onMount(() => {
    if (current === 'couriers') void loadCouriers();
  });

  onDestroy(() => {
    courierLoadController?.abort();
    courierLoadGeneration += 1;
    if (searchTimer) clearTimeout(searchTimer);
    disposeMap();
  });
</script>

<div class="kiriof-onboarding-app w-full min-w-0">
  <div class="w-full min-w-0">
    <Section heading={stepTitle} subheading={stepDescription}>
      {#snippet supplemental()}
        <span class="flex items-center gap-2" role="status">
          {#if current === 'shipping'}<Badge>{bootstrap.i18n.optionalLabel || 'Optional'}</Badge>{/if}
          <Badge>{(bootstrap.i18n.stepProgress || '%1$d of %2$d').replace('%1$d', String(currentIndex + 1)).replace('%2$d', String(order.length))}</Badge></span>
      {/snippet}
      {#snippet graphic()}
        <Icon>
          {#if current === 'account'}
            <Plug />
          {:else if current === 'address'}
            <MapPin />
          {:else if current === 'products'}
            <Package />
          {:else if current === 'couriers' || current === 'shipping'}
            <Truck />
          {:else}
            <CircleCheck />
          {/if}
        </Icon>
      {/snippet}

      <!-- Feedback Alerts -->
      {#if error && !(current === 'couriers' && courierLoadError)}
        <div class="shrink-0 pb-2">
          <Banner tone="critical" heading="Unable to continue" icon={CircleAlert}>
            {error}
          </Banner>
        </div>
      {/if}
      {#if success}
        <div class="shrink-0 pb-2">
          <Banner tone="success" heading="Saved" icon={CircleCheck}>
            {success}
          </Banner>
        </div>
      {/if}

      <!-- Step Content Panels (scrollable internally if viewport is small) -->
      <div class="min-w-0">
        {#if current === 'account'}
          {#if accountReady}
            <Section
              heading={account.profile?.name || 'KiriminAja account connected'}
              subheading={account.profile?.email || (account.profileError
                ? 'The account is connected. Profile details are temporarily unavailable.'
                : 'Your setup key is active and this store can continue onboarding.')}
            >
              {#snippet graphic()}<Icon><Plug /></Icon>{/snippet}
              {#snippet accessory()}<Badge tone="success">Connected</Badge>{/snippet}
              {#snippet secondaryActions()}
                <Button variant="secondary" tone="critical" onclick={disconnect} disabled={busy}>
                  {account.i18n.disconnect}
                </Button>
              {/snippet}
            </Section>
          {:else}
            <Stack gap="base">
              <PasswordField
                id="setup-key"
                label={account.i18n.setupKey}
                bind:value={setupKey}
                placeholder={account.i18n.setupKeyPlaceholder}
                autocomplete="off"
              >
                {#snippet details()}
                  {account.i18n.findKey}
                  <a
                    href={account.helpUrl}
                    target="_blank"
                    rel="noreferrer"
                    class="inline-flex items-center gap-0.5 text-primary hover:underline"
                  >
                    {account.i18n.learnHow}
                    <IconExternalLink class="inline h-3 w-3" />
                  </a>
                {/snippet}
              </PasswordField>
            </Stack>
          {/if}
        {:else if current === 'address'}
          <fieldset class="m-0 min-w-0 border-0 p-0">
            <legend class="sr-only">{bootstrap.address.title}</legend>
            <Stack gap="small">
              <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                <TextField
                  id="origin-name"
                  label={bootstrap.address.i18n.senderName}
                  bind:value={address.origin_name}
                />
                <TextField
                  id="origin-phone"
                  label={bootstrap.address.i18n.senderPhone}
                  bind:value={address.origin_phone}
                />
              </div>

              <TextArea
                id="origin-address"
                label={bootstrap.address.i18n.address}
                bind:value={address.origin_address}
                rows={3}
              />

              <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                <TextField
                  id="origin-zip"
                  label={bootstrap.address.i18n.zipcode}
                  bind:value={address.origin_zip_code}
                />
                <DeferredStep
                  compact
                  load={loadSubdistrictCombobox}
                  i18n={bootstrap.address.i18n}
                >
                  {#snippet children(loaded)}
                    <loaded.default
                      label={bootstrap.address.i18n.subdistrict}
                      value={subdistrictQuery || address.origin_sub_district_name || ''}
                      areas={subdistricts}
                      loading={subdistrictLoading}
                      placeholder={bootstrap.address.i18n.searchSubdistrict}
                      loadingText={bootstrap.i18n.subdistrictLoading}
                      noResultsText={bootstrap.i18n.subdistrictNoResults}
                      typeMoreText={bootstrap.i18n.subdistrictTypeMore}
                      onSearch={searchSubdistrict}
                      onSelect={selectSubdistrict}
                    />
                  {/snippet}
                </DeferredStep>
              </div>
            </Stack>
          </fieldset>

          <Box paddingBlock="base"><Divider /></Box>

          <div class="space-y-1.5">
            <div class="relative isolate overflow-hidden rounded-lg border border-border">
              <!-- svelte-ignore a11y_no_noninteractive_tabindex (Map keyboard controls.) -->
              <div
                bind:this={mapElement}
                class="kiriof-map h-40 sm:h-44 w-full"
                role="region"
                tabindex="0"
                aria-label={bootstrap.address.i18n.mapHelp}
              ></div>
              {#if googleMap && mapReady}
                <span
                  class="pointer-events-none absolute left-1/2 top-1/2 z-10 -translate-x-1/2 -translate-y-1/2 text-2xl text-primary"
                  aria-hidden="true"
                >
                  ●
                </span>
              {/if}
              <div class="absolute right-2 top-2 z-10">
                <Button
                  variant="secondary"
                  type="button"
                  disabled={!mapReady}
                  onclick={locate}
                  accessibilityLabel={bootstrap.i18n.currentLocation}
                  icon={WoopifyCurrentLocation}
                />
              </div>
            </div>
            <Stack direction="inline" justifyContent="space-between" gap="small">
              <Text color="subdued" fontSize="small">{bootstrap.address.i18n.mapHelp}</Text>
              <Text color="subdued" fontSize="small" fontVariantNumeric="tabular-nums">
                {address.origin_latitude
                  ? `${Number(address.origin_latitude).toFixed(4)}, ${Number(address.origin_longitude).toFixed(4)}`
                  : ''}
              </Text>
            </Stack>
          </div>
        {:else if current === 'couriers'}
          {#if couriersLoading}
            <div
              class="flex min-h-40 flex-col items-center justify-center gap-3 text-sm text-muted-foreground"
              role="status"
              aria-live="polite"
            >
              <Spinner accessibilityLabel={bootstrap.couriers.i18n.loading || 'Loading couriers…'} />
              <span>
                {bootstrap.couriers.i18n.loading || 'Loading couriers…'}
              </span>
            </div>
          {:else if courierLoadError}
            <Banner tone="critical" icon={CircleAlert}>
              {courierLoadError}
              {#snippet secondaryActions()}
                <Button variant="secondary" onclick={loadCouriers} disabled={busy} icon={WoopifyRefresh}>
                  {bootstrap.couriers.i18n.retry || 'Retry'}
                </Button>
              {/snippet}
            </Banner>
          {:else if couriers.length === 0}
            <div class="py-8 text-center text-sm text-muted-foreground">
              <p>
                {bootstrap.couriers.i18n.empty || 'No courier services are available.'}
              </p>
            </div>
          {:else}
            <DeferredStep load={loadCourierPicker} i18n={bootstrap.couriers.i18n}>
              {#snippet children(loaded)}
                <loaded.default
                  {couriers}
                  compact
                  bind:search={courierSearch}
                  state={courierState}
                  i18n={bootstrap.couriers.i18n}
                  disabled={busy || couriersLoading || !courierLoaded}
                  onChange={changeCourierSelection}
                />
              {/snippet}
            </DeferredStep>
          {/if}
        {:else if current === 'shipping'}
          <div class="space-y-3">
            <Section heading={bootstrap.shipping.i18n.methodTitle} subheading={bootstrap.shipping.i18n.methodDescription}>
              {#snippet graphic()}
                <Icon>
                  {#if bootstrap.shipping.shippingReady || done.shipping}<CircleCheck />{:else}<Circle />{/if}
                </Icon>
              {/snippet}
            </Section>

            <Section heading={bootstrap.shipping.i18n.locationsTitle} subheading={bootstrap.shipping.i18n.locationsDescription}>
              {#snippet graphic()}
                <Icon>
                  {#if bootstrap.shipping.locationsReady}<CircleCheck />{:else}<Circle />{/if}
                </Icon>
              {/snippet}
            </Section>
          </div>

          <div class="pt-2">
            <Button onclick={enableShipping} disabled={busy} loading={busy} variant="secondary">
              {bootstrap.i18n.checkShipping || 'Check shipping settings'}
            </Button>
          </div>
          <div class="pt-2">
            <a
              href={bootstrap.shipping.settingsUrl || bootstrap.shippingUrl}
              target="_blank"
              rel="noopener noreferrer"
              class="inline-flex items-center gap-1.5 text-xs font-medium text-primary hover:underline"
            >
              <span>{bootstrap.shipping.i18n.openSettings}</span>
              <IconExternalLink class="h-3.5 w-3.5" />
            </a>
          </div>
          {#if products}
            <Divider />
            <Section heading={products.title} subheading={products.description}>
          <div class="flex flex-col gap-4">
            <Banner tone={products.ready ? 'success' : 'warning'}>
              {products.total === 0 ? products.i18n.empty : products.ready ? products.i18n.ready : products.i18n.pending}
              {#snippet secondaryActions()}
                <Badge>{products?.incomplete} / {products?.total}</Badge>
              {/snippet}
            </Banner>
            <DeferredStep load={loadProductEditor} i18n={bootstrap.couriers.i18n}>
              {#snippet children(loaded)}
                <loaded.default request={post} bind:drafts={productDrafts} {busy} i18n={products?.editorI18n ?? {}} />
              {/snippet}
            </DeferredStep>
          </div>
              <Button onclick={checkProducts} disabled={busy} loading={busy} variant="secondary">
                {products.i18n.checkAgain}
              </Button>
            </Section>
          {/if}
        {/if}
      </div>

    </Section>
    {#if !embedded}
      <div class="mt-4 flex flex-wrap justify-end gap-2">{@render navigationActions()}</div>
    {/if}
  </div>
</div>

      {#snippet secondaryActions()}
        {#if currentIndex > 0 && current !== 'complete'}
          <Button variant="secondary" onclick={previous} disabled={busy} icon={WoopifyChevronLeft}>
            <span>{bootstrap.i18n.back || 'Back'}</span>
          </Button>
        {/if}
      {/snippet}

      {#snippet primaryAction()}
        {#if current === 'account'}
          <Button onclick={saveAccount} disabled={busy || !canSubmitAccount} variant="primary" loading={busy} icon={WoopifyChevronRight}>
            {#if busy}
              <span>Connecting…</span>
            {:else}
              <span>
                {accountReady ? bootstrap.i18n.continue || 'Continue' : 'Connect account'}
              </span>
            {/if}
          </Button>
        {:else if current === 'address'}
          <Button onclick={saveAddress} disabled={busy} variant="primary" loading={busy} icon={WoopifyChevronRight}>
            {#if busy}
              <span>Saving…</span>
            {:else}
              <span>{bootstrap.i18n.continue || 'Continue'}</span>
            {/if}
          </Button>
        {:else if current === 'couriers'}
          <Button
            onclick={saveCouriers}
            disabled={busy ||
              couriersLoading ||
              !courierLoaded ||
              Boolean(courierLoadError) ||
              !hasSelection(courierState.selection)}
            variant="primary"
            loading={busy}
            icon={WoopifyChevronRight}
          >
            {#if busy}
              <span>Saving…</span>
            {:else}
              <span>{bootstrap.i18n.continue || 'Continue'}</span>
            {/if}
          </Button>
        {:else if current === 'shipping'}
          <Button onclick={finishSetup} disabled={busy} variant="primary" loading={busy} icon={WoopifyChevronRight}>
            {bootstrap.i18n.finish || 'Finish setup'}
          </Button>
        {:else}
          <Button
            onclick={onfinish}
            href={onfinish ? undefined : bootstrap.dashboardUrl || 'admin.php?page=kiriminaja-transaction'}
            variant="primary"
          >
            {bootstrap.i18n.dashboard || 'Go to KiriminAja'}
          </Button>
        {/if}
      {/snippet}

{#snippet navigationActions()}
  {@render secondaryActions()}
  {@render primaryAction()}
{/snippet}
