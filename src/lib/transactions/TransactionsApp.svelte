<script lang="ts">
  const actionTooltipPrefix = $props.id();
  import { AppRoot, Page, Button as HeaderButton } from '@yan-ad/woopify';
  import { Truck as WoopifyTruck } from '@lucide/svelte';
  import { ArrowLeftRight as WoopifySwitch2 } from '@lucide/svelte';
  import { RefreshCw as WoopifyRefresh } from '@lucide/svelte';
  import { QrCode as WoopifyQrcode } from '@lucide/svelte';
  import { Printer as WoopifyPrinter } from '@lucide/svelte';
  import { MapPin as WoopifyMapPin } from '@lucide/svelte';
  import { Eye as WoopifyEye } from '@lucide/svelte';
  import { BanknoteArrowUp as WoopifyCashBanknoteEdit } from '@lucide/svelte';
  import { Badge, Button, ButtonGroup, Tooltip, DataTable, FilterBar, Link } from '@yan-ad/woopify';
  import { TriangleAlert, Undo2, Banknote, CircleCheck, Clock, CreditCard, Package, CircleX } from '@lucide/svelte';
  import CopyableValue from '$lib/ui/CopyableValue.svelte';
  import DeferredDialog from '$lib/ui/DeferredDialog.svelte';
  import AutoRefresh, { AUTO_REFRESH_INTERVALS } from '$lib/ui/AutoRefresh.svelte';
  import { normalizeBadgeTone } from '../admin-list/badge-tone';
  import type { TransactionActionDialog } from './TransactionActionDialogs.svelte';
  import type { InstantOperationMode, InstantStatusPresentation } from './types';
  import type { TransactionFilters, TransactionRow, TransactionsBootstrap } from './types';

  import type { DataTableColumn, DataTablePagination, FilterField, FilterValues, FilterColumn } from '@yan-ad/woopify';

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

  let bootstrap = $state<TransactionsBootstrap>(initialWorkspace());
  function initialFilters(): TransactionFilters {
    return { ...bootstrap.filters };
  }
  let filters = $state<TransactionFilters>(initialFilters());
  let selected = $state<Record<string, boolean>>({});
  let refreshing = $state(false);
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

  export function updateBootstrap(next: TransactionsBootstrap): void {
    bootstrap = structuredClone(next);
    filters = { ...next.filters };
    selected = {};
    instantDialogOpen = false;
    instantOperation = null;
    pickupDialogOpen = false;
    actionDialog = null;
    printPreviewOpen = false;
  }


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
      (filters.print_status && filters.print_status !== 'all') ||
        filters.date_from || filters.date_to || (filters.month && filters.month !== 'all'),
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

  function changeSelection(ids: string[]): void {
    const selectedIds = new Set(ids);
    selected = Object.fromEntries(bootstrap.rows
      .filter((row) => selectedIds.has(String(row.id)))
      .map((row) => [row.kaOrderId, true]));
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
    if (refreshing || value === scopeValue) return;
    if (value !== 'order-issue' && value !== 'regular' && value !== 'instant') return;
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

  const filterFields = $derived<FilterField[]>([
    { key: 'query', label: bootstrap.i18n.search, type: 'values', spaced: true },
    ...(!isOrderIssue ? [{ key: 'status', label: bootstrap.i18n.status, type: 'options' as const, options: visibleStatusOptions, searchable: true }] : []),
    ...(!isInstant ? [{ key: 'cod', label: bootstrap.i18n.allPayment, type: 'options' as const, options: [{ value: '1', label: bootstrap.i18n.cod }, { value: '0', label: bootstrap.i18n.nonCod }] }] : []),
    { key: 'courier', label: bootstrap.i18n.allCouriers, type: 'options', options: courierOptions, searchable: true },
    { key: 'print', label: bootstrap.i18n.allPrints, type: 'options', options: [{ value: '1', label: bootstrap.i18n.printed }, { value: '0', label: bootstrap.i18n.unprinted }] },
    { key: 'date', label: bootstrap.i18n.allDates, type: 'dateRange' },
  ]);
  function optionValues(value: string): string[] {
    return value && value !== 'all' ? value.split(',').filter(Boolean) : [];
  }
  function initialDateValues(): string[] {
    if (filters.date_from || filters.date_to) return [filters.date_from || filters.date_to!, filters.date_to || filters.date_from!];
    if (/^\d{4}-\d{2}$/.test(filters.month)) {
      const [year, month] = filters.month.split('-').map(Number);
      return [`${filters.month}-01`, `${filters.month}-${new Date(year, month, 0).getDate()}`];
    }
    return [];
  }
  const filterValues = $derived<FilterValues>({
    query: filters.key ? [filters.key] : [],
    status: isOrderIssue ? [] : optionValues(filters.status),
    cod: isInstant ? [] : optionValues(filters.cod),
    courier: optionValues(filters.courier),
    print: optionValues(filters.print_status),
    date: initialDateValues(),
  });
  function changeFilters(values: FilterValues, changedKey: string | null): void {
    if (refreshing) return;
    filters.key = (values.query ?? []).join(' ');
    filters.status = isOrderIssue ? 'order-issue' : (values.status ?? []).join(',') || 'all';
    filters.cod = isInstant ? '' : (values.cod ?? []).at(-1) ?? '';
    filters.courier = (values.courier ?? []).join(',');
    filters.print_status = (values.print ?? []).at(-1) ?? '';
    const dateChanged = changedKey === 'date' || changedKey === null;
    if (dateChanged) {
      filters.date_from = values.date?.[0] ?? '';
      filters.date_to = values.date?.[1] ?? values.date?.[0] ?? '';
      filters.month = '';
    }
    selected = {};
    void navigate({
      key: filters.key, status: filters.status, cod: filters.cod,
      courier: filters.courier, print_status: filters.print_status,
      ...(dateChanged ? { month: '', date_from: filters.date_from ?? '', date_to: filters.date_to ?? '', date_range_invalid: '' } : {}),
    });
  }
  function changePagination(next: DataTablePagination): void {
    if (refreshing || (next.pageIndex === bootstrap.pagination.page - 1 && next.pageSize === bootstrap.pagination.perPage)) return;
    selected = {};
    void navigate({ cpage: String(next.pageSize === bootstrap.pagination.perPage ? next.pageIndex + 1 : 1), per_page: String(next.pageSize) });
  }
  function isCancelled(row: TransactionRow): boolean {
    return row.cancelled === true || row.status.key === 'canceled';
  }

  const actionColumnSize = $derived(Math.max(44, ...bootstrap.rows.map((row) => {
    const actions = row.actions;
    let count = Number(Boolean(actions.preview));
    if (row.deliveryType === 'instant' && isInstant) {
      count += [actions.paymentUrl, actions.reconcile, actions.track, actions.cancel, actions.process, actions.print].filter(Boolean).length;
    } else if (row.deliveryType !== 'instant') {
      count += Number(Boolean(actions.changeOrigin));
      count += actions.adjustDeficit ? 2 : Number(Boolean(actions.print)) + Number(Boolean(actions.cancel));
    }
    return count * 28 + 24;
  })));

  let configuredColumns = $state<FilterColumn[]>([]);
  const columns = $derived<DataTableColumn<TransactionRow>[]>([
    { id: 'order', header: 'Order', cell: orderCell },
    { id: 'customer', header: 'Customer', accessor: (row: TransactionRow) => row.customer.name },
    { id: 'phone', header: 'Phone', cell: phoneCell },
    { id: 'created', header: 'Created', accessor: (row: TransactionRow) => row.createdAt },
    { id: 'service', header: 'Service', accessor: (row: TransactionRow) => row.courier.service },
    { id: 'payment', header: bootstrap.i18n.paymentColumn || 'Payment', cell: paymentCell },
    { id: 'status', header: bootstrap.i18n.statusColumn || 'Status', cell: statusCell },
    { id: 'printed', header: bootstrap.i18n.printed, cell: printedCell },
    { id: 'awb', header: bootstrap.i18n.airwaybill, cell: awbCell },
    { id: 'kaOrderId', header: bootstrap.i18n.kaOrderId, cell: kaOrderCell },
    { id: 'origin', header: 'Origin', accessor: (row: TransactionRow) => row.route.origin },
    { id: 'destination', header: 'Destination', accessor: (row: TransactionRow) => row.route.destination },
    ...Array.from({ length: Math.max(0, ...bootstrap.rows.map((row) => row.route.addressLines.length)) }, (_, index) => ({ id: `address-${index}`, header: `Address ${index + 1}`, accessor: (row: TransactionRow) => row.route.addressLines[index] || '—' })),
    { id: 'weight', header: bootstrap.i18n.weight, accessor: (row: TransactionRow) => `${row.package.weight} g` },
    { id: 'quantity', header: bootstrap.i18n.packages, accessor: (row: TransactionRow) => row.package.quantity },
    ...(['actualShipping', 'paidShipping', 'shippingDiscount', 'insurance', 'codFee', 'codValue', 'itemDiscount'] as const).map((key) => ({ id: key, header: bootstrap.i18n[key === 'paidShipping' ? 'shippingCost' : key === 'codValue' ? 'cod' : key] || key, accessor: (row: TransactionRow) => currency(row.package[key]) })),
    { id: 'shippingCoupon', header: 'Shipping coupon', accessor: (row: TransactionRow) => row.package.shippingCoupon || '—' },
    { id: 'itemCoupon', header: 'Item coupon', accessor: (row: TransactionRow) => row.package.itemCoupon || '—' },
    ...(isInstant ? [{ id: 'vehicle', header: bootstrap.i18n.vehicle, accessor: (row: TransactionRow) => row.vehicle || bootstrap.i18n.vehicleUnavailable }] : []),
  ].map((column) => ({
    ...column,
    sortable: false,
    cell: column.cell ?? plainTextCell,
    size: ({ order: Math.max(80, ...bootstrap.rows.map((row) => (`#${row.wcOrderId}`.length * 8) + 32)), customer: 160, phone: 160, created: 160,
      service: 150, payment: 110, status: 150,
      printed: 120, weight: 100, quantity: 100, actions: 200 } as Record<string, number>)[column.id] ?? 160,
  })));

  const columnOptions = $derived.by<FilterColumn[]>(() => {
    const available = new Map(columns.map((column) => [column.id, column]));
    const retained = configuredColumns.filter((setting) => available.has(setting.key));
    const configured = new Set(retained.map((setting) => setting.key));
    return [
      ...retained.map((setting) => ({ ...setting, label: available.get(setting.key)!.header })),
      ...columns.filter((column) => !configured.has(column.id))
        .map((column) => ({ key: column.id, label: column.header, visible: true })),
    ];
  });
  const visibleColumns = $derived(columnOptions
    .filter((setting) => setting.visible !== false)
    .map((setting) => columns.find((column) => column.id === setting.key)!));
</script>

  {#snippet headerMenu()}
    {#each bootstrap.toolbar.menu?.items ?? [] as item}
      <HeaderButton variant="tertiary" href={item.href} target="_blank">{item.label}</HeaderButton>
    {/each}
  {/snippet}

{#snippet plainTextCell({ row, value }: { row: TransactionRow; value: unknown })}
  <span class:line-through={isCancelled(row)} class:opacity-75={isCancelled(row)}>{String(value ?? '')}</span>
{/snippet}
{#snippet orderCell({ row }: { row: TransactionRow; value: unknown })}
  <strong class:line-through={isCancelled(row)} class:opacity-75={isCancelled(row)}><Link href={row.wcOrderUrl} target="_blank" tone="neutral">#{row.wcOrderId}</Link></strong>
{/snippet}
{#snippet phoneCell({ row }: { row: TransactionRow; value: unknown })}
  {#if row.customer.phoneInvalid}
    <Tooltip content={String(row.status.issue || 'Invalid phone number')}>{#snippet trigger()}<span class:line-through={isCancelled(row)} class:opacity-75={isCancelled(row)}>{row.customer.phone || '—'}</span>{/snippet}</Tooltip>
  {:else if row.customer.phone}<span class:line-through={isCancelled(row)} class:opacity-75={isCancelled(row)}><Link href={`tel:${formatPhone(row.customer.phone)}`} tone="neutral">{formatPhone(row.customer.phone)}</Link></span>{:else}—{/if}
{/snippet}
{#snippet paymentCell({ row }: { row: TransactionRow; value: unknown })}
  <Badge tone={normalizeBadgeTone(row.courier.paymentLabel === 'COD' ? 'warning' : 'neutral')} icon={row.courier.paymentLabel === 'COD' ? Banknote : CreditCard}>{row.courier.paymentLabel || '—'}</Badge>
{/snippet}
{#snippet shipmentBadge(row: TransactionRow)}
  <Badge tone={normalizeBadgeTone(row.status.issue && row.deliveryType !== 'instant' ? 'warning' : row.status.tone)} icon={row.deliveryType === 'instant' ? instantStatusIcon(row.status) : statusIcon(row.status.tone, row.status.deficit, row.status)}>
    {row.status.issue && row.deliveryType !== 'instant' ? bootstrap.i18n.orderIssue : row.status.label}
  </Badge>
{/snippet}
{#snippet statusCell({ row }: { row: TransactionRow; value: unknown })}
  {@const hint = row.status.tooltip || (row.status.issue ? String(row.status.issue) : row.status.deficit ? 'COD settlement requires action' : '')}
  {#if hint}<Tooltip content={hint}>{#snippet trigger()}{@render shipmentBadge(row)}{/snippet}</Tooltip>{:else}{@render shipmentBadge(row)}{/if}
{/snippet}
{#snippet printedCell({ row }: { row: TransactionRow; value: unknown })}
  <Badge tone={row.printStatus === 'printed' ? 'success' : 'neutral'} icon={WoopifyPrinter}>{row.printStatus === 'printed' ? bootstrap.i18n.printed : bootstrap.i18n.unprinted}</Badge>
{/snippet}
{#snippet awbCell({ row }: { row: TransactionRow; value: unknown })}
  <div class={isCancelled(row) ? '[&_code]:line-through [&_code]:opacity-75' : undefined}>
  <CopyableValue label="" value={row.awb} copyLabel={bootstrap.i18n.copyAwb} copiedLabel={bootstrap.i18n.copied} />
  </div>
{/snippet}
{#snippet kaOrderCell({ row }: { row: TransactionRow; value: unknown })}
  <div class={isCancelled(row) ? '[&_code]:line-through [&_code]:opacity-75' : undefined}>
  <CopyableValue label="" value={row.kaOrderId} copyLabel={bootstrap.i18n.copyKaOrderId} copiedLabel={bootstrap.i18n.copied} />
  </div>
{/snippet}
{#snippet actionsCell({ row }: { row: TransactionRow })}
  <ButtonGroup gap="none" accessibilityLabel={`${bootstrap.i18n.action} #${row.wcOrderId}`}>
    {#if row.actions.preview}
      
          <Button interestFor={`${actionTooltipPrefix}-${row.id}-0`}
            accessibilityLabel={bootstrap.i18n.detail}
            variant="secondary"
            href={row.detailUrl}
            icon={WoopifyEye}
          />
        
    {/if}
    {#if row.deliveryType === 'instant' && isInstant}
      {#if row.actions.paymentUrl}
          <Button interestFor={`${actionTooltipPrefix}-${row.id}-1`}
            accessibilityLabel={bootstrap.i18n.scanToPay}
            variant="secondary"
            href={row.actions.paymentUrl}
            icon={WoopifyQrcode}
          />
        {/if}
      {#if row.actions.reconcile}
          <Button interestFor={`${actionTooltipPrefix}-${row.id}-2`}
            accessibilityLabel={bootstrap.i18n.instantRecheck}
            variant="secondary"
            onclick={() =>
            (instantOperation = {
              mode: 'reconcile',
              id: row.kaOrderId,
            })}
            icon={WoopifyRefresh}
          />
        {/if}
      {#if row.actions.track}
        
            <Button interestFor={`${actionTooltipPrefix}-${row.id}-3`}
              accessibilityLabel={bootstrap.i18n.liveTracking}
              variant="secondary"
              onclick={() =>
                (instantOperation = {
                  mode: 'tracking',
                  id: row.kaOrderId,
                })}
              icon={WoopifyMapPin}
            />
          
      {/if}
      {#if row.actions.cancel}
          <Button interestFor={`${actionTooltipPrefix}-${row.id}-4`}
            accessibilityLabel={bootstrap.i18n.instantCancel}
            variant="secondary"
            tone="critical"
            onclick={() =>
            (instantOperation = {
              mode: 'cancel',
              id: row.kaOrderId,
            })}
            icon={CircleX}
          />
        {/if}
      {#if row.actions.process}
          <Button interestFor={`${actionTooltipPrefix}-${row.id}-5`}
            accessibilityLabel={bootstrap.i18n.processShipment}
            variant="secondary"
            onclick={() => openInstantDialog([row.kaOrderId])}
            icon={WoopifyTruck}
          />
        {/if}
      {#if row.actions.print}
          <Button interestFor={`${actionTooltipPrefix}-${row.id}-6`}
            accessibilityLabel={bootstrap.i18n.print}
            variant="secondary"
            onclick={() => openPrintPreview([row.kaOrderId])}
            icon={WoopifyPrinter}
          />
        {/if}
    {/if}
    {#if row.deliveryType !== 'instant'}
      {#if row.actions.changeOrigin}
        
            <Button interestFor={`${actionTooltipPrefix}-${row.id}-7`}
              accessibilityLabel={bootstrap.i18n.changeOrigin}
              variant="secondary"
              onclick={() =>
                (actionDialog = {
                  kind: 'origin',
                  data: row.actionData,
                })}
              icon={WoopifySwitch2}
            />
          
      {/if}
      {#if row.actions.adjustDeficit}
        
            <Button interestFor={`${actionTooltipPrefix}-${row.id}-8`}
              accessibilityLabel={bootstrap.i18n.adjustDeficit}
              variant="secondary"
              onclick={() =>
                (actionDialog = {
                  kind: 'adjust-deficit',
                  data: row.actionData,
                })}
              icon={WoopifyCashBanknoteEdit}
            />
          
        
            <Button interestFor={`${actionTooltipPrefix}-${row.id}-9`}
              accessibilityLabel={bootstrap.i18n.cancel}
              variant="secondary"
              tone="critical"
              onclick={() =>
                (actionDialog = {
                  kind: 'cancel-deficit',
                  data: row.actionData,
                })}
              icon={CircleX}
            />
          
      {:else}
        {#if row.actions.print}
          <Button interestFor={`${actionTooltipPrefix}-${row.id}-10`}
            accessibilityLabel={bootstrap.i18n.print}
            variant="secondary"
            onclick={() => openPrintPreview([row.kaOrderId])}
            icon={WoopifyPrinter}
          />
        {/if}
        {#if row.actions.cancel}
          <Button interestFor={`${actionTooltipPrefix}-${row.id}-11`}
            accessibilityLabel={bootstrap.i18n.cancel}
            variant="secondary"
            tone="critical"
            onclick={() =>
              (actionDialog = {
                kind: 'cancel',
                data: row.actionData,
              })}
            icon={CircleX}
          />
        {/if}
      {/if}
    {/if}
  </ButtonGroup>
<Tooltip id={`${actionTooltipPrefix}-${row.id}-0`} content={bootstrap.i18n.detail} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-1`} content={bootstrap.i18n.scanToPay} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-2`} content={bootstrap.i18n.instantRecheck} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-3`} content={bootstrap.i18n.liveTracking} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-4`} content={bootstrap.i18n.instantCancel} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-5`} content={bootstrap.i18n.processShipment} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-6`} content={bootstrap.i18n.print} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-7`} content={bootstrap.i18n.changeOrigin} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-8`} content={bootstrap.i18n.adjustDeficit} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-9`} content={bootstrap.i18n.cancel} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-10`} content={bootstrap.i18n.print} />
<Tooltip id={`${actionTooltipPrefix}-${row.id}-11`} content={bootstrap.i18n.cancel} />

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
<div>

  {#key visibleColumns.map((column) => column.id).join('|')}
  <DataTable
    rowActionsCell={actionsCell}
    rowActionsSize={actionColumnSize}
    rowActionsLabel={bootstrap.i18n.action}
    data={bootstrap.rows}
    columns={visibleColumns}
    getRowId={(row) => String(row.id)}
    accessibilityLabel={bootstrap.toolbar.title}
    selectable={!readOnly}
    rowSelectionDisabled={(row) => readOnly || row.selection.disabled || row.deliveryType !== (isInstant ? 'instant' : 'express')}
    bind:selectedIds={() => bootstrap.rows.filter((row) => selected[row.kaOrderId]).map((row) => String(row.id)), changeSelection}
    showFilterBar={false}
    manual
    rowCount={bootstrap.pagination.total}
    pagination={{ pageIndex: bootstrap.pagination.page - 1, pageSize: bootstrap.pagination.perPage }}
    onpaginationchange={changePagination}
    onfilterchange={(values) => changeFilters(values, null)}
    loading={refreshing}
    emptyHeading={isOrderIssue && !hasActiveFilters ? bootstrap.i18n.emptyIssueTitle : bootstrap.i18n.notFound}
    emptyDescription={hasActiveFilters ? bootstrap.i18n.emptyFilteredDescription : isOrderIssue ? bootstrap.i18n.emptyIssueDescription : bootstrap.i18n.emptyDescription}
    emptyActionLabel={bootstrap.i18n.clearFilters}
  >
    {#snippet toolbar()}
  <FilterBar
    fields={filterFields}
    values={filterValues}
    onchange={changeFilters}
    scopeOptions={scopeTabs}
    scope={scopeValue}
    scopeLabel={bootstrap.i18n.transactionScope}
    onscopechange={changeScope}
    columns={columnOptions}
    oncolumnschange={(next) => (configuredColumns = next)}
    viewOptions
    sortLabel={bootstrap.i18n.rowsPerPage || 'Rows per page'}
    sortOptions={[25, 50, 100].map((value) => ({ value: String(value), label: String(value) }))}
    sortBy={String(bootstrap.pagination.perPage)}
    onsortchange={(value) => {
      const pageSize = Number(value);
      if ([25, 50, 100].includes(pageSize) && pageSize !== bootstrap.pagination.perPage)
        changePagination({ pageIndex: 0, pageSize });
    }}
  />
    {/snippet}
  </DataTable>
  {/key}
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
  {#if bootstrap.toolbar.announcement}{#await import('$lib/ui/RevampAnnouncementDialog.svelte') then dialog}<dialog.default announcement={bootstrap.toolbar.announcement} />{/await}{/if}
</AppRoot>
