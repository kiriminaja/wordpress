<script lang="ts">
  const actionTooltipPrefix = $props.id();
  import { AppRoot, Page, Button as HeaderButton } from '@yan-ad/woopify';
  import { CreditCard as PaymentIcon, CalendarClock as ScheduleIcon, Eye as ViewIcon } from '@lucide/svelte';
  import { X as WoopifyX } from '@lucide/svelte';
  import { QrCode as WoopifyQrcode } from '@lucide/svelte';
  import { Landmark as WoopifyBuildingBank } from '@lucide/svelte';
  import { Button, Tooltip } from '@yan-ad/woopify';
  import { CircleCheck as BadgeCircleCheck, Clock as BadgeClock } from '@lucide/svelte';
  import { DataTable, ButtonGroup } from '@yan-ad/woopify';
  import type { DataTableColumn, FilterField, FilterValues } from '@yan-ad/woopify';
  import AutoRefresh, { AUTO_REFRESH_INTERVALS } from '$lib/ui/AutoRefresh.svelte';
  import DeferredDialog from '$lib/ui/DeferredDialog.svelte';
  import { paymentDeepLink } from './payment-deep-link';
  import type { PaymentsBootstrap, PaymentRow } from './types';

  const loadPaymentScheduleDialog = () => import('./PaymentScheduleDialog.svelte');
  const loadScanToPayDialog = () => import('./ScanToPayDialog.svelte');
  const loadInstantScanToPayDialog = () => import('./InstantScanToPayDialog.svelte');

  let {
    initialBootstrap,
    onNavigate,
  }: {
    initialBootstrap: PaymentsBootstrap;
    onNavigate?: (href: string | URL) => Promise<void> | void;
  } = $props();
  function initialWorkspace(): PaymentsBootstrap {
    return structuredClone(initialBootstrap);
  }
  let bootstrap = $state<PaymentsBootstrap>(initialWorkspace());
  let refreshing = $state(false);
  let actionError = $state('');
  let scheduleDialogOpen = $state(false);
  let schedulePickupNumber = $state('');
  let paymentDialogOpen = $state(false);
  let paymentPickupNumber = $state('');
  let instantPaymentDialogOpen = $state(false);
  let instantPaymentId = $state('');
  let instantOrderIds = $state<string[]>([]);

  export function updateBootstrap(next: PaymentsBootstrap): void {
    bootstrap = structuredClone(next);
    actionError = '';
    scheduleDialogOpen = false;
    paymentDialogOpen = false;
    instantPaymentDialogOpen = false;
  }


  function paymentDelegate(row: PaymentRow): string | undefined {
    const action = row.actions.find((item) => item.type === 'details' && item.href) ??
      (row.status !== 'cancelled' ? row.actions.find((item) => item.type === 'pay') : undefined);
    return action ? `${actionTooltipPrefix}-action-${row.rowKey}-${action.type}` : undefined;
  }

  function openPayment(row: PaymentRow): void {
    if (row.status === 'cancelled') return;
    if (row.deliveryType === 'instant') {
      instantPaymentId = row.identity;
      instantOrderIds = [...row.orderIds];
      instantPaymentDialogOpen = true;
    } else {
      paymentPickupNumber = row.pickupNumber;
      paymentDialogOpen = true;
    }
  }

  $effect(() => {
    const params = new URLSearchParams(window.location.search);
    const open = params.get('open_payment');
    if (open !== '1' && open !== 'true') return;
    const row = paymentDeepLink(params, bootstrap.rows);
    params.delete('pickup_number');
    params.delete('instant_payment_id');
    params.delete('open_payment');
    window.history.replaceState(
      null,
      '',
      `${window.location.pathname}${params.size ? `?${params}` : ''}${window.location.hash}`,
    );
    if (row) openPayment(row);
  });

  const filters = $derived<FilterField[]>([
    { key: 'key', label: bootstrap.i18n.search, type: 'values', spaced: true },
    { key: 'status', label: bootstrap.i18n.paymentStatus, type: 'options', options: bootstrap.statusTabs.filter((tab) => tab.value && tab.value !== 'all').map((tab) => ({ value: tab.value, label: tab.label })) },
    { key: 'dates', label: bootstrap.i18n.requested, type: 'dateRange' },
    { key: 'month', label: bootstrap.i18n.month ?? 'Month', type: 'options', options: Object.entries(bootstrap.monthOptions).filter(([value]) => value && value !== 'all').map(([value, label]) => ({ value, label })) },
  ]);
  const filterValues = $derived<FilterValues>({
    key: bootstrap.filters.key ? [bootstrap.filters.key] : [],
    status: bootstrap.filters.status && bootstrap.filters.status !== 'all' ? [bootstrap.filters.status] : [],
    dates: bootstrap.filters.date_from && bootstrap.filters.date_to ? [bootstrap.filters.date_from, bootstrap.filters.date_to] : [],
    month: bootstrap.filters.month && bootstrap.filters.month !== 'all' ? [bootstrap.filters.month] : [],
  });
  function changeFilters(values: FilterValues): void {
    if (refreshing) return;
    const dates = values.dates ?? [];
    const datesChanged = dates.join() !== [bootstrap.filters.date_from, bootstrap.filters.date_to].filter(Boolean).join();
    const monthChanged = (values.month?.at(-1) ?? '') !== (bootstrap.filters.month || '');
    void navigate({
      key: (values.key ?? []).join(' '),
      status: values.status?.at(-1) ?? '',
      month: datesChanged && dates.length ? '' : values.month?.at(-1) ?? '',
      date_from: monthChanged && values.month?.length ? '' : dates[0] ?? '',
      date_to: monthChanged && values.month?.length ? '' : dates[1] ?? dates[0] ?? '',
      date_range_invalid: '',
    });
  }

  function buildUrl(values: Record<string, string>): URL {
    const url = new URL(window.location.href);
    for (const [key, value] of Object.entries(values)) {
      if (value) url.searchParams.set(key, value);
      else url.searchParams.delete(key);
    }
    if (!('cpage' in values)) url.searchParams.set('cpage', '1');
    return url;
  }

  async function navigate(values: Record<string, string>): Promise<void> {
    const url = buildUrl(values);
    refreshing = true;
    try {
      if (onNavigate) await onNavigate(url);
      else window.location.assign(url);
    } finally {
      refreshing = false;
    }
  }

  /** Re-run the current list query, preserving every filter + pagination state. */
  function refreshList(): void {
    void navigate({ cpage: String(bootstrap.pagination.page) });
  }

  function paymentCancelled(): void {
    scheduleDialogOpen = false;
    paymentDialogOpen = false;
    actionError =
      bootstrap.modals.paymentCancelled ??
      'This payment has been cancelled. You can no longer pay or reschedule it.';
    refreshList();
  }

  function actionIcon(type: PaymentRow['actions'][number]['type']): typeof ViewIcon {
    if (type === 'pay') return PaymentIcon;
    if (type === 'reschedule') return ScheduleIcon;
    return ViewIcon;
  }

  const columns = $derived<DataTableColumn<PaymentRow>[]>([
    { id: 'number', header: bootstrap.i18n.no, accessor: 'number', sortable: false, size: 70 },
    { id: 'identity', header: bootstrap.i18n.pickupNumber, accessor: 'identity', sortable: false },
    { id: 'requestedAt', header: bootstrap.i18n.requested, accessor: 'requestedAt', sortable: false },
    { id: 'schedule', header: bootstrap.i18n.schedule, accessor: 'schedule', sortable: false },
    { id: 'deliveryType', header: bootstrap.i18n.deliveryType, accessor: (row) => row.deliveryType === 'instant' ? bootstrap.i18n.instant : bootstrap.i18n.regular, sortable: false },
    { id: 'fees', header: bootstrap.i18n.fees, accessor: 'fees', sortable: false },
    { id: 'orders', header: bootstrap.i18n.orders, accessor: 'orders', sortable: false },
    { id: 'method', header: bootstrap.i18n.paymentMethod, accessor: 'method', sortable: false, badge: (value, row) => ({ label: String(value), tone: row.method === 'QRIS' ? 'info' : 'neutral', icon: row.method === 'QRIS' ? WoopifyQrcode : WoopifyBuildingBank }) },
    { id: 'status', header: bootstrap.i18n.paymentStatus, accessor: 'status', sortable: false, badge: (_, row) => ({ label: bootstrap.statusTabs.find((tab) => tab.value === row.status)?.label ?? row.status, tone: row.status === 'cancelled' ? 'critical' : row.status === 'paid' ? 'success' : 'warning', icon: row.status === 'cancelled' ? WoopifyX : row.status === 'paid' ? BadgeCircleCheck : BadgeClock }) },
  ]);
</script>

  {#snippet headerMenu()}
    {#each bootstrap.toolbar.menu?.items ?? [] as item}
      <HeaderButton variant="tertiary" href={item.href} target="_blank">{item.label}</HeaderButton>
    {/each}
  {/snippet}

    {#snippet paymentActions({ row }: { row: PaymentRow })}
      <ButtonGroup gap="none" accessibilityLabel={bootstrap.i18n.action}>
                    {#each row.actions as action}
                      {@const ActionIcon = actionIcon(action.type)}
                      {#if action.type === 'details'}
                        
                            <Button id={`${actionTooltipPrefix}-action-${row.rowKey}-${action.type}`} interestFor={`${actionTooltipPrefix}-${row.rowKey}-${action.type}`}
                              variant="secondary"
                              href={action.href}
                              accessibilityLabel={action.label}
                              icon={ActionIcon}
                            />
                          
                      {:else if row.status !== 'cancelled' && row.deliveryType === 'express' && action.type === 'reschedule'}
                        
                            <Button id={`${actionTooltipPrefix}-action-${row.rowKey}-${action.type}`} interestFor={`${actionTooltipPrefix}-${row.rowKey}-${action.type}`}
                              variant="secondary"
                              type="button"
                              onclick={() => {
                                schedulePickupNumber = row.pickupNumber;
                                scheduleDialogOpen = true;
                              }}
                              accessibilityLabel={action.label}
                              icon={ActionIcon}
                            />
                          
                      {:else if row.status !== 'cancelled' && action.type === 'pay'}
                        
                            <Button id={`${actionTooltipPrefix}-action-${row.rowKey}-${action.type}`} interestFor={`${actionTooltipPrefix}-${row.rowKey}-${action.type}`}
                              variant="secondary"
                              type="button"
                              onclick={() => openPayment(row)}
                              accessibilityLabel={action.label}
                              icon={ActionIcon}
                            />
                          
                      {/if}
                    {/each}
      </ButtonGroup>
{#each row.actions as action}
<Tooltip id={`${actionTooltipPrefix}-${row.rowKey}-${action.type}`} content={action.label} />
{/each}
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
    {#snippet secondaryActions()}
      <AutoRefresh
        storageKey="kiriof-payments-refresh-interval"
        loading={refreshing}
        disabled={scheduleDialogOpen || paymentDialogOpen || instantPaymentDialogOpen}
        hint={bootstrap.i18n.autoRefresh}
        options={AUTO_REFRESH_INTERVALS.map((option) => ({ ...option, label: bootstrap.i18n.refreshLabels[String(option.value)] ?? option.label }))}
        onRefresh={refreshList}
      />
    {/snippet}
    <DataTable
    clickDelegate={paymentDelegate}
    rowActionsCell={paymentActions}
    rowActionsLabel={bootstrap.i18n.action}
      data={bootstrap.rows}
      {columns}
      getRowId={(row) => row.rowKey}
      accessibilityLabel={bootstrap.toolbar.title}
      selectable={false}
      manual
      rowCount={bootstrap.pagination.total}
      pagination={{ pageIndex: bootstrap.pagination.page - 1, pageSize: bootstrap.pagination.perPage }}
      onpaginationchange={(pagination) => {
        // FilterBar resets the page before emitting filters. Let that query win.
        queueMicrotask(() => {
          if (!refreshing && pagination.pageIndex + 1 !== bootstrap.pagination.page) {
            void navigate({ cpage: String(pagination.pageIndex + 1) });
          }
        });
      }}
      {filters}
      {filterValues}
      onfilterchange={changeFilters}
      viewOptions
      loading={refreshing}
      error={actionError || undefined}
      emptyHeading={bootstrap.i18n.empty}
      emptyDescription=""
      emptyActionLabel={bootstrap.i18n.retry}
    />
  <DeferredDialog
    active={scheduleDialogOpen}
    load={loadPaymentScheduleDialog}
    i18n={bootstrap.i18n}
    onClose={() => (scheduleDialogOpen = false)}
  >
    {#snippet children({ default: DialogComponent })}
      <DialogComponent
        bind:open={scheduleDialogOpen}
        onCancelled={paymentCancelled}
        pickupNumber={schedulePickupNumber}
        ajaxUrl={bootstrap.ajax.url}
        nonce={bootstrap.ajax.nonce}
        i18n={bootstrap.modals}
        onComplete={refreshList}
      />
    {/snippet}
  </DeferredDialog>
  <DeferredDialog
    active={paymentDialogOpen}
    load={loadScanToPayDialog}
    i18n={bootstrap.i18n}
    onClose={() => (paymentDialogOpen = false)}
  >
    {#snippet children({ default: DialogComponent })}
      <DialogComponent
        bind:open={paymentDialogOpen}
        onCancelled={paymentCancelled}
        pickupNumber={paymentPickupNumber}
        ajaxUrl={bootstrap.ajax.url}
        nonce={bootstrap.ajax.nonce}
        i18n={bootstrap.modals}
        onComplete={refreshList}
      />
    {/snippet}
  </DeferredDialog>
  <DeferredDialog
    active={instantPaymentDialogOpen}
    load={loadInstantScanToPayDialog}
    i18n={bootstrap.i18n}
    onClose={() => (instantPaymentDialogOpen = false)}
  >
    {#snippet children({ default: DialogComponent })}
      <DialogComponent
        bind:open={instantPaymentDialogOpen}
        paymentId={instantPaymentId}
        orderIds={instantOrderIds}
        ajaxUrl={bootstrap.ajax.url}
        nonce={bootstrap.ajax.nonce}
        i18n={bootstrap.modals}
        onComplete={refreshList}
      />
    {/snippet}
  </DeferredDialog>
  </Page>
  {#if bootstrap.toolbar.announcement}{#await import('$lib/ui/RevampAnnouncementDialog.svelte') then dialog}<dialog.default announcement={bootstrap.toolbar.announcement} />{/await}{/if}
</AppRoot>
