<script lang="ts">
  import { AppRoot, Page, Button as HeaderButton } from '@yan-ad/woopify';
  import PluginUpdateDialog from '$lib/ui/PluginUpdateDialog.svelte';
  import RevampAnnouncementDialog from '$lib/ui/RevampAnnouncementDialog.svelte';
  import { CreditCard as PaymentIcon, CalendarClock as ScheduleIcon, Eye as ViewIcon } from '@lucide/svelte';
  import { X as WoopifyX } from '@lucide/svelte';
  import { QrCode as WoopifyQrcode } from '@lucide/svelte';
  import { Landmark as WoopifyBuildingBank } from '@lucide/svelte';
  import { Badge, Button, Tooltip } from '@yan-ad/woopify';
  import { onDestroy } from 'svelte';
  import { CircleCheck as BadgeCircleCheck, Clock as BadgeClock } from '@lucide/svelte';
  import { IconSearch } from '@tabler/icons-svelte';
  import * as InputGroup from '$lib/components/ui/input-group';
  import * as Table from '$lib/components/ui/table';
  import DataTableFooter from '../admin-list/DataTableFooter.svelte';
  import KiriofCard from '$lib/ui/KiriofCard.svelte';
  import WorkspaceTabs from '$lib/ui/WorkspaceTabs.svelte';
  import AutoRefresh, { AUTO_REFRESH_INTERVALS } from '$lib/ui/AutoRefresh.svelte';
  import DateRangeFilter from '$lib/ui/DateRangeFilter.svelte';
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
  let search = $state('');
  let month = $state('all');

  $effect(() => {
    search = bootstrap.filters.key;
    month = bootstrap.filters.month || 'all';
  });
  let refreshing = $state(false);
  let actionError = $state('');
  let searchTimer: number | null = null;
  let scheduleDialogOpen = $state(false);
  let schedulePickupNumber = $state('');
  let paymentDialogOpen = $state(false);
  let paymentPickupNumber = $state('');
  let instantPaymentDialogOpen = $state(false);
  let instantPaymentId = $state('');
  let instantOrderIds = $state<string[]>([]);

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

  const currentStatus = $derived(bootstrap.filters.status || 'all');
  const paymentTabs = $derived(
    bootstrap.statusTabs.map((tab) => ({ ...tab, value: tab.value || 'all' })),
  );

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

  function applyFilters(): void {
    void navigate({ key: search, month: month === 'all' ? '' : month });
  }

  function changeStatus(status: string): void {
    if (!refreshing) void navigate({ status: status === 'all' ? '' : status });
  }

  function scheduleSearch(): void {
    if (searchTimer) window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(applyFilters, 350);
  }

  /** Re-run the current list query, preserving every filter + pagination state. */
  function refreshList(): void {
    void navigate({});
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

  onDestroy(() => {
    if (searchTimer) window.clearTimeout(searchTimer);
  });
</script>

  {#snippet headerMenu()}
    {#each bootstrap.toolbar.menu?.items ?? [] as item}
      <HeaderButton variant="tertiary" href={item.href} target="_blank">{item.label}</HeaderButton>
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
    {#if bootstrap.toolbar.update}<PluginUpdateDialog update={bootstrap.toolbar.update} />{/if}
  {/snippet}
  <Page heading={bootstrap.toolbar.title}>
<div class="kiriof-shadcn kiriof-admin-list-app kiriof-payments-app">
  

  <KiriofCard class="kiriof-payments-card">
    <div class="kiriof-admin-list-filterbar kiriof-payments-filterbar">
      <div class="kiriof-admin-list-scopes kiriof-payments-scopes">
        <nav aria-label="Payment status">
          <WorkspaceTabs value={currentStatus} tabs={paymentTabs} onChange={changeStatus} />
        </nav>
        <div class="kiriof-admin-list-tools">
          <form
            class="kiriof-payments-filterrow"
            onsubmit={(event) => {
              event.preventDefault();
              applyFilters();
            }}
          >
            <label class="sr-only" for="kiriof-svelte-payment-search">
              {bootstrap.i18n.search}
            </label>
            <InputGroup.Root
              class="kiriof-admin-list-search"
              data-disabled={refreshing ? 'true' : undefined}
            >
              <InputGroup.Addon align="inline-start">
                <IconSearch aria-hidden="true" />
              </InputGroup.Addon>
              <InputGroup.Input
                id="kiriof-svelte-payment-search"
                type="search"
                bind:value={search}
                placeholder={bootstrap.i18n.search}
                disabled={refreshing}
                oninput={scheduleSearch}
              />
            </InputGroup.Root>
          </form>
          <DateRangeFilter
            dateFrom={bootstrap.filters.date_from}
            dateTo={bootstrap.filters.date_to}
            month={bootstrap.filters.month}
            disabled={refreshing}
            label={bootstrap.i18n.allDates}
            applyLabel={bootstrap.i18n.apply ?? 'Apply'}
            clearLabel={bootstrap.i18n.allDates}
            loadingLabel={bootstrap.i18n.loading}
            errorLabel={bootstrap.i18n.actionError}
            retryLabel={bootstrap.i18n.retry}
            onChange={(range) => {
              month = '';
              void navigate({ ...range, date_range_invalid: '' });
            }}
          />
          <AutoRefresh
            storageKey="kiriof-payments-refresh-interval"
            loading={refreshing}
            disabled={scheduleDialogOpen || paymentDialogOpen || instantPaymentDialogOpen}
            hint={bootstrap.i18n.autoRefresh}
            options={AUTO_REFRESH_INTERVALS.map((option) => ({
              ...option,
              label: bootstrap.i18n.refreshLabels[String(option.value)] ?? option.label,
            }))}
            onRefresh={refreshList}
          />
        </div>
      </div>
    </div>

    {#if actionError}<p class="m-3 text-sm text-destructive" role="alert">
        {actionError}
      </p>{/if}

    <div class="kiriof-admin-list-tablewrap kiriof-payments-table-wrap" aria-busy={refreshing}>
      <Table.Root class="kiriof-admin-list-table kiriof-payments-table">
        <Table.Header>
          <Table.Row>
            <Table.Head>{bootstrap.i18n.no}</Table.Head>
            <Table.Head>{bootstrap.i18n.pickupNumber}</Table.Head>
            <Table.Head>{bootstrap.i18n.schedule}</Table.Head>
            <Table.Head>{bootstrap.i18n.deliveryType}</Table.Head>
            <Table.Head>{bootstrap.i18n.fees}</Table.Head>
            <Table.Head>{bootstrap.i18n.orders}</Table.Head>
            <Table.Head>{bootstrap.i18n.paymentMethod}</Table.Head>
            <Table.Head>{bootstrap.i18n.paymentStatus}</Table.Head>
            <Table.Head class="text-right">{bootstrap.i18n.action}</Table.Head>
          </Table.Row>
        </Table.Header>
        <Table.Body>
          {#if bootstrap.rows.length === 0}
            <Table.Row>
              <Table.Cell colspan={9} class="kiriof-empty-cell">
                {bootstrap.i18n.empty}
              </Table.Cell>
            </Table.Row>
          {:else}
            {#each bootstrap.rows as row (row.rowKey)}
              <Table.Row>
                <Table.Cell><strong>{row.number}</strong></Table.Cell>
                <Table.Cell>
                  <strong>{row.identity}</strong><small>
                    {bootstrap.i18n.requested}: {row.requestedAt}
                  </small>
                </Table.Cell>
                <Table.Cell>{row.schedule}</Table.Cell>
                <Table.Cell>
                  {row.deliveryType === 'instant' ? bootstrap.i18n.instant : bootstrap.i18n.regular}
                </Table.Cell>
                <Table.Cell><strong>{row.fees}</strong></Table.Cell>
                <Table.Cell>{row.orders} {bootstrap.i18n.order}</Table.Cell>
                <Table.Cell>
                  <Badge
                    tone={row.method === 'QRIS' ? 'info' : 'neutral'}
                    icon={row.method === 'QRIS' ? WoopifyQrcode : WoopifyBuildingBank}
                  >{row.method}</Badge>
                </Table.Cell>
                <Table.Cell>
                  <Badge
                    tone={row.status === 'cancelled'
                      ? 'critical'
                      : row.status === 'paid'
                        ? 'success'
                        : 'warning'}
                    icon={row.status === 'cancelled'
                      ? WoopifyX
                      : row.status === 'paid'
                        ? BadgeCircleCheck
                        : BadgeClock}
                  >{bootstrap.statusTabs.find((tab) => tab.value === row.status)?.label ??
                      row.status}</Badge>
                </Table.Cell>
                <Table.Cell class="text-right">
                  <div class="kiriof-row-actions">
                    {#each row.actions as action}
                      {@const ActionIcon = actionIcon(action.type)}
                      {#if action.type === 'details'}
                        <Tooltip content={action.label}>
                          {#snippet trigger()}
                            <Button
                              variant="secondary"
                              href={action.href}
                              accessibilityLabel={action.label}
                              icon={ActionIcon}
                            />
                          {/snippet}
                        </Tooltip>
                      {:else if row.status !== 'cancelled' && row.deliveryType === 'express' && action.type === 'reschedule'}
                        <Tooltip content={action.label}>
                          {#snippet trigger()}
                            <Button
                              variant="secondary"
                              type="button"
                              onclick={() => {
                                schedulePickupNumber = row.pickupNumber;
                                scheduleDialogOpen = true;
                              }}
                              accessibilityLabel={action.label}
                              icon={ActionIcon}
                            />
                          {/snippet}
                        </Tooltip>
                      {:else if row.status !== 'cancelled' && action.type === 'pay'}
                        <Tooltip content={action.label}>
                          {#snippet trigger()}
                            <Button
                              variant="secondary"
                              type="button"
                              onclick={() => openPayment(row)}
                              accessibilityLabel={action.label}
                              icon={ActionIcon}
                            />
                          {/snippet}
                        </Tooltip>
                      {/if}
                    {/each}
                  </div>
                </Table.Cell>
              </Table.Row>
            {/each}
          {/if}
        </Table.Body>
      </Table.Root>
    </div>

    <DataTableFooter
      count={bootstrap.pagination.total}
      countLabel={bootstrap.i18n.items}
      page={bootstrap.pagination.page}
      totalPages={bootstrap.pagination.totalPages}
      pageLabel={bootstrap.i18n.pageOf}
      onPageChange={(page) => void navigate({ cpage: String(page) })}
    />
  </KiriofCard>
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
</div>
  </Page>
  {#if bootstrap.toolbar.announcement}<RevampAnnouncementDialog announcement={bootstrap.toolbar.announcement} />{/if}
</AppRoot>
