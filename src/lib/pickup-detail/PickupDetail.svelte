<script lang="ts">
  const actionTooltipPrefix = $props.id();
  import { Banknote, CircleAlert, CreditCard } from '@lucide/svelte';
  import { Banner, Badge } from '@yan-ad/woopify';
  import { AppRoot, Page, Button as HeaderButton } from '@yan-ad/woopify';
  import { Truck as WoopifyTruck } from '@lucide/svelte';
  import { Printer as WoopifyPrinter } from '@lucide/svelte';
  import { Eye as WoopifyEye } from '@lucide/svelte';
  import { Button, Tooltip } from '@yan-ad/woopify';
  import { CircleCheck as BadgeCircleCheck, Clock as BadgeClock, Package as BadgePackage } from '@lucide/svelte';
  import * as Card from '$lib/components/ui/card';
  import { DataTable, ButtonGroup } from '@yan-ad/woopify';
  import type { DataTableColumn, FilterField } from '@yan-ad/woopify';
  import type { PickupDetailBootstrap, PickupDetailRow } from './types';
  import { normalizeBadgeTone } from '$lib/admin-list/badge-tone';

  let {
    bootstrap,
    onNavigate,
  }: {
    bootstrap: PickupDetailBootstrap;
    onNavigate?: (href: string | URL) => Promise<void> | void;
  } = $props();

  function currency(amount: number): string {
    return `Rp${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(amount)}`;
  }

  function formatPhone(phone: string): string {
    const value = phone.trim();
    if (!value) return '';
    const digits = value.replace(/\D/g, '');
    if (!digits) return value;
    if (digits.startsWith('62')) return `+${digits}`;
    if (digits.startsWith('0')) return `+62${digits.slice(1)}`;
    if (digits.startsWith('8')) return `+62${digits}`;
    return `+${digits}`;
  }
  const filters = $derived<FilterField[]>([
    { key: 'orderId', label: bootstrap.i18n.order, type: 'values' },
    { key: 'customer', label: bootstrap.i18n.customer ?? 'Customer', type: 'values', spaced: true },
    { key: 'awb', label: bootstrap.i18n.airwaybill, type: 'values' },
    { key: 'status', label: bootstrap.i18n.status, type: 'options', options: [...new Set(bootstrap.rows.map((row) => row.status.label))].map((label) => ({ value: label, label })) },
  ]);
  const actionColumnSize = $derived(Math.max(44, ...bootstrap.rows.map((row) =>
    (row.printUrl ? 2 : 1) * 28 + 24,
  )));

  const columns = $derived<DataTableColumn<PickupDetailRow>[]>([
    { id: 'orderId', header: bootstrap.i18n.order, accessor: 'orderId', cell: orderCell },
    { id: 'number', header: bootstrap.i18n.no ?? '#', accessor: 'number', size: 70 },
    { id: 'customer', header: bootstrap.i18n.customer ?? 'Customer', accessor: (row) => row.customer.name || '—' },
    { id: 'phone', header: bootstrap.i18n.phone ?? 'Phone', accessor: (row) => formatPhone(row.customer.phone), cell: phoneCell },
    { id: 'payment', header: bootstrap.i18n.paymentMethod ?? 'Payment Method', accessor: (row) => row.customer.paymentLabel, badge: (_, row) => ({ label: row.customer.paymentLabel, tone: row.customer.paymentLabel === 'COD' ? 'warning' : 'neutral', icon: row.customer.paymentLabel === 'COD' ? Banknote : CreditCard }) },
    { id: 'courier', header: bootstrap.i18n.courier, accessor: (row) => row.courier.code || '—' },
    { id: 'service', header: bootstrap.i18n.service ?? 'Service', accessor: (row) => row.courier.service || '—' },
    { id: 'awb', header: bootstrap.i18n.airwaybill, accessor: (row) => row.awb || '—' },
    { id: 'origin', header: bootstrap.i18n.origin ?? 'Origin', accessor: (row) => row.route.origin || '—' },
    { id: 'recipient', header: bootstrap.i18n.recipient ?? 'Recipient', accessor: (row) => row.route.recipient || '—' },
    { id: 'destination', header: bootstrap.i18n.destination ?? bootstrap.i18n.route, accessor: (row) => row.route.addressLines.join(', ') || '—', size: 300 },
    { id: 'weight', header: bootstrap.i18n.weight, accessor: (row) => row.package.weight, format: (_, row) => row.package.weight > 0 ? `${row.package.weight} g` : '—' },
    { id: 'shipping', header: bootstrap.i18n.shipping, accessor: (row) => row.package.shipping, format: (value) => currency(Number(value)) },
    { id: 'insurance', header: bootstrap.i18n.insurance, accessor: (row) => row.package.insurance, format: (value) => Number(value) > 0 ? currency(Number(value)) : '—' },
    { id: 'codFee', header: bootstrap.i18n.codFee, accessor: (row) => row.package.codFee, format: (value) => Number(value) > 0 ? currency(Number(value)) : '—' },
    { id: 'discount', header: bootstrap.i18n.discount, accessor: (row) => row.package.discount, format: (value) => Number(value) > 0 ? `−${currency(Number(value))}` : '—' },
    { id: 'total', header: bootstrap.i18n.total, accessor: (row) => row.package.total, format: (value) => currency(Number(value)) },
    { id: 'codValue', header: bootstrap.i18n.codValue, accessor: (row) => row.package.codValue, format: (value) => currency(Number(value)) },
    { id: 'status', header: bootstrap.i18n.status, accessor: (row) => row.status.label, cell: statusCell },
  ]);
</script>

  {#snippet headerMenu()}
    {#each bootstrap.toolbar.menu?.items ?? [] as item}
      <HeaderButton variant="tertiary" href={item.href} target="_blank">{item.label}</HeaderButton>
    {/each}
  {/snippet}

{#snippet orderCell({ row }: { row: PickupDetailRow; value: unknown })}
  <a href={row.orderUrl} target="_blank" rel="noopener noreferrer">{row.orderId}</a>
{/snippet}
{#snippet phoneCell({ row }: { row: PickupDetailRow; value: unknown })}
  {#if row.customer.phone}<a href={`tel:${formatPhone(row.customer.phone)}`}>{formatPhone(row.customer.phone)}</a>{:else}—{/if}
{/snippet}
{#snippet statusCell({ row }: { row: PickupDetailRow; value: unknown })}
  <Badge tone={normalizeBadgeTone(row.status.tone)} icon={row.status.tone === 'success' ? BadgeCircleCheck : row.status.tone === 'warning' ? BadgeClock : row.status.tone === 'teal' || row.status.tone === 'info' ? WoopifyTruck : BadgePackage}>{row.status.label}</Badge>
{/snippet}
{#snippet actionCell({ row }: { row: PickupDetailRow })}
  <ButtonGroup gap="none" accessibilityLabel={bootstrap.i18n.action}>
                  {#if row.printUrl}
                  <Button interestFor={`${actionTooltipPrefix}-${row.orderId}-0`}
                    href={row.printUrl}
                    target="_blank"
                    variant="secondary"
                    accessibilityLabel={bootstrap.i18n.print}
                    icon={WoopifyPrinter}
                  />
                {/if}
                  
                      <Button interestFor={`${actionTooltipPrefix}-${row.orderId}-1`}
                        href={row.orderUrl}
                        target="_blank"
                        variant="secondary"
                        accessibilityLabel={bootstrap.i18n.detail}
                        icon={WoopifyEye}
                      />
                    

  </ButtonGroup>
<Tooltip id={`${actionTooltipPrefix}-${row.orderId}-0`} content={bootstrap.i18n.print} />
<Tooltip id={`${actionTooltipPrefix}-${row.orderId}-1`} content={bootstrap.i18n.detail} />

{/snippet}

<AppRoot
  title={bootstrap.toolbar.title}
  titleHref={bootstrap.toolbar.rootUrl}
  logo={bootstrap.toolbar.logoUrl}
  breadcrumbs={bootstrap.toolbar.title !== bootstrap.toolbar.rootLabel ? [{ label: bootstrap.toolbar.rootLabel, href: bootstrap.toolbar.rootUrl }] : []}
  moreActions={bootstrap.toolbar.menu?.items.length ? headerMenu : undefined}
  moreActionsLabel={bootstrap.toolbar.menu?.label}
>
  {#snippet actions()}
    {#if bootstrap.toolbar.update}{#await import('$lib/ui/PluginUpdateDialog.svelte') then dialog}<dialog.default update={bootstrap.toolbar.update} />{/await}{/if}
  {/snippet}
  <Page heading={bootstrap.toolbar.title}>
    {#snippet accessory()}<span>{bootstrap.i18n.pickup}: {bootstrap.schedule}</span>{/snippet}
    {#snippet secondaryActions()}
    {#if bootstrap.printAllUrl}
      <Button href={bootstrap.printAllUrl} target="_blank" variant="primary" icon={WoopifyPrinter}>
        <span>{bootstrap.i18n.printAll}</span>
      </Button>
    {/if}
  
    {/snippet}
<div class="kiriof-shadcn kiriof-admin-list-app kiriof-pickup-detail-app">
  

  {#if bootstrap.printError}
    <Banner tone="critical" icon={CircleAlert}>
      {bootstrap.printError}
    </Banner>
  {/if}

  <section class="kiriof-summary-grid" aria-label="Pickup summary">
    {#each bootstrap.summary as item}
      <Card.Root size="sm" class="kiriof-pickup-summary-card">
        <Card.Content>
          <strong>{item.value}</strong>
          <span>{item.label}</span>
        </Card.Content>
      </Card.Root>
    {/each}
  </section>

  <DataTable
    rowActionsCell={actionCell}
    rowActionsSize={actionColumnSize}
    rowActionsLabel={bootstrap.i18n.action}
    data={bootstrap.rows}
    {columns}
    {filters}
    getRowId={(row) => row.orderId}
    accessibilityLabel={bootstrap.toolbar.title}
    selectable={false}
    pagination={{ pageIndex: 0, pageSize: 20 }}
    viewOptions
    emptyHeading={bootstrap.i18n.empty}
    emptyDescription=""
  />
</div>
  </Page>
  {#if bootstrap.toolbar.announcement}{#await import('$lib/ui/RevampAnnouncementDialog.svelte') then dialog}<dialog.default announcement={bootstrap.toolbar.announcement} />{/await}{/if}
</AppRoot>
