<script lang="ts">
  import { CircleAlert, Package, PackageCheck, PackageX, Truck } from '@lucide/svelte';
  import { onMount, untrack } from 'svelte';
  import { Button, Section, Spinner } from '@yan-ad/woopify';
  import PeriodFilter from './PeriodFilter.svelte';
  import { createWidget } from './widget.svelte';
  import type { HomeBootstrap } from './types';

  let { bootstrap }: { bootstrap: HomeBootstrap } = $props();
  const i18n = $derived(bootstrap.i18n);
  const widget = untrack(() => createWidget('overview', bootstrap, 'created_at'));

  const cards = $derived([
    { key: 'total', label: i18n.totalOrder, icon: Package },
    { key: 'onDelivery', label: i18n.onDelivery, icon: Truck },
    { key: 'delivered', label: i18n.delivered, icon: PackageCheck },
    { key: 'returned', label: i18n.returned, icon: PackageX },
    { key: 'problem', label: i18n.problem, icon: CircleAlert },
  ] as const);

  const dateTypes = $derived([
    { value: 'created_at', label: i18n.createdAt },
    { value: 'request_pickup_at', label: i18n.pickupRequest },
    { value: 'shipped_at', label: i18n.shipped },
    { value: 'finished_at', label: i18n.finished },
  ]);

  onMount(() => widget.abort);
</script>

<div class="flex flex-wrap items-center justify-between gap-2">
  <h2 class="m-0 text-sm font-semibold">{i18n.overview}</h2>
  <PeriodFilter
    label={i18n.overview}
    period={widget.period}
    disabled={widget.loading}
    types={dateTypes}
    {i18n}
    timeZone={bootstrap.timeZone}
    onChange={(period) => void widget.load(period)}
  />
</div>

{#if !widget.data && !widget.loading}
  <Section accessibilityLabel={i18n.overview}>
    <p class="m-0" role="alert">{i18n.loadError}</p>
    <Button variant="secondary" onclick={() => void widget.load()}>{i18n.retry}</Button>
  </Section>
{:else}
  <div class="grid grid-cols-2 gap-2 md:grid-cols-5">
    {#each cards as card (card.key)}
      <Section accessibilityLabel={card.label}>
        <div class="flex items-center gap-2">
          <card.icon class="size-4 shrink-0" aria-hidden="true" />
          <span>{card.label}</span>
        </div>
        <div class="mt-3 flex min-h-6 items-center text-base font-semibold">
          {#if widget.loading || !widget.data}
            <Spinner accessibilityLabel={i18n.loading} />
          {:else}
            {widget.data[card.key].toLocaleString('id-ID')}
          {/if}
        </div>
      </Section>
    {/each}
  </div>
{/if}
