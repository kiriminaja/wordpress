<script lang="ts">
  import { onMount, untrack } from 'svelte';
  import { Badge, Page } from '@yan-ad/woopify';
  import AboutCard from './AboutCard.svelte';
  import CourierLogo from '$lib/ui/CourierLogo.svelte';
  import CreditCard from './CreditCard.svelte';
  import LogisticOverview from './LogisticOverview.svelte';
  import RankTable from './RankTable.svelte';
  import { createWidget } from './widget.svelte';
  import type { HomeBootstrap, HomeCourier, HomeProduct } from './types';

  let { bootstrap }: { bootstrap: HomeBootstrap } = $props();
  const i18n = $derived(bootstrap.i18n);
  const products = untrack(() => createWidget('products', bootstrap, 'created_at'));
  const couriers = untrack(() => createWidget('couriers', bootstrap, 'shipped_at'));

  const number = (value: number) => value.toLocaleString('id-ID');
  const percentage = (part: number, total: number) => `${Math.round((part / total) * 1000) / 10}%`;

  onMount(() => () => {
    products.abort();
    couriers.abort();
  });
</script>

{#snippet productRow(product: HomeProduct)}
  <td class="px-4 py-2">
    <div class="flex items-center gap-3">
      <img src={product.image} alt="" class="size-10 shrink-0 rounded border border-border object-cover" loading="lazy" />
      <div class="min-w-0">
        <div class="font-semibold">{product.name}</div>
        <div class="text-muted-foreground">{product.sku}</div>
      </div>
    </div>
  </td>
  <td class="px-4 py-2">{number(product.sold)}</td>
{/snippet}

{#snippet courierRow(courier: HomeCourier)}
  <td class="px-4 py-2">
    <div class="flex items-center gap-3">
      <CourierLogo code={courier.code} name={courier.name} />
      <div>
        <div class="font-semibold">{courier.name}</div>
        <div class="text-muted-foreground">{courier.code}</div>
      </div>
    </div>
  </td>
  <td class="px-4 py-2">{number(courier.shipped)}</td>
  <td class="px-4 py-2">
    <span class="mr-2">{number(courier.delivered)}</span>
    {#if courier.delivered > 0}
      <Badge tone="success">{percentage(courier.delivered, courier.shipped)}</Badge>
    {/if}
  </td>
  <td class="px-4 py-2">
    <span class="mr-2">{number(courier.returned)}</span>
    {#if courier.returned > 0}
      <Badge tone="critical">{percentage(courier.returned, courier.shipped)}</Badge>
    {/if}
  </td>
{/snippet}

<Page heading={bootstrap.toolbar.title} inlineSize="large">
  <div class="flex flex-col gap-3">
    <div class="grid grid-cols-1 items-stretch gap-3 {bootstrap.credit ? 'lg:grid-cols-2' : ''}">
      {#if bootstrap.credit}
        <div class="flex min-w-0 flex-col *:flex *:flex-col [&>section>div]:flex! [&>section>div]:flex-1 [&>section>div]:flex-col"><CreditCard {bootstrap} /></div>
      {/if}
      <div class="flex min-w-0 flex-col *:flex *:flex-col [&>section>div]:flex! [&>section>div]:flex-1 [&>section>div]:flex-col"><AboutCard {bootstrap} /></div>
    </div>
    <LogisticOverview {bootstrap} />
    <div class="grid grid-cols-1 items-start gap-3 lg:grid-cols-2">
      <RankTable
        title={i18n.soldItems}
        headings={[i18n.productName, i18n.totalSold]}
        rows={products.data}
        rowKey={(product: HomeProduct) => product.id}
        row={productRow}
        loading={products.loading}
        period={products.period}
        {i18n}
        onChange={(period) => void products.load(period)}
        onRetry={() => void products.load()}
      />
      <RankTable
        title={i18n.courierPerformance}
        headings={[i18n.courier, i18n.totalShipped, i18n.delivered, i18n.returned]}
        rows={couriers.data}
        rowKey={(courier: HomeCourier) => courier.code}
        row={courierRow}
        loading={couriers.loading}
        period={couriers.period}
        pageSize={7}
        {i18n}
        onChange={(period) => void couriers.load(period)}
        onRetry={() => void couriers.load()}
      />
    </div>
  </div>
</Page>
