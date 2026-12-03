<script lang="ts">
  import { Check, ChevronDown, ChevronUp } from '@lucide/svelte';
  import { Badge, Button, ButtonGroup, Divider, SearchField, Section, Switch, Stack, Text, EmptyState } from '@yan-ad/woopify';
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
        {@const available = supported.filter((courier) => courierDeliveryType(courier) === type)}
        {@const enabled = available.filter((courier) => courierSelection(courier, selectionState.selection).checked).length}
        <Button
          variant="secondary"
          icon={deliveryType === type ? Check : undefined}
          accessibilityLabel={`${type === 'express' ? (i18n.express ?? 'Express') : (i18n.instant ?? 'Instant')}: ${supported.filter((courier) => courierDeliveryType(courier) === type).length}`}
          onclick={() => { deliveryType = type; }}
        >
          {type === 'express' ? (i18n.express ?? 'Express') : (i18n.instant ?? 'Instant')}
          ({enabled} / {available.length})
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
  <Section
    padding="none"
    heading={deliveryType === 'express' ? (i18n.domestic ?? 'Domestic') : (i18n.instantDelivery ?? 'Instant Delivery')}
  >
    {#snippet accessory()}
      <Text>{(i18n.activeTotal ?? '%1$s Active / %2$s Total').replace('%1$s', String(courierCount)).replace('%2$s', String(rows.length))}</Text>
    {/snippet}
    {#snippet secondaryActions()}
      <ButtonGroup gap="none">
        <Button variant="tertiary" disabled={disabled || !canEnable} onclick={() => setAll(true)}>{i18n.turnAllOn ?? 'Turn all on'}</Button>
        <Button variant="tertiary" tone="critical" disabled={disabled || courierCount === 0} onclick={() => setAll(false)}>{i18n.turnAllOff ?? 'Turn all off'}</Button>
      </ButtonGroup>
    {/snippet}
    <Stack direction="block" gap="none">
    {#if courierCount === 0}
      <p class="!m-0 px-4 pb-3 text-xs text-muted-foreground" role="status">
        {i18n.noSelectionHint ?? 'No courier services are enabled. Customers cannot use KiriminAja shipping until you enable a service.'}
      </p>
    {/if}
    {#each visibleRows as { courier, status } (courier.code)}
      {@const open = expanded.includes(courier.code)}
      <Divider marginInline="none" />
      <div class={compact ? 'min-w-0 px-3 py-3' : 'min-w-0 px-4 py-3'}>
        <div class="!flex min-w-0 items-center gap-3">
          <CourierLogo code={courier.code} name={courier.name} />
          <div class="min-w-0 flex-1">
            <h3 class="!m-0 break-words !text-sm font-semibold text-foreground">
              <label for={`${prefix}-toggle-${courier.code}`} class="cursor-pointer">{courier.name}</label>
            </h3>
            <Text tone={status.count === 0 ? 'critical' : status.count < courier.services.length ? 'warning' : 'auto'}>
              {status.count === 0
                ? (i18n.allServicesOff ?? 'All services off')
                : status.count === courier.services.length
                  ? (i18n.allServicesOn ?? 'All %s services on').replace('%s', String(courier.services.length))
                  : (i18n.partialServicesOn ?? '%1$s of %2$s services on').replace('%1$s', String(status.count)).replace('%2$s', String(courier.services.length))}
            </Text>
          </div>
          <div class="hidden min-w-0 flex-wrap justify-end gap-1 sm:!flex">
            {#each courier.services.slice(0, 3) as service (service.code)}
              <Badge>{service.code === '*' ? (i18n.allServices ?? service.name) : service.name}</Badge>
            {/each}
            {#if courier.services.length > 3}<Badge>+{courier.services.length - 3}</Badge>{/if}
            {#if courier.unavailable}<Badge>{i18n.unavailable ?? 'Unavailable'}</Badge>{/if}
          </div>
          {#if courier.services.length > 1}
          <Button
            variant="tertiary"
            icon={open ? ChevronUp : ChevronDown}
            accessibilityLabel={(open ? (i18n.hideCourierServices ?? 'Hide %s services') : (i18n.showCourierServices ?? 'Show %s services')).replace('%s', courier.name)}
            onclick={() => toggleExpanded(courier.code)}
          />
          {/if}
          <Switch
            id={`${prefix}-toggle-${courier.code}`}
            bind:checked={() => status.checked, (checked) => {
              if (!disabled) onChange(toggleCourier(selectionState, courier, checked));
            }}
            disabled={disabled || (!courier.services.some((service) => !service.unavailable) && !status.checked)}
            accessibilityLabel={(i18n.enableCourier ?? 'Enable %s services').replace('%s', courier.name)}
          />

        </div>
        {#if open && courier.services.length > 1}
          <div class="mt-4 ml-[76px] grid min-w-0 grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
            {#each courier.services as service, serviceIndex (service.code)}
              {@const selected = (selectionState.selection[courier.code] ?? []).includes(service.code)}
              <div class="flex min-w-0 items-center gap-3">
                <Switch
                  id={`${prefix}-service-${courier.code}-${serviceIndex}`}
                  bind:checked={() => selected, (checked) => {
                    if (!disabled) onChange(toggleService(selectionState, courier, service.code, checked));
                  }}
                  disabled={disabled || (service.unavailable && !selected)}
                  accessibilityLabel={(i18n.enableService ?? 'Enable %1$s for %2$s').replace('%1$s', service.name).replace('%2$s', courier.name)}
                />
                <label
                  for={`${prefix}-service-${courier.code}-${serviceIndex}`}
                  class="!flex min-w-0 flex-1 cursor-pointer flex-wrap items-center gap-2 text-sm text-foreground"
                >
                  <span class="break-words">{service.code === '*' ? (i18n.allServices ?? service.name) : service.name}</span>
                  {#if service.code !== '*'}<Badge>{service.code}</Badge>{/if}
                  {#if service.unavailable}<Badge>{i18n.unavailable ?? 'Unavailable'}</Badge>{/if}
                </label>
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
      <Divider marginInline="none" />
      <EmptyState heading={i18n.noCouriersFound ?? 'No couriers found'}>
        {#snippet subheading()}{i18n.noCouriersFoundDescription ?? 'Try another courier or service name.'}{/snippet}
        {#snippet secondaryActions()}
          {#if search}<Button variant="secondary" onclick={() => { search = ''; }}>{i18n.resetCourierFilters ?? 'Reset filters'}</Button>{/if}
        {/snippet}
      </EmptyState>
    {/each}
    {#if hasUnavailable}
      <Divider />
      <EmptyState heading={i18n.unavailable ?? 'Unavailable services'}>
        {#snippet subheading()}{i18n.unavailableHint ?? 'Unavailable services are saved choices no longer listed by the courier. You can keep or remove them; they do not guarantee a shipping rate.'}{/snippet}
      </EmptyState>
    {/if}
    </Stack>
  </Section>
</div>
