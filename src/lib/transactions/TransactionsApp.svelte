<script lang="ts">
  import { AppRoot, Page, Button as HeaderButton } from '@yan-ad/woopify';
  import PluginUpdateDialog from '$lib/ui/PluginUpdateDialog.svelte';
  import RevampAnnouncementDialog from '$lib/ui/RevampAnnouncementDialog.svelte';
  import { SlidersHorizontal as WoopifyAdjustmentsHorizontal } from '@lucide/svelte';
  import { X as WoopifyX } from '@lucide/svelte';
  import { Truck as WoopifyTruck } from '@lucide/svelte';
  import { Trash2 as WoopifyTrash } from '@lucide/svelte';
  import { ArrowLeftRight as WoopifySwitch2 } from '@lucide/svelte';
  import { RefreshCw as WoopifyRefresh } from '@lucide/svelte';
  import { QrCode as WoopifyQrcode } from '@lucide/svelte';
  import { Printer as WoopifyPrinter } from '@lucide/svelte';
  import { MapPin as WoopifyMapPin } from '@lucide/svelte';
  import { Eye as WoopifyEye } from '@lucide/svelte';
  import { BanknoteArrowUp as WoopifyCashBanknoteEdit } from '@lucide/svelte';
  import { Badge, Button, ButtonGroup, Tooltip } from '@yan-ad/woopify';
  import { TriangleAlert, Undo2, Banknote, CircleCheck, Clock, CreditCard, Package, CircleX } from '@lucide/svelte';
  import { onDestroy } from 'svelte';
  import { IconCash, IconCircleCheck, IconPackage, IconPrinter, IconSearch, IconListNumbers, IconChevronDown } from '@tabler/icons-svelte';
  import KiriofCheckbox from '$lib/ui/KiriofCheckbox.svelte';
  import * as InputGroup from '$lib/components/ui/input-group';
  import * as Select from '$lib/components/ui/select';
  import * as Table from '$lib/components/ui/table';
  import * as Empty from '$lib/components/ui/empty';
  import WorkspaceTabs from '$lib/ui/WorkspaceTabs.svelte';
  import KiriofCard from '$lib/ui/KiriofCard.svelte';
  import CopyableValue from '$lib/ui/CopyableValue.svelte';
  import DeferredDialog from '$lib/ui/DeferredDialog.svelte';
  import AutoRefresh, { AUTO_REFRESH_INTERVALS } from '$lib/ui/AutoRefresh.svelte';
  import DateRangeFilter from '$lib/ui/DateRangeFilter.svelte';
  import DataTableFooter from '../admin-list/DataTableFooter.svelte';
  import { normalizeBadgeTone } from '../admin-list/badge-tone';
  import KiriofMultiFilter from '$lib/ui/KiriofMultiFilter.svelte';
  import CourierLogo from '$lib/ui/CourierLogo.svelte';
  import type { TransactionActionDialog } from './TransactionActionDialogs.svelte';
  import type { InstantOperationMode, InstantStatusPresentation } from './types';
  import type { TransactionFilters, TransactionRow, TransactionsBootstrap } from './types';

  const loadInstantProcessDialog = () => import('./InstantProcessDialog.svelte');
  const loadRequestPickupDialog = () => import('./RequestPickupDialog.svelte');
  const loadTransactionActionDialogs = () => import('./TransactionActionDialogs.svelte');
  const loadInstantOperationDialog = () => import('./InstantOperationDialog.svelte');
  const loadPrintPreviewDialog = () => import('$lib/ui/PrintPreviewDialog.svelte');

  let {
    bootstrap: initialBootstrap,
    onNavigate,
  }: {
    bootstrap: TransactionsBootstrap;
    onNavigate?: (href: string | URL) => Promise<void> | void;
  } = $props();
  function initialWorkspace(): TransactionsBootstrap {
    return structuredClone(initialBootstrap);
  }

  function openPickupDialog(): void {
    if (!isInstant && pickupOrderIds.length > 0) pickupDialogOpen = true;
  }

  /** Re-run the current list query, preserving every filter + pagination state. */
  function refreshList(): void {
    void navigate({});
  }

  function scheduleSearch(): void {
    if (searchTimer) window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(applyFilters, 350);
  }

  function applySelectFilter(): void {
    if (!refreshing) applyFilters();
  }
  let bootstrap = $state<TransactionsBootstrap>(initialWorkspace());
  function initialFilters(): TransactionFilters {
    return { ...bootstrap.filters };
  }
  let filters = $state<TransactionFilters>(initialFilters());
  let selected = $state<Record<string, boolean>>({});
  let refreshing = $state(false);
  let searchTimer: number | null = null;
  let instantDialogOpen = $state(false);
  let instantOrderIds = $state<string[]>([]);
  let instantOperation = $state<{
    mode: InstantOperationMode;
    id: string;
  } | null>(null);
  let pickupDialogOpen = $state(false);
  let actionDialog = $state<TransactionActionDialog | null>(null);
  let printPreviewOpen = $state(false);
  let printPreviewOrderIds = $state<string[]>([]);
  const emptyId = $props.id();

  const isOrderIssue = $derived(filters.status === 'order-issue');
  const isInstant = $derived(!isOrderIssue && filters.delivery_type === 'instant');
  const readOnly = $derived(isOrderIssue);
  const selectedRows = $derived(
    readOnly
      ? []
      : bootstrap.rows.filter(
          (row) =>
            row.deliveryType === (isInstant ? 'instant' : 'express') &&
            !row.selection.disabled &&
            selected[row.kaOrderId],
        ),
  );
  const selectableRows = $derived(
    readOnly
      ? []
      : bootstrap.rows.filter(
          (row) =>
            row.deliveryType === (isInstant ? 'instant' : 'express') && !row.selection.disabled,
        ),
  );
  const allSelected = $derived(
    selectableRows.length > 0 && selectableRows.every((row) => selected[row.kaOrderId]),
  );
  const someSelected = $derived(selectedRows.length > 0 && !allSelected);
  const selectedPickupCount = $derived(
    selectedRows.filter((row) => row.selection.canPickup).length,
  );
  const selectedProcessCount = $derived(
    selectedRows.filter((row) => row.selection.canProcess).length,
  );
  const processOrderIds = $derived(
    selectedRows.filter((row) => row.selection.canProcess).map((row) => row.kaOrderId),
  );
  const selectedPrintCount = $derived(selectedRows.filter((row) => row.selection.canPrint).length);
  const selectedCount = $derived(selectedRows.length);
  const paymentLabel = $derived(
    filters.cod === '1'
      ? bootstrap.i18n.cod
      : filters.cod === '0'
        ? bootstrap.i18n.nonCod
        : bootstrap.i18n.allPayment,
  );
  const printLabel = $derived(
    filters.print_status === '1'
      ? bootstrap.i18n.printed
      : filters.print_status === '0'
        ? bootstrap.i18n.unprinted
        : bootstrap.i18n.allPrints,
  );
  const courierOptions = $derived(bootstrap.couriers);
  const visibleStatusOptions = $derived(
    bootstrap.statusOptions.filter(
      (option) => option.value !== 'order-issue' && option.value !== 'all',
    ),
  );
  const pickupOrderIds = $derived(
    selectedRows.filter((row) => row.selection.canPickup).map((row) => row.kaOrderId),
  );
  const hasActiveFilters = $derived(
    Boolean(
      filters.key.trim() ||
      (!isOrderIssue && filters.status && filters.status !== 'all') ||
      (!isInstant && filters.cod && filters.cod !== 'all') ||
      (filters.courier && filters.courier !== 'all') ||
      (filters.print_status && filters.print_status !== 'all'),
    ),
  );
  const scopeValue = $derived(isOrderIssue ? 'order-issue' : isInstant ? 'instant' : 'regular');
  const scopeTabs = $derived([
    {
      value: 'regular',
      label: bootstrap.i18n.regularDelivery,
      count: bootstrap.deliveryCounts?.regular ?? 0,
    },
    {
      value: 'instant',
      label: bootstrap.i18n.instantDelivery,
      count: bootstrap.deliveryCounts?.instant ?? 0,
    },
    // Order Issue remains an Express-only local status workspace.
    {
      value: 'order-issue',
      label: bootstrap.i18n.orderIssue,
      count: bootstrap.deliveryCounts?.issue ?? 0,
    },
  ]);

  function buildUrl(values: Record<string, string>): URL {
    const url = new URL(window.location.href);
    url.searchParams.set(
      'delivery_type',
      values.delivery_type || (isInstant ? 'instant' : 'express'),
    );
    for (const [key, value] of Object.entries(values)) {
      if (value) url.searchParams.set(key, value);
      else url.searchParams.delete(key);
    }
    url.searchParams.delete('search_by');
    // Pagination resets to page 1 whenever a filter or workspace changes.
    if (!('cpage' in values))
      url.searchParams.set(
        'cpage',
        Object.keys(values).length === 0 ? String(bootstrap.pagination.page) : '1',
      );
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
    void navigate({
      key: filters.key,
      month: filters.month === 'all' ? '' : filters.month,
      status: filters.status,
      cod: isInstant || filters.cod === 'all' ? '' : filters.cod,
      courier: filters.courier === 'all' ? '' : filters.courier,
      print_status: filters.print_status === 'all' ? '' : filters.print_status,
      per_page: String(bootstrap.pagination.perPage),
    });
  }

  function clearFilters(): void {
    // Reset only the filter-row controls (search, payment, status, print,
    // courier). The tab, date range and rows-per-page are view state owned
    // by other controls, so they are preserved here.
    void navigate({
      key: '',
      month: filters.month,
      status: isOrderIssue ? 'order-issue' : 'all',
      cod: '',
      courier: '',
      print_status: '',
      per_page: String(bootstrap.pagination.perPage),
    });
  }

  function toggleAll(checked: boolean): void {
    selected = Object.fromEntries(selectableRows.map((row) => [row.kaOrderId, checked]));
  }

  function toggleRow(row: TransactionRow, checked: boolean): void {
    if (
      readOnly ||
      row.selection.disabled ||
      row.deliveryType !== (isInstant ? 'instant' : 'express')
    )
      return;
    selected = { ...selected, [row.kaOrderId]: checked };
  }

  function openPrintPreview(orderIds: string[]): void {
    if (readOnly || orderIds.length === 0) return;
    printPreviewOrderIds = orderIds;
    printPreviewOpen = true;
  }

  function openInstantDialog(orderIds: string[]): void {
    if (!isInstant || readOnly || !orderIds.length) return;
    instantOrderIds = [...orderIds];
    instantDialogOpen = true;
  }

  function printSelected(): void {
    openPrintPreview(
      selectedRows.filter((row) => row.selection.canPrint).map((row) => row.kaOrderId),
    );
  }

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

  /** Preserve the shared Instant status precedence with Badge-compatible icons. */
  function instantStatusIcon(status: InstantStatusPresentation) {
    if (status.key === 'waiting_for_shipment') return Package;
    if (status.key === 'on_delivery') return WoopifyTruck;
    if (status.key === 'shipment_problem' || status.key === 'need_confirmation')
      return TriangleAlert;
    switch (status.tone) {
      case 'success':
        return CircleCheck;
      case 'danger':
      case 'critical':
        return CircleX;
      case 'warning':
        return TriangleAlert;
      case 'teal':
        return WoopifyTruck;
      case 'primary':
        return Package;
      default:
        return Clock;
    }
  }

  /**
   * Icons for existing Express local labels. Instant uses the shared remote status presentation.
   * Pending/awaiting states (incl. request_pickup) use the clock icon;
   * New uses a package, In Transit a truck, terminal successes a check,
   * returns/warnings an arrow, danger an X.
   */
  function statusIcon(
    tone: TransactionRow['status']['tone'],
    deficit: boolean,
    status: TransactionRow['status'],
  ) {
    if (deficit) return TriangleAlert;
    if (status.label === 'Request Pickup') return Clock;
    switch (tone) {
      case 'success':
        return CircleCheck;
      case 'primary':
        return Package;
      case 'teal':
        return WoopifyTruck;
      case 'warning':
        return Undo2;
      case 'danger':
        return CircleX;
      default:
        return Package;
    }
  }

  function changeScope(value: string): void {
    if (value !== 'order-issue' && value !== 'regular' && value !== 'instant') return;
    if (searchTimer) window.clearTimeout(searchTimer);
    searchTimer = null;
    selected = {};
    pickupDialogOpen = false;
    actionDialog = null;
    printPreviewOpen = false;
    printPreviewOrderIds = [];
    void navigate({
      delivery_type: value === 'instant' ? 'instant' : 'express',
      key: '',
      month: '',
      date_from: '',
      date_to: '',
      date_range_invalid: '',
      status: value === 'order-issue' ? 'order-issue' : 'all',
      cod: '',
      courier: '',
      print_status: '',
    });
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
    {#snippet secondaryActions()}

      <ButtonGroup>
        <Button
          id="kj-print-btn"
          variant="secondary"
          disabled={refreshing || selectedPrintCount === 0}
          onclick={printSelected}
          icon={WoopifyPrinter}
        >
          <span>
            {bootstrap.i18n.print} ({selectedPrintCount} of {selectedCount})
          </span>
        </Button>
        {#if isInstant}
          <Button
            disabled={refreshing || selectedProcessCount === 0}
            onclick={() => openInstantDialog(processOrderIds)}
            variant="primary"
          >
            <span>
              {bootstrap.i18n.processShipment} ({selectedProcessCount}
              {bootstrap.i18n.pageOf}
              {selectedCount})
            </span>
          </Button>
        {:else}
          <Button
            id="kj-request-pickup-btn"
            disabled={refreshing || selectedPickupCount === 0}
            onclick={openPickupDialog}
            variant="primary"
          >
            <span>
              {bootstrap.i18n.requestPickup} ({selectedPickupCount} of {selectedCount})
            </span>
          </Button>
        {/if}
      </ButtonGroup>

    {/snippet}
<div class="kiriof-shadcn kiriof-admin-list-app kiriof-transactions-app">
  

  <KiriofCard class="kiriof-transactions-card">
    <div class="kiriof-admin-list-filterbar kiriof-transactions-filterbar">
      <nav
        class="kiriof-admin-list-scopes kiriof-transactions-scopes"
        aria-label={bootstrap.i18n.transactionScope}
      >
        <WorkspaceTabs value={scopeValue} tabs={scopeTabs} onChange={changeScope} />
        <div class="kiriof-admin-list-tools kiriof-transactions-list-tools">
          <DateRangeFilter
            dateFrom={filters.date_from}
            dateTo={filters.date_to}
            month={filters.month}
            disabled={refreshing}
            label={bootstrap.i18n.allDates}
            applyLabel={bootstrap.i18n.apply ?? 'Apply'}
            clearLabel={bootstrap.i18n.clearFilters}
            loadingLabel={bootstrap.i18n.loading}
            errorLabel={bootstrap.i18n.actionError}
            retryLabel={bootstrap.i18n.retry}
            onChange={(range) => {
              Object.assign(filters, range);
              void navigate({ ...range, date_range_invalid: '' });
            }}
          />
          <Select.Root
            type="single"
            value={String(bootstrap.pagination.perPage)}
            disabled={refreshing}
            onValueChange={(value: string) => void navigate({ per_page: value || '25' })}
          >
            <Select.Trigger hideIcon>
              <IconListNumbers /><Select.Value>
                {bootstrap.pagination.perPage}
              </Select.Value><IconChevronDown class="kiriof-select-chevron" />
            </Select.Trigger>
            <Select.Content class="kiriof-shadcn">
              {#each ['10', '25', '50', '100'] as size}<Select.Item value={size}>
                  {size}
                </Select.Item>{/each}
            </Select.Content>
          </Select.Root>
          <AutoRefresh
            storageKey="kiriof-transactions-refresh-interval"
            loading={refreshing}
            disabled={pickupDialogOpen ||
              instantDialogOpen ||
              printPreviewOpen ||
              actionDialog !== null ||
              instantOperation !== null}
            hint={bootstrap.i18n.autoRefresh}
            options={AUTO_REFRESH_INTERVALS.map((option) => ({
              ...option,
              label: bootstrap.i18n.refreshLabels[String(option.value)] ?? option.label,
            }))}
            onRefresh={refreshList}
          />
        </div>
      </nav>
      <form
        class="kiriof-transactions-filterrow"
        class:is-order-issue={isOrderIssue}
        class:is-instant={isInstant}
        onsubmit={(event) => {
          event.preventDefault();
          applyFilters();
        }}
      >
        <InputGroup.Root
          class="kiriof-admin-list-search kiriof-transactions-search"
          data-disabled={refreshing ? 'true' : undefined}
        >
          <InputGroup.Addon align="inline-start">
            <IconSearch />
          </InputGroup.Addon>
          <InputGroup.Input
            bind:value={filters.key}
            placeholder={bootstrap.i18n.search}
            disabled={refreshing}
            oninput={scheduleSearch}
          />
        </InputGroup.Root>
        {#if !isInstant}
          <Select.Root
            type="single"
            bind:value={filters.cod}
            disabled={refreshing}
            onValueChange={applySelectFilter}
          >
            <Select.Trigger hideIcon>
              <IconCash /><Select.Value>
                {paymentLabel}
              </Select.Value><IconChevronDown class="kiriof-select-chevron" />
            </Select.Trigger>
            <Select.Content class="kiriof-shadcn">
              <Select.Item value="all">{bootstrap.i18n.allPayment}</Select.Item>
              <Select.Item value="1">{bootstrap.i18n.cod}</Select.Item>
              <Select.Item value="0">{bootstrap.i18n.nonCod}</Select.Item>
            </Select.Content>
          </Select.Root>
        {/if}
        {#if !isOrderIssue}
          <KiriofMultiFilter
            value={filters.status}
            options={visibleStatusOptions}
            allLabel={bootstrap.i18n.status}
            allValue="all"
            applyLabel={bootstrap.i18n.apply}
            searchLabel={bootstrap.i18n.searchStatuses}
            emptyLabel={bootstrap.i18n.noFilterOptions}
            selectedLabel={bootstrap.i18n.selectedFilters}
            disabled={refreshing}
            onChange={(value) => {
              filters.status = value;
              applySelectFilter();
            }}
           prefix={WoopifyAdjustmentsHorizontal} />
        {/if}
        <Select.Root
          type="single"
          bind:value={filters.print_status}
          disabled={refreshing}
          onValueChange={applySelectFilter}
        >
          <Select.Trigger hideIcon>
            <IconPrinter /><Select.Value>
              {printLabel}
            </Select.Value><IconChevronDown class="kiriof-select-chevron" />
          </Select.Trigger>
          <Select.Content class="kiriof-shadcn">
            <Select.Item value="all">{bootstrap.i18n.allPrints}</Select.Item>
            <Select.Item value="1">{bootstrap.i18n.printed}</Select.Item>
            <Select.Item value="0">{bootstrap.i18n.unprinted}</Select.Item>
          </Select.Content>
        </Select.Root>
        <KiriofMultiFilter
          value={filters.courier}
          options={courierOptions}
          allLabel={bootstrap.i18n.allCouriers}
          applyLabel={bootstrap.i18n.apply}
          searchLabel={bootstrap.i18n.searchCouriers}
          emptyLabel={bootstrap.i18n.noFilterOptions}
          selectedLabel={bootstrap.i18n.selectedFilters}
          disabled={refreshing}
          onChange={(value) => {
            filters.courier = value;
            applySelectFilter();
          }}
         prefix={WoopifyTruck} />
        {#if hasActiveFilters}
          {#if refreshing}
            <Button
              variant="secondary"
              disabled={refreshing}
              onclick={clearFilters}
              accessibilityLabel={bootstrap.i18n.clear}
              icon={WoopifyX}
            />
          {:else}
            <Tooltip content={bootstrap.i18n.clear}>
              {#snippet trigger()}
                <Button
                  variant="secondary"
                  disabled={refreshing}
                  onclick={clearFilters}
                  accessibilityLabel={bootstrap.i18n.clear}
                  icon={WoopifyX}
                />
              {/snippet}
            </Tooltip>
          {/if}
        {/if}
      </form>
    </div>

    <div class="kiriof-admin-list-tablewrap kiriof-transactions-tablewrap">
      <Table.Root class="kiriof-admin-list-table kiriof-transactions-table">
        <Table.Header>
          {#if selectedCount > 0}
            <Table.Row class="kiriof-selection-summary">
              <Table.Head class="is-check">
                <KiriofCheckbox
                  checked={allSelected}
                  indeterminate={someSelected}
                  disabled={selectableRows.length === 0}
                  aria-label={bootstrap.i18n.selectAll ?? 'Select all orders'}
                  onCheckedChange={(checked) => toggleAll(Boolean(checked))}
                />
              </Table.Head>
              <Table.Head colspan={6}>{selectedCount} selected</Table.Head>
            </Table.Row>
          {:else}
            <Table.Row>
              {#if readOnly}<Table.Head class="is-row-number">#</Table.Head>{:else}<Table.Head
                  class="is-check"
                >
                  <KiriofCheckbox
                    checked={allSelected}
                    indeterminate={someSelected}
                    disabled={selectableRows.length === 0}
                    aria-label={bootstrap.i18n.selectAll ?? 'Select all orders'}
                    onCheckedChange={(checked) => toggleAll(Boolean(checked))}
                  />
                </Table.Head>{/if}
              <Table.Head>{bootstrap.i18n.order}</Table.Head>
              <Table.Head>{bootstrap.i18n.expedition}</Table.Head>
              <Table.Head>{bootstrap.i18n.airwaybill}</Table.Head>
              <Table.Head>{bootstrap.i18n.route}</Table.Head>
              <Table.Head>{bootstrap.i18n.packages}</Table.Head>
              <Table.Head class="is-actions">
                {bootstrap.i18n.action}
              </Table.Head>
            </Table.Row>
          {/if}
        </Table.Header>
        <Table.Body>
          {#if bootstrap.rows.length === 0}
            <Table.Row>
              <Table.Cell colspan={7} class="whitespace-normal">
                <Empty.Root
                  class="box-border py-10 md:py-12"
                  role="region"
                  aria-labelledby={`${emptyId}-title`}
                  aria-describedby={`${emptyId}-description`}
                >
                  <Empty.Header>
                    <Empty.Media variant="icon">
                      {#if hasActiveFilters}<IconSearch
                          aria-hidden="true"
                        />{:else if isOrderIssue}<IconCircleCheck
                          aria-hidden="true"
                        />{:else}<IconPackage aria-hidden="true" />{/if}
                    </Empty.Media>
                    <Empty.Title id={`${emptyId}-title`}>
                      {isOrderIssue && !hasActiveFilters
                        ? bootstrap.i18n.emptyIssueTitle
                        : bootstrap.i18n.notFound}
                    </Empty.Title>
                    <Empty.Description id={`${emptyId}-description`}>
                      {hasActiveFilters
                        ? bootstrap.i18n.emptyFilteredDescription
                        : isOrderIssue
                          ? bootstrap.i18n.emptyIssueDescription
                          : bootstrap.i18n.emptyDescription}
                    </Empty.Description>
                  </Empty.Header>
                  {#if hasActiveFilters}
                    <Empty.Content>
                      <Button variant="secondary" disabled={refreshing} onclick={clearFilters} icon={WoopifyX}>
                        {bootstrap.i18n.clear}
                      </Button>
                    </Empty.Content>
                  {/if}
                </Empty.Root>
              </Table.Cell>
            </Table.Row>
          {:else}
            {#each bootstrap.rows as row, rowIndex (row.id)}
              <Table.Row class={selected[row.kaOrderId] ? 'is-selected' : undefined}>
                {#if readOnly}
                  <Table.Cell class="is-row-number">
                    {(bootstrap.pagination.page - 1) * bootstrap.pagination.perPage + rowIndex + 1}
                  </Table.Cell>
                {:else}
                  <Table.Cell class="is-check">
                    {#if !row.selection.title}
                      <KiriofCheckbox
                        checked={Boolean(selected[row.kaOrderId])}
                        disabled={row.selection.disabled ||
                          row.deliveryType !== (isInstant ? 'instant' : 'express')}
                        name="transaction_id[]"
                        value={row.kaOrderId}
                        data-can-pickup={row.selection.canPickup ? '1' : '0'}
                        data-can-print={row.selection.canPrint ? '1' : '0'}
                        aria-label={`Select order ${row.wcOrderId}`}
                        onCheckedChange={(checked) => toggleRow(row, Boolean(checked))}
                      />
                    {:else}
                      <Tooltip content={row.selection.title}>
                        {#snippet trigger()}
                          <KiriofCheckbox
                            checked={Boolean(selected[row.kaOrderId])}
                            disabled={row.selection.disabled ||
                              row.deliveryType !== (isInstant ? 'instant' : 'express')}
                            name="transaction_id[]"
                            value={row.kaOrderId}
                            data-can-pickup={row.selection.canPickup ? '1' : '0'}
                            data-can-print={row.selection.canPrint ? '1' : '0'}
                            aria-label={`Select order ${row.wcOrderId}`}
                            onCheckedChange={(checked) => toggleRow(row, Boolean(checked))}
                          />
                        {/snippet}
                      </Tooltip>
                    {/if}
                  </Table.Cell>
                {/if}
                <Table.Cell>
                  <a class="kiriof-order-link" href={row.wcOrderUrl} target="_blank">
                    #{row.wcOrderId}
                  </a>
                  <strong class="kiriof-row-title">{row.customer.name}</strong>
                  {#if row.customer.phoneInvalid}
                    {#if !row.status.issue}
                      <span class="kiriof-customer-phone !text-destructive">
                        {row.customer.phone || '—'}
                      </span>
                    {:else}
                    <Tooltip content={String(row.status.issue || '')}>
                      {#snippet trigger()}
                        <Button variant="tertiary" accessibilityLabel={String(row.status.issue || '')}>
                          <span class="kiriof-customer-phone !text-destructive">
                            {row.customer.phone || '—'}
                          </span>
                        </Button>
                      {/snippet}
                    </Tooltip>
                    {/if}
                  {:else if row.customer.phone}
                    <a
                      class="kiriof-customer-phone"
                      href={`tel:${formatPhone(row.customer.phone)}`}
                    >
                      {formatPhone(row.customer.phone)}
                    </a>
                  {/if}
                  <span class="kiriof-row-muted">{row.createdAt}</span>
                </Table.Cell>
                <Table.Cell>
                  <div class="kiriof-courier-summary">
                    <CourierLogo code={row.courier.code} service={row.courier.service} />
                    <div class="kiriof-courier-summary__content">
                      <strong class="kiriof-row-title">
                        {row.courier.service}
                      </strong>
                      {#if row.deliveryType === 'instant'}
                        <span class="kiriof-row-muted">
                          {bootstrap.i18n.vehicle}: {row.vehicle ||
                            bootstrap.i18n.vehicleUnavailable}
                        </span>
                      {:else}
                        <Badge
                          tone={normalizeBadgeTone(row.courier.paymentLabel === 'COD' ? 'warning' : 'neutral')}
                          icon={row.courier.paymentLabel === 'COD' ? Banknote : CreditCard}
                        >
                          {row.courier.paymentLabel}
                        </Badge>
                      {/if}
                    </div>
                  </div>
                  <div class="kiriof-shipment-states">
                    {#if row.deliveryType === 'instant'}
                      {@const InstantIcon = instantStatusIcon(row.status)}
                      {#if !row.status.tooltip}
                        <Badge tone={normalizeBadgeTone(row.status.tone)} icon={InstantIcon}>
                          {row.status.label}
                        </Badge>
                      {:else}
                        <Tooltip content={row.status.tooltip || ''}>
                          {#snippet trigger()}
                            <Badge tone={normalizeBadgeTone(row.status.tone)} icon={InstantIcon}>
                              {row.status.label}
                            </Badge>
                          {/snippet}
                        </Tooltip>
                      {/if}
                      {#if row.status.issue}<Tooltip content={String(row.status.issue)}>
                {#snippet trigger()}
                              <Badge tone={normalizeBadgeTone('warning')} icon={TriangleAlert}>
                                {bootstrap.i18n.instantIssue}
                              </Badge>
                {/snippet}
              </Tooltip>{/if}
                    {:else if row.status.issue}
                      <Tooltip content={String(row.status.issue)}>
                        {#snippet trigger()}
                          <Badge tone={normalizeBadgeTone('warning')} icon={TriangleAlert}>
                            {bootstrap.i18n.orderIssue}
                          </Badge>
                        {/snippet}
                      </Tooltip>
                    {:else if row.status.deficit}
                      {@const DeficitIcon = statusIcon(row.status.tone, true, row.status)}
                      <Tooltip content="COD settlement requires action">
                        {#snippet trigger()}
                          <Badge
                            tone={normalizeBadgeTone(row.status.tone)}
                            color="strong"
                            icon={DeficitIcon}
                          >
                            {row.status.label}
                          </Badge>
                        {/snippet}
                      </Tooltip>
                    {:else}
                      {@const ShipmentIcon = statusIcon(row.status.tone, false, row.status)}
                      <Badge tone={normalizeBadgeTone(row.status.tone)} icon={ShipmentIcon}>
                        {row.status.label}
                      </Badge>
                    {/if}
                    {#if row.deliveryType !== 'instant' && row.printStatus === 'unprinted'}
                      <Tooltip content={bootstrap.i18n.unprintedLabel}>
                        {#snippet trigger()}
                          <Badge tone={normalizeBadgeTone('neutral')} icon={WoopifyPrinter}>
                            {bootstrap.i18n.unprintedLabel}
                          </Badge>
                        {/snippet}
                      </Tooltip>
                    {/if}
                  </div>
                </Table.Cell>
                <Table.Cell>
                  <CopyableValue
                    label={bootstrap.i18n.awb}
                    value={row.awb}
                    copyLabel={bootstrap.i18n.copyAwb}
                    copiedLabel={bootstrap.i18n.copied}
                  />
                  <CopyableValue
                    label={bootstrap.i18n.kaOrderId}
                    value={row.kaOrderId}
                    copyLabel={bootstrap.i18n.copyKaOrderId}
                    copiedLabel={bootstrap.i18n.copied}
                  />
                </Table.Cell>
                <Table.Cell>
                  <strong class="kiriof-row-title">{row.route.origin}</strong>
                  <span class="kiriof-route-arrow">↓ To</span>
                  <strong class="kiriof-row-title">
                    {row.route.destination}
                  </strong>
                  {#each row.route.addressLines as line}<span class="kiriof-row-muted">
                      {line}
                    </span>{/each}
                </Table.Cell>
                <Table.Cell>
                  <div class="kiriof-package-fees">
                    <div>
                      <span>{bootstrap.i18n.weight}:</span><strong>
                        {row.package.weight} g{row.package.quantity > 1
                          ? ` × ${row.package.quantity}`
                          : ''}
                      </strong>
                    </div>
                    {#if Math.abs(row.package.actualShipping - row.package.paidShipping) > 0.01}
                      <div>
                        <span>{bootstrap.i18n.actualShipping}:</span><strong>
                          {currency(row.package.actualShipping)}
                        </strong>
                      </div>
                      {#if row.package.shippingDiscount > 0}<div class="is-discount">
                          <span>
                            {row.package.shippingCoupon || bootstrap.i18n.shippingDiscount}:
                          </span><strong>
                            −{currency(row.package.shippingDiscount)}
                          </strong>
                        </div>{/if}
                      <div>
                        <span>{bootstrap.i18n.shippingCost}:</span><strong>
                          {currency(row.package.paidShipping)}
                        </strong>
                      </div>
                    {:else}
                      <div>
                        <span>{bootstrap.i18n.shippingCost}:</span><strong>
                          {currency(row.package.paidShipping)}
                        </strong>
                      </div>
                    {/if}
                    {#if row.package.insurance > 0}<div>
                        <span>{bootstrap.i18n.insurance}:</span><strong>
                          {currency(row.package.insurance)}
                        </strong>
                      </div>{/if}
                    {#if row.package.codFee > 0}<div>
                        <span>{bootstrap.i18n.codFee}:</span><strong>
                          {currency(row.package.codFee)}
                        </strong>
                      </div>{/if}
                    {#if row.package.codValue > 0}<div>
                        <span>{bootstrap.i18n.cod}:</span><strong>
                          {currency(row.package.codValue)}
                        </strong>
                      </div>{/if}
                    {#if row.package.itemDiscount > 0}<div class="is-discount">
                        <span>
                          {row.package.itemCoupon || bootstrap.i18n.itemDiscount}:
                        </span><strong>
                          −{currency(row.package.itemDiscount)}
                        </strong>
                      </div>{/if}
                  </div>
                </Table.Cell>
                <Table.Cell class="is-actions">
                  <ButtonGroup accessibilityLabel={`${bootstrap.i18n.action} #${row.wcOrderId}`}>
                    {#if row.actions.preview}
                      <Tooltip content={bootstrap.i18n.detail}>
                        {#snippet trigger()}
                          <Button
                            accessibilityLabel={bootstrap.i18n.detail}
                            variant="secondary"
                            href={row.detailUrl}
                            icon={WoopifyEye}
                          />
                        {/snippet}
                      </Tooltip>
                    {/if}
                    {#if row.deliveryType === 'instant' && isInstant}
                      {#if row.actions.paymentUrl}<Tooltip content={bootstrap.i18n.scanToPay}>
                        {#snippet trigger()}
                          <Button
                            accessibilityLabel={bootstrap.i18n.scanToPay}
                            variant="secondary"
                            href={row.actions.paymentUrl}
                            icon={WoopifyQrcode}
                          />
                        {/snippet}
                      </Tooltip>{/if}
                      {#if row.actions.reconcile}<Tooltip content={bootstrap.i18n.instantRecheck}>
                        {#snippet trigger()}
                          <Button
                            accessibilityLabel={bootstrap.i18n.instantRecheck}
                            variant="secondary"
                            onclick={() =>
                            (instantOperation = {
                              mode: 'reconcile',
                              id: row.kaOrderId,
                            })}
                            icon={WoopifyRefresh}
                          />
                        {/snippet}
                      </Tooltip>{/if}
                      {#if row.actions.track}
                        <Tooltip content={bootstrap.i18n.liveTracking}>
                          {#snippet trigger()}
                            <Button
                              accessibilityLabel={bootstrap.i18n.liveTracking}
                              variant="secondary"
                              onclick={() =>
                                (instantOperation = {
                                  mode: 'tracking',
                                  id: row.kaOrderId,
                                })}
                              icon={WoopifyMapPin}
                            />
                          {/snippet}
                        </Tooltip>
                      {/if}
                      {#if row.actions.cancel}<Tooltip content={bootstrap.i18n.instantCancel}>
                        {#snippet trigger()}
                          <Button
                            accessibilityLabel={bootstrap.i18n.instantCancel}
                            variant="primary"
                            tone="critical"
                            onclick={() =>
                            (instantOperation = {
                              mode: 'cancel',
                              id: row.kaOrderId,
                            })}
                            icon={WoopifyTrash}
                          />
                        {/snippet}
                      </Tooltip>{/if}
                      {#if row.actions.process}<Tooltip content={bootstrap.i18n.processShipment}>
                        {#snippet trigger()}
                          <Button
                            accessibilityLabel={bootstrap.i18n.processShipment}
                            variant="secondary"
                            onclick={() => openInstantDialog([row.kaOrderId])}
                            icon={WoopifyTruck}
                          />
                        {/snippet}
                      </Tooltip>{/if}
                      {#if row.actions.print}<Tooltip content={bootstrap.i18n.print}>
                        {#snippet trigger()}
                          <Button
                            accessibilityLabel={bootstrap.i18n.print}
                            variant="secondary"
                            onclick={() => openPrintPreview([row.kaOrderId])}
                            icon={WoopifyPrinter}
                          />
                        {/snippet}
                      </Tooltip>{/if}
                    {/if}
                    {#if row.deliveryType !== 'instant'}
                      {#if row.actions.changeOrigin}
                        <Tooltip content={bootstrap.i18n.changeOrigin}>
                          {#snippet trigger()}
                            <Button
                              accessibilityLabel={bootstrap.i18n.changeOrigin}
                              variant="secondary"
                              onclick={() =>
                                (actionDialog = {
                                  kind: 'origin',
                                  data: row.actionData,
                                })}
                              icon={WoopifySwitch2}
                            />
                          {/snippet}
                        </Tooltip>
                      {/if}
                      {#if row.actions.adjustDeficit}
                        <Tooltip content={bootstrap.i18n.adjustDeficit}>
                          {#snippet trigger()}
                            <Button
                              accessibilityLabel={bootstrap.i18n.adjustDeficit}
                              variant="secondary"
                              onclick={() =>
                                (actionDialog = {
                                  kind: 'adjust-deficit',
                                  data: row.actionData,
                                })}
                              icon={WoopifyCashBanknoteEdit}
                            />
                          {/snippet}
                        </Tooltip>
                        <Tooltip content={bootstrap.i18n.cancel}>
                          {#snippet trigger()}
                            <Button
                              accessibilityLabel={bootstrap.i18n.cancel}
                              variant="primary"
                              tone="critical"
                              onclick={() =>
                                (actionDialog = {
                                  kind: 'cancel-deficit',
                                  data: row.actionData,
                                })}
                              icon={WoopifyTrash}
                            />
                          {/snippet}
                        </Tooltip>
                      {:else}
                        {#if row.actions.print}<Tooltip content={bootstrap.i18n.print}>
                        {#snippet trigger()}
                          <Button
                            accessibilityLabel={bootstrap.i18n.print}
                            variant="secondary"
                            onclick={() => openPrintPreview([row.kaOrderId])}
                            icon={WoopifyPrinter}
                          />
                        {/snippet}
                      </Tooltip>{/if}
                        {#if row.actions.cancel}<Tooltip content={bootstrap.i18n.cancel}>
                        {#snippet trigger()}
                          <Button
                            accessibilityLabel={bootstrap.i18n.cancel}
                            variant="primary"
                            tone="critical"
                            onclick={() =>
                              (actionDialog = {
                                kind: 'cancel',
                                data: row.actionData,
                              })}
                            icon={WoopifyTrash}
                          />
                        {/snippet}
                      </Tooltip>{/if}
                      {/if}
                    {/if}
                  </ButtonGroup>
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
  {#if !isInstant}
    <DeferredDialog
      active={pickupDialogOpen}
      load={loadRequestPickupDialog}
      i18n={bootstrap.i18n}
      onClose={() => (pickupDialogOpen = false)}
    >
      {#snippet children({ default: DialogComponent })}
        <DialogComponent
          bind:open={pickupDialogOpen}
          orderIds={pickupOrderIds}
          ajaxUrl={bootstrap.bulk.ajaxUrl}
          nonce={bootstrap.bulk.nonce}
          pickupUrl={bootstrap.bulk.pickupUrl}
          i18n={bootstrap.i18n}
        />
      {/snippet}
    </DeferredDialog>
    <DeferredDialog
      active={actionDialog !== null}
      load={loadTransactionActionDialogs}
      i18n={bootstrap.i18n}
      onClose={() => (actionDialog = null)}
    >
      {#snippet children({ default: DialogComponent })}
        <DialogComponent
          bind:action={actionDialog}
          locations={bootstrap.shipmentLocations}
          locationsUrl={bootstrap.locationsUrl}
          ajaxUrl={bootstrap.bulk.ajaxUrl}
          i18n={bootstrap.i18n}
          onComplete={refreshList}
        />
      {/snippet}
    </DeferredDialog>
  {/if}
  <DeferredDialog
    active={instantOperation !== null}
    load={loadInstantOperationDialog}
    i18n={bootstrap.i18n}
    onClose={() => (instantOperation = null)}
  >
    {#snippet children({ default: DialogComponent })}
      {#if instantOperation}
        <DialogComponent
          mode={instantOperation.mode}
          orderIds={[instantOperation.id]}
          ajaxUrl={bootstrap.bulk.ajaxUrl}
          nonce={bootstrap.bulk.nonce}
          i18n={bootstrap.i18n}
          onClose={(completed) => {
            instantOperation = null;
            if (completed) refreshList();
          }}
        />
      {/if}
    {/snippet}
  </DeferredDialog>
  <DeferredDialog
    active={instantDialogOpen}
    load={loadInstantProcessDialog}
    i18n={bootstrap.i18n}
    onClose={() => (instantDialogOpen = false)}
  >
    {#snippet children({ default: DialogComponent })}
      <DialogComponent
        bind:open={instantDialogOpen}
        orderIds={instantOrderIds}
        ajaxUrl={bootstrap.bulk.ajaxUrl}
        nonce={bootstrap.bulk.nonce}
        i18n={bootstrap.i18n}
        onComplete={refreshList}
      />
    {/snippet}
  </DeferredDialog>
  <DeferredDialog
    active={printPreviewOpen}
    load={loadPrintPreviewDialog}
    i18n={bootstrap.i18n}
    onClose={() => (printPreviewOpen = false)}
  >
    {#snippet children({ default: DialogComponent })}
      <DialogComponent
        deliveryType={isInstant ? 'instant' : 'express'}
        bind:open={printPreviewOpen}
        orderIds={printPreviewOrderIds}
        ajaxUrl={bootstrap.bulk.ajaxUrl}
        nonce={isInstant ? bootstrap.bulk.nonce : bootstrap.bulk.printPreviewNonce}
        i18n={bootstrap.i18n}
      />
    {/snippet}
  </DeferredDialog>
</div>
  </Page>
  {#if bootstrap.toolbar.announcement}<RevampAnnouncementDialog announcement={bootstrap.toolbar.announcement} />{/if}
</AppRoot>
