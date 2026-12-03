<script lang="ts">
  import { ChevronDown, ChevronUp } from '@lucide/svelte';
  import { Badge, Button, ButtonGroup, Divider, SearchField, Section, Switch } from '@yan-ad/woopify';
  import CourierLogo from '$lib/ui/CourierLogo.svelte';
  import {
    courierDeliveryType,
    courierSelection,
    matchesCourierSearch,
    setAllServices,
    sortCouriersByName,
    supportedCourier,
    toggleCourier,
    toggleService,
    type Courier,
    type DeliveryType,
    type SelectionState,
  } from '$lib/couriers/selection';

  let {
    couriers,
    state: selectionState,
    disabled = false,
    compact = false,
    search = $bindable(''),
    showSearch = true,
    onChange,
    i18n,
  }: {
    couriers: Courier[];
    state: SelectionState;
    disabled?: boolean;
    compact?: boolean;
    search?: string;
    showSearch?: boolean;
    onChange: (next: SelectionState) => void;
    i18n: Partial<Record<string, string>>;
  } = $props();

  const prefix = $props.id();
  let deliveryType = $state<DeliveryType>('express');
  let expanded = $state<string[]>([]);
  const supported = $derived(sortCouriersByName(couriers.filter(supportedCourier)));
  const deliveryTypes: DeliveryType[] = ['express', 'instant'];
  const typeCouriers = $derived(
    supported.filter((courier) => courierDeliveryType(courier) === deliveryType),
  );
  const rows = $derived(
    typeCouriers.map((courier) => ({
      courier,
      status: courierSelection(courier, selectionState.selection),
    })),
  );
  const visibleRows = $derived(rows.filter(({ courier }) => matchesCourierSearch(courier, search)));
  const courierCount = $derived(rows.filter(({ status }) => status.checked).length);
  const serviceCount = $derived(rows.reduce((total, { status }) => total + status.count, 0));
  const canEnable = $derived(typeCouriers.some((courier) => courier.services.some(
    (service) => !service.unavailable && !(selectionState.selection[courier.code] ?? []).includes(service.code),
  )));
  const hasUnavailable = $derived(typeCouriers.some(
    (courier) => courier.unavailable || courier.services.some((service) => service.unavailable),
  ));

  function setAll(enabled: boolean): void {
    if (!disabled) onChange(setAllServices(selectionState, typeCouriers, enabled));
  }

  function toggleExpanded(code: string): void {
    expanded = expanded.includes(code)
      ? expanded.filter((value) => value !== code)
      : [...expanded, code];
  }
</script>

<div class="kiriof-shadcn !grid min-w-0 gap-3" aria-busy={disabled}>
  <div class="!flex min-w-0 flex-wrap items-center justify-between gap-3">
    <ButtonGroup gap="none" accessibilityLabel={i18n.deliveryType ?? 'Delivery type'}>
      {#each deliveryTypes as type}
        <Button
          variant={deliveryType === type ? 'primary' : 'secondary'}
          accessibilityLabel={`${type === 'express' ? (i18n.express ?? 'Express') : (i18n.instant ?? 'Instant')}: ${supported.filter((courier) => courierDeliveryType(courier) === type).length}`}
          onclick={() => { deliveryType = type; }}
        >
          {type === 'express' ? (i18n.express ?? 'Express') : (i18n.instant ?? 'Instant')}
          <Badge>{supported.filter((courier) => courierDeliveryType(courier) === type).length}</Badge>
        </Button>
      {/each}
    </ButtonGroup>
    {#if showSearch}
      <div class="w-full min-w-0 sm:w-64">
        <SearchField
          id={`${prefix}-search`}
          bind:value={search}
          accessibilityLabel={i18n.searchCouriers ?? 'Search couriers or services'}
          placeholder={i18n.searchCouriers ?? 'Search couriers or services'}
        />
      </div>
    {/if}
  </div>
  <Section padding="none">
    <div class="!flex flex-wrap items-center justify-between gap-3 px-4 py-3">
      <div class="!grid gap-1">
        <h2 class="!m-0 !text-sm font-semibold text-foreground">
          {deliveryType === 'express' ? (i18n.domesticDelivery ?? 'Domestic Delivery') : (i18n.instantDelivery ?? 'Instant Delivery')}
        </h2>
        <p class="!m-0 text-xs text-muted-foreground">
          {(i18n.activeTotal ?? '%1$s Active / %2$s Total')
            .replace('%1$s', String(courierCount))
            .replace('%2$s', String(rows.length))}
          · {(i18n.selectedServices ?? '%s services enabled').replace('%s', String(serviceCount))}
        </p>
      </div>
      <ButtonGroup gap="none">
        <Button variant="tertiary" disabled={disabled || !canEnable} onclick={() => setAll(true)}>
          {i18n.turnAllOn ?? 'Turn all on'}
        </Button>
        <Button variant="tertiary" disabled={disabled || courierCount === 0} onclick={() => setAll(false)}>
          {i18n.turnAllOff ?? 'Turn all off'}
        </Button>
      </ButtonGroup>
    </div>
    {#if courierCount === 0}
      <p class="!m-0 px-4 pb-3 text-xs text-muted-foreground" role="status">
        {i18n.noSelectionHint ?? 'No courier services are enabled. Customers cannot use KiriminAja shipping until you enable a service.'}
      </p>
    {/if}
    {#each visibleRows as { courier, status } (courier.code)}
      {@const open = expanded.includes(courier.code)}
      {@const selectedServices = courier.services.filter((service) => (selectionState.selection[courier.code] ?? []).includes(service.code))}
      <Divider />
      <div class={compact ? 'min-w-0 px-3 py-3' : 'min-w-0 px-4 py-3'}>
        <div class="!flex min-w-0 items-center gap-3">
          <CourierLogo code={courier.code} name={courier.name} />
          <div class="min-w-0 flex-1">
            <h3 class="!m-0 break-words !text-sm font-semibold text-foreground">
              <label for={`${prefix}-toggle-${courier.code}`} class="cursor-pointer">{courier.name}</label>
            </h3>
            <p class="!m-0 text-xs text-muted-foreground">
              {(i18n.serviceCount ?? '%1$s of %2$s enabled')
                .replace('%1$s', String(status.count))
                .replace('%2$s', String(courier.services.length))}
            </p>
          </div>
          <div class="hidden min-w-0 flex-wrap justify-end gap-1 sm:!flex">
            {#each selectedServices.slice(0, 3) as service (service.code)}
              <Badge>{service.code === '*' ? (i18n.allServices ?? service.name) : service.code}</Badge>
            {/each}
            {#if selectedServices.length > 3}<Badge>+{selectedServices.length - 3}</Badge>{/if}
            {#if courier.unavailable}<Badge>{i18n.unavailable ?? 'Unavailable'}</Badge>{/if}
          </div>
          <Switch
            id={`${prefix}-toggle-${courier.code}`}
            bind:checked={() => status.checked, (checked) => {
              if (!disabled) onChange(toggleCourier(selectionState, courier, checked));
            }}
            disabled={disabled || (!courier.services.some((service) => !service.unavailable) && !status.checked)}
            accessibilityLabel={(i18n.enableCourier ?? 'Enable %s services').replace('%s', courier.name)}
          />
          <Button
            variant="tertiary"
            icon={open ? ChevronUp : ChevronDown}
            accessibilityLabel={(open ? (i18n.hideCourierServices ?? 'Hide %s services') : (i18n.showCourierServices ?? 'Show %s services')).replace('%s', courier.name)}
            onclick={() => toggleExpanded(courier.code)}
          />
        </div>
        {#if open}
          <div class="mt-3 !grid min-w-0 grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
            {#each courier.services as service, serviceIndex (service.code)}
              {@const selected = (selectionState.selection[courier.code] ?? []).includes(service.code)}
              <div class="!flex min-w-0 items-center justify-between gap-3">
                <label
                  for={`${prefix}-service-${courier.code}-${serviceIndex}`}
                  class="!flex min-w-0 flex-1 cursor-pointer flex-wrap items-center gap-2 text-sm text-foreground"
                >
                  <span class="break-words">{service.code === '*' ? (i18n.allServices ?? service.name) : service.name}</span>
                  {#if service.code !== '*'}<Badge>{service.code}</Badge>{/if}
                  {#if service.unavailable}<Badge>{i18n.unavailable ?? 'Unavailable'}</Badge>{/if}
                </label>
                <Switch
                  id={`${prefix}-service-${courier.code}-${serviceIndex}`}
                  bind:checked={() => selected, (checked) => {
                    if (!disabled) onChange(toggleService(selectionState, courier, service.code, checked));
                  }}
                  disabled={disabled || (service.unavailable && !selected)}
                  accessibilityLabel={(i18n.enableService ?? 'Enable %1$s for %2$s').replace('%1$s', service.name).replace('%2$s', courier.name)}
                />
              </div>
            {:else}
              <p class="!m-0 text-xs text-muted-foreground sm:col-span-2">
                {i18n.instantServicesMissing ?? 'Service details are unavailable for this courier. Refresh courier data or contact support before enabling it.'}
              </p>
            {/each}
          </div>
        {/if}
      </div>
    {:else}
      <Divider />
      <div class="!grid justify-items-center gap-2 px-4 py-8 text-center" role="status">
        <p class="!m-0 text-sm font-semibold text-foreground">{i18n.noCouriersFound ?? 'No couriers found'}</p>
        <p class="!m-0 text-xs text-muted-foreground">{i18n.noCouriersFoundDescription ?? 'Try another courier or service name.'}</p>
        {#if search}<Button variant="secondary" onclick={() => { search = ''; }}>{i18n.resetCourierFilters ?? 'Reset filters'}</Button>{/if}
      </div>
    {/each}
    {#if hasUnavailable}
      <Divider />
      <p class="!m-0 px-4 py-3 text-xs text-muted-foreground">
        {i18n.unavailableHint ?? 'Unavailable services are saved choices no longer listed by the courier. You can keep or remove them; they do not guarantee a shipping rate.'}
      </p>
    {/if}
  </Section>
</div>
