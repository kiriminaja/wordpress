<script lang="ts">
    import { kiriof_money_format } from "$lib/wordpress/money";
    const actionTooltipPrefix = $props.id();
    import { Page } from "@yan-ad/woopify";
    import { Truck as WoopifyTruck } from "@lucide/svelte";
    import { ArrowLeftRight as WoopifySwitch2 } from "@lucide/svelte";
    import { RefreshCw as WoopifyRefresh } from "@lucide/svelte";
    import { QrCode as WoopifyQrcode } from "@lucide/svelte";
    import { Printer as WoopifyPrinter } from "@lucide/svelte";
    import { MapPin as WoopifyMapPin } from "@lucide/svelte";
    import { Eye as WoopifyEye } from "@lucide/svelte";
    import { BanknoteArrowUp as WoopifyCashBanknoteEdit } from "@lucide/svelte";
    import {
        Badge,
        Button,
        ButtonGroup,
        Tooltip,
        DataTable,
        FilterBar,
        Link,
    } from "@yan-ad/woopify";
    import {
        TriangleAlert,
        Undo2,
        Banknote,
        CircleCheck,
        Clock,
        CreditCard,
        Package,
        CircleX,
    } from "@lucide/svelte";
    import CopyableValue from "$lib/ui/CopyableValue.svelte";
    import DeferredDialog from "$lib/ui/DeferredDialog.svelte";
    import AutoRefresh, {
        AUTO_REFRESH_INTERVALS,
    } from "$lib/ui/AutoRefresh.svelte";
    import { normalizeBadgeTone } from "../admin-list/badge-tone";
    import type { TransactionActionDialog } from "./TransactionActionDialogs.svelte";
    import type {
        InstantOperationMode,
        InstantStatusPresentation,
    } from "./types";
    import type {
        TransactionFilters,
        TransactionRow,
        TransactionsBootstrap,
    } from "./types";

    import type {
        DataTableColumn,
        DataTablePagination,
        FilterField,
        FilterValues,
        FilterColumn,
    } from "@yan-ad/woopify";

    const loadInstantProcessDialog = () =>
        import("./InstantProcessDialog.svelte");
    const loadRequestPickupDialog = () =>
        import("./RequestPickupDialog.svelte");
    const loadTransactionActionDialogs = () =>
        import("./TransactionActionDialogs.svelte");
    const loadInstantOperationDialog = () =>
        import("./InstantOperationDialog.svelte");
    const loadPrintPreviewDialog = () =>
        import("$lib/ui/PrintPreviewDialog.svelte");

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

    const isOrderIssue = $derived(filters.status === "order-issue");
    const isInstant = $derived(
        !isOrderIssue && filters.delivery_type === "instant",
    );
    const readOnly = $derived(isOrderIssue);
    const selectedRows = $derived(
        readOnly
            ? []
            : bootstrap.rows.filter(
                  (row) =>
                      row.deliveryType ===
                          (isInstant ? "instant" : "express") &&
                      !row.selection.disabled &&
                      selected[String(row.id)],
              ),
    );
    const selectableRows = $derived(
        readOnly
            ? []
            : bootstrap.rows.filter(
                  (row) =>
                      row.deliveryType ===
                          (isInstant ? "instant" : "express") &&
                      !row.selection.disabled,
              ),
    );
    const selectedPickupCount = $derived(
        selectedRows.filter((row) => row.selection.canPickup).length,
    );
    const selectedProcessCount = $derived(
        selectedRows.filter((row) => row.selection.canProcess).length,
    );
    const processOrderIds = $derived(
        selectedRows
            .filter((row) => row.selection.canProcess)
            .map((row) => row.kaOrderId),
    );
    const selectedPrintCount = $derived(
        selectedRows.filter((row) => row.selection.canPrint).length,
    );
    const selectedCount = $derived(selectedRows.length);
    const courierOptions = $derived(bootstrap.couriers);
    const visibleStatusOptions = $derived(
        bootstrap.statusOptions.filter(
            (option) =>
                option.value !== "order-issue" && option.value !== "all",
        ),
    );
    const pickupOrderIds = $derived(
        selectedRows
            .filter((row) => row.selection.canPickup)
            .map((row) => row.kaOrderId),
    );
    const hasActiveFilters = $derived(
        Boolean(
            filters.key.trim() ||
            (!isOrderIssue && filters.status && filters.status !== "all") ||
            (filters.cod && filters.cod !== "all") ||
            (filters.courier && filters.courier !== "all") ||
            (filters.print_status && filters.print_status !== "all") ||
            filters.date_from ||
            filters.date_to ||
            (filters.month && filters.month !== "all") ||
            filters.pickup_from ||
            filters.pickup_to ||
            filters.shipped_from ||
            filters.shipped_to ||
            filters.finished_from ||
            filters.finished_to ||
            filters.awb ||
            filters.ka_order_id ||
            filters.order_number ||
            filters.customer ||
            filters.product,
        ),
    );
    const scopeValue = $derived(
        isOrderIssue ? "order-issue" : isInstant ? "instant" : "regular",
    );
    // Only pending work earns a counter; a zero just takes up space.
    const scopeTabs = $derived([
        {
            value: "regular",
            label: `${bootstrap.i18n.regularDelivery}${bootstrap.deliveryCounts?.regular ? ` (${bootstrap.deliveryCounts.regular})` : ""}`,
        },
        {
            value: "instant",
            label: `${bootstrap.i18n.instantDelivery}${bootstrap.deliveryCounts?.instant ? ` (${bootstrap.deliveryCounts.instant})` : ""}`,
        },
        // Order Issue remains an Express-only local status workspace.
        {
            value: "order-issue",
            label: `${bootstrap.i18n.orderIssue}${bootstrap.deliveryCounts?.issue ? ` (${bootstrap.deliveryCounts.issue})` : ""}`,
        },
    ]);

    function buildUrl(values: Record<string, string>): URL {
        const url = new URL(window.location.href);
        url.searchParams.set(
            "delivery_type",
            values.delivery_type || (isInstant ? "instant" : "express"),
        );
        for (const [key, value] of Object.entries(values)) {
            if (value) url.searchParams.set(key, value);
            else url.searchParams.delete(key);
        }
        url.searchParams.delete("search_by");
        // Pagination resets to page 1 whenever a filter or workspace changes.
        if (!("cpage" in values))
            url.searchParams.set(
                "cpage",
                Object.keys(values).length === 0
                    ? String(bootstrap.pagination.page)
                    : "1",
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
        selected = Object.fromEntries(
            bootstrap.rows
                .filter((row) => selectedIds.has(String(row.id)))
                .map((row) => [String(row.id), true]),
        );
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
            selectedRows
                .filter((row) => row.selection.canPrint)
                .map((row) => row.kaOrderId),
        );
    }

    function formatPhone(phone: string): string {
        const value = phone.trim();
        if (!value) return "";

        const digits = value.replace(/\D/g, "");
        if (!digits) return value;
        if (digits.startsWith("62")) return `+${digits}`;
        if (digits.startsWith("0")) return `+62${digits.slice(1)}`;
        if (digits.startsWith("8")) return `+62${digits}`;
        return `+${digits}`;
    }

    /** Preserve the shared Instant status precedence with Badge-compatible icons. */
    function instantStatusIcon(status: InstantStatusPresentation) {
        if (status.key === "waiting_for_shipment") return Package;
        if (status.key === "on_delivery") return WoopifyTruck;
        if (
            status.key === "shipment_problem" ||
            status.key === "need_confirmation"
        )
            return TriangleAlert;
        switch (status.tone) {
            case "success":
                return CircleCheck;
            case "danger":
            case "critical":
                return CircleX;
            case "warning":
                return TriangleAlert;
            case "teal":
                return WoopifyTruck;
            case "primary":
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
        tone: TransactionRow["status"]["tone"],
        deficit: boolean,
        status: TransactionRow["status"],
    ) {
        if (deficit) return TriangleAlert;
        switch (status.key) {
            case "request_pickup":
            case "pending":
            case "wc-pending":
            case "wc-on-hold":
                return Clock;
            case "shipped":
                return WoopifyTruck;
            case "finished":
            case "wc-completed":
                return CircleCheck;
            case "return":
            case "returned":
                return Undo2;
            case "canceled":
            case "rejected":
            case "wc-cancelled":
            case "wc-failed":
            case "wc-refunded":
                return CircleX;
            case "invalid_recipient_phone":
                return TriangleAlert;
            case "new":
                return Package;
        }
        switch (tone) {
            case "success":
                return CircleCheck;
            case "teal":
                return WoopifyTruck;
            case "warning":
            case "caution":
                return Clock;
            case "danger":
            case "critical":
                return CircleX;
            default:
                return Package;
        }
    }

    function changeScope(value: string): void {
        if (refreshing || value === scopeValue) return;
        if (
            value !== "order-issue" &&
            value !== "regular" &&
            value !== "instant"
        )
            return;
        selected = {};
        pickupDialogOpen = false;
        actionDialog = null;
        printPreviewOpen = false;
        printPreviewOrderIds = [];
        void navigate({
            delivery_type: value === "instant" ? "instant" : "express",
            key: "",
            month: "",
            date_from: "",
            date_to: "",
            date_range_invalid: "",
            pickup_from: "",
            pickup_to: "",
            shipped_from: "",
            shipped_to: "",
            finished_from: "",
            finished_to: "",
            pickup_range_invalid: "",
            shipped_range_invalid: "",
            finished_range_invalid: "",
            awb: "",
            ka_order_id: "",
            order_number: "",
            customer: "",
            product: "",
            status: value === "order-issue" ? "order-issue" : "all",
            cod: "",
            courier: "",
            print_status: "",
        });
    }

    const filterFields = $derived<FilterField[]>([
        {
            key: "status",
            label: bootstrap.i18n.shipmentStatusFilter || "Shipment status",
            type: "options",
            options: visibleStatusOptions,
            searchable: true,
        },
        {
            key: "cod",
            label: bootstrap.i18n.paymentFilter || "Payment",
            type: "options",
            options: [
                { value: "1", label: bootstrap.i18n.cod },
                { value: "0", label: bootstrap.i18n.nonCod },
            ],
        },
        {
            key: "print",
            label: bootstrap.i18n.printStatusFilter || "Print status",
            type: "options",
            options: [
                { value: "1", label: bootstrap.i18n.printed },
                { value: "0", label: bootstrap.i18n.unprinted },
            ],
        },
        {
            key: "courier",
            label: bootstrap.i18n.courierFilter || "Courier",
            type: "options",
            options: courierOptions,
            searchable: true,
        },
        {
            key: "date",
            label: bootstrap.i18n.createdAtFilter || "Created at",
            type: "dateRange",
        },
        {
            key: "pickup_date",
            label: bootstrap.i18n.pickupAtFilter || "Pickup at",
            type: "dateRange",
        },
        {
            key: "shipped_date",
            label: bootstrap.i18n.shippedAtFilter || "Shipped at",
            type: "dateRange",
        },
        {
            key: "finished_date",
            label: bootstrap.i18n.finishedAtFilter || "Finish at",
            type: "dateRange",
        },
        {
            key: "awb",
            label: bootstrap.i18n.awbFilter || "AWB",
            type: "values",
            spaced: false,
        },
        {
            key: "ka_order_id",
            label: bootstrap.i18n.kaOrderIdFilter || "KA Order ID",
            type: "values",
            spaced: false,
        },
        // Prefer Order Number for unprefixed text without adding an unknown query field.
        {
            key: "order_number",
            label: bootstrap.i18n.orderNumberFilter || "Order Number",
            type: "values",
            spaced: false,
            match: () => true,
        },
        // Woopify's spaced mode preserves each multiword name between commas.
        {
            key: "customer",
            label: bootstrap.i18n.customerFilter || "Customer",
            type: "values",
            spaced: true,
        },
        {
            key: "product",
            label: bootstrap.i18n.productFilter || "Product",
            type: "values",
            spaced: true,
        },
    ]);
    function optionValues(value?: string): string[] {
        return value !== "all" ? textValues(value) : [];
    }
    function textValues(value?: string): string[] {
        return value
            ? value
                  .split(",")
                  .map((token) => token.trim())
                  .filter(Boolean)
            : [];
    }
    function dateValues(from?: string, to?: string): string[] {
        return from || to ? [from || to!, to || from!] : [];
    }
    function initialDateValues(): string[] {
        if (filters.date_from || filters.date_to)
            return [
                filters.date_from || filters.date_to!,
                filters.date_to || filters.date_from!,
            ];
        if (/^\d{4}-\d{2}$/.test(filters.month)) {
            const [year, month] = filters.month.split("-").map(Number);
            return [
                `${filters.month}-01`,
                `${filters.month}-${new Date(year, month, 0).getDate()}`,
            ];
        }
        return [];
    }
    const filterValues = $derived<FilterValues>({
        status: isOrderIssue ? [] : optionValues(filters.status),
        cod: optionValues(filters.cod),
        print: optionValues(filters.print_status),
        courier: optionValues(filters.courier),
        date: initialDateValues(),
        pickup_date: dateValues(filters.pickup_from, filters.pickup_to),
        shipped_date: dateValues(filters.shipped_from, filters.shipped_to),
        finished_date: dateValues(filters.finished_from, filters.finished_to),
        awb: textValues(filters.awb),
        ka_order_id: textValues(filters.ka_order_id),
        order_number: textValues(filters.order_number || filters.key),
        customer: textValues(filters.customer),
        product: textValues(filters.product),
    });
    function changeFilters(
        values: FilterValues,
        changedKey: string | null,
    ): void {
        if (refreshing) return;
        filters.key = "";
        filters.status = isOrderIssue
            ? "order-issue"
            : (values.status ?? []).join(",") || "all";
        filters.cod = (values.cod ?? []).join(",");
        filters.courier = (values.courier ?? []).join(",");
        filters.print_status = (values.print ?? []).join(",");
        filters.awb = (values.awb ?? []).join(",");
        filters.ka_order_id = (values.ka_order_id ?? []).join(",");
        filters.order_number = (values.order_number ?? []).join(",");
        filters.customer = (values.customer ?? []).join(",");
        filters.product = (values.product ?? []).join(",");
        filters.pickup_from = values.pickup_date?.[0] ?? "";
        filters.pickup_to =
            values.pickup_date?.[1] ?? values.pickup_date?.[0] ?? "";
        filters.shipped_from = values.shipped_date?.[0] ?? "";
        filters.shipped_to =
            values.shipped_date?.[1] ?? values.shipped_date?.[0] ?? "";
        filters.finished_from = values.finished_date?.[0] ?? "";
        filters.finished_to =
            values.finished_date?.[1] ?? values.finished_date?.[0] ?? "";
        const dateChanged = changedKey === "date" || changedKey === null;
        if (dateChanged) {
            filters.date_from = values.date?.[0] ?? "";
            filters.date_to = values.date?.[1] ?? values.date?.[0] ?? "";
            filters.month = "";
        }
        selected = {};
        void navigate({
            key: filters.key,
            status: filters.status,
            cod: filters.cod,
            courier: filters.courier,
            print_status: filters.print_status,
            pickup_from: filters.pickup_from,
            pickup_to: filters.pickup_to,
            shipped_from: filters.shipped_from,
            shipped_to: filters.shipped_to,
            finished_from: filters.finished_from,
            finished_to: filters.finished_to,
            ...(changedKey === "pickup_date" || changedKey === null
                ? { pickup_range_invalid: "" }
                : {}),
            ...(changedKey === "shipped_date" || changedKey === null
                ? { shipped_range_invalid: "" }
                : {}),
            ...(changedKey === "finished_date" || changedKey === null
                ? { finished_range_invalid: "" }
                : {}),
            awb: filters.awb,
            ka_order_id: filters.ka_order_id,
            order_number: filters.order_number,
            customer: filters.customer,
            product: filters.product,
            ...(dateChanged
                ? {
                      month: "",
                      date_from: filters.date_from ?? "",
                      date_to: filters.date_to ?? "",
                      date_range_invalid: "",
                  }
                : {}),
        });
    }
    function changePagination(next: DataTablePagination): void {
        if (
            refreshing ||
            (next.pageIndex === bootstrap.pagination.page - 1 &&
                next.pageSize === bootstrap.pagination.perPage)
        )
            return;
        // DataTable resets pagination immediately before emitting filter changes.
        // Let that filter callback win instead of starting a stale-page request.
        queueMicrotask(() => {
          if (refreshing) return;
          selected = {};
          void navigate({
            cpage: String(
                next.pageSize === bootstrap.pagination.perPage
                    ? next.pageIndex + 1
                    : 1,
            ),
            per_page: String(next.pageSize),
          });
        });
    }
    function isCancelled(row: TransactionRow): boolean {
        return row.cancelled === true || row.status.key === "canceled";
    }

    let configuredColumns = $state<FilterColumn[]>([]);
    const columns = $derived<DataTableColumn<TransactionRow>[]>(
        [
            { id: "order", header: "Order", cell: orderCell },
            {
                id: "created",
                header: "Created At",
                accessor: (row: TransactionRow) => row.createdAt || "—",
            },
            {
                id: "pickupAt",
                header: "Pickup At",
                hidden: true,
                accessor: (row: TransactionRow) => row.pickupAt || "—",
            },
            {
                id: "shippedAt",
                header: "Shipped At",
                hidden: true,
                accessor: (row: TransactionRow) => row.shippedAt || "—",
            },
            {
                id: "finishedAt",
                header: "Finished At",
                hidden: true,
                accessor: (row: TransactionRow) => row.finishedAt || "—",
            },
            {
                id: "customer",
                header: "Customer Name",
                accessor: (row: TransactionRow) => row.customer.name,
            },
            { id: "phone", header: "Customer Phone", cell: phoneCell },
            {
                id: "service",
                header: "Courier",
                accessor: (row: TransactionRow) => row.courier.service,
            },
            {
                id: "payment",
                header: bootstrap.i18n.paymentColumn || "Payment",
                cell: paymentCell,
            },
            { id: "status", header: "Shipment status", cell: statusCell },
            { id: "printed", header: "Print status", cell: printedCell },
            { id: "awb", header: "AWB", cell: awbCell },
            {
                id: "kaOrderId",
                header: bootstrap.i18n.kaOrderId || "KA Order ID",
                cell: kaOrderCell,
            },
            {
                id: "products",
                header: "Products",
                accessor: (row: TransactionRow) => row.products || "—",
            },
            {
                id: "shipping",
                header: "Shipping fee",
                accessor: (row: TransactionRow) =>
                    kiriof_money_format(row.package.paidShipping),
            },
            {
                id: "insurance",
                header: "Insurance",
                accessor: (row: TransactionRow) =>
                    kiriof_money_format(row.package.insurance),
            },
            {
                id: "codFee",
                header: "COD Fee",
                hidden: true,
                accessor: (row: TransactionRow) =>
                    kiriof_money_format(row.package.codFee),
            },
            {
                id: "codValue",
                header: "COD Value",
                accessor: (row: TransactionRow) =>
                    kiriof_money_format(row.package.codValue),
            },
            {
                id: "itemPrice",
                header: "Item Price",
                hidden: true,
                accessor: (row: TransactionRow) =>
                    row.package.itemPrice === undefined
                        ? "—"
                        : kiriof_money_format(row.package.itemPrice),
            },
            {
                id: "adminFee",
                header: "Admin Fee",
                hidden: true,
                accessor: (row: TransactionRow) =>
                    row.package.adminFee === undefined
                        ? "—"
                        : kiriof_money_format(row.package.adminFee),
            },
        ].map((column) => ({
            ...column,
            sortable: false,
            cell: column.cell ?? plainTextCell,
            size:
                (
                    {
                        order: Math.max(
                            80,
                            ...bootstrap.rows.map(
                                (row) => `#${row.wcOrderId}`.length * 8 + 32,
                            ),
                        ),
                        customer: 160,
                        phone: 160,
                        created: 160,
                        service: 180,
                        payment: 110,
                        status: 150,
                        printed: 120,
                        products: 220,
                    } as Record<string, number>
                )[column.id] ?? 160,
        })),
    );

    const columnOptions = $derived.by<FilterColumn[]>(() => {
        const available = new Map(columns.map((column) => [column.id, column]));
        const retained = configuredColumns.filter((setting) =>
            available.has(setting.key),
        );
        const configured = new Set(retained.map((setting) => setting.key));
        return [
            ...retained.map((setting) => ({
                ...setting,
                label: available.get(setting.key)!.header,
            })),
            ...columns
                .filter((column) => !configured.has(column.id))
                .map((column) => ({
                    key: column.id,
                    label: column.header,
                    visible: !column.hidden,
                })),
        ];
    });
    const visibleColumns = $derived(
        columnOptions
            .filter((setting) => setting.visible !== false)
            .map((setting) => ({
                ...columns.find((column) => column.id === setting.key)!,
                hidden: false,
            })),
    );
</script>

{#snippet plainTextCell({
    row,
    value,
}: {
    row: TransactionRow;
    value: unknown;
})}
    <span
        class:line-through={isCancelled(row)}
        class:opacity-75={isCancelled(row)}
    >
        {String(value ?? "")}
    </span>
{/snippet}
{#snippet orderCell({ row }: { row: TransactionRow; value: unknown })}
    <strong
        class:line-through={isCancelled(row)}
        class:opacity-75={isCancelled(row)}
    >
        <Link href={row.wcOrderUrl} target="_blank" tone="neutral">
            #{row.wcOrderId}
        </Link>
    </strong>
{/snippet}
{#snippet phoneCell({ row }: { row: TransactionRow; value: unknown })}
    {#if row.customer.phoneInvalid}
        <Tooltip content={String(row.status.issue || "Invalid phone number")}>
            {#snippet trigger()}<span
                    class:line-through={isCancelled(row)}
                    class:opacity-75={isCancelled(row)}
                >
                    {row.customer.phone || "—"}
                </span>{/snippet}
        </Tooltip>
    {:else if row.customer.phone}<span
            class:line-through={isCancelled(row)}
            class:opacity-75={isCancelled(row)}
        >
            <Link
                href={`tel:${formatPhone(row.customer.phone)}`}
                tone="neutral"
            >
                {formatPhone(row.customer.phone)}
            </Link>
        </span>{:else}—{/if}
{/snippet}
{#snippet paymentCell({ row }: { row: TransactionRow; value: unknown })}
    <Badge
        tone={normalizeBadgeTone(
            row.courier.paymentLabel === "COD" ? "warning" : "neutral",
        )}
        icon={row.courier.paymentLabel === "COD" ? Banknote : CreditCard}
    >
        {row.courier.paymentLabel || "—"}
    </Badge>
{/snippet}
{#snippet shipmentBadge(row: TransactionRow)}
    <Badge
        tone={normalizeBadgeTone(
            row.status.issue && row.deliveryType !== "instant"
                ? "warning"
                : row.status.tone,
        )}
        icon={row.deliveryType === "instant"
            ? instantStatusIcon(row.status)
            : statusIcon(row.status.tone, row.status.deficit, row.status)}
    >
        {row.status.issue && row.deliveryType !== "instant"
            ? bootstrap.i18n.orderIssue
            : row.status.label}
    </Badge>
{/snippet}
{#snippet statusCell({ row }: { row: TransactionRow; value: unknown })}
    {@const hint =
        row.status.tooltip ||
        (row.status.issue
            ? String(row.status.issue)
            : row.status.deficit
              ? "COD settlement requires action"
              : "")}
    {#if hint}<Tooltip content={hint}>
            {#snippet trigger()}{@render shipmentBadge(row)}{/snippet}
        </Tooltip>{:else}{@render shipmentBadge(row)}{/if}
{/snippet}
{#snippet printedCell({ row }: { row: TransactionRow; value: unknown })}
    <Badge
        tone={row.printStatus === "printed" ? "success" : "neutral"}
        icon={WoopifyPrinter}
    >
        {row.printStatus === "printed"
            ? bootstrap.i18n.printed
            : bootstrap.i18n.unprinted}
    </Badge>
{/snippet}
{#snippet awbCell({ row }: { row: TransactionRow; value: unknown })}
    <div
        class={isCancelled(row)
            ? "[&_[data-copy-value]]:line-through [&_[data-copy-value]]:opacity-75"
            : undefined}
    >
        <CopyableValue
            label=""
            value={row.awb}
            copyLabel={bootstrap.i18n.copyAwb}
            copiedLabel={bootstrap.i18n.copied}
        />
    </div>
{/snippet}
{#snippet kaOrderCell({ row }: { row: TransactionRow; value: unknown })}
    <div
        class={isCancelled(row)
            ? "[&_[data-copy-value]]:line-through [&_[data-copy-value]]:opacity-75"
            : undefined}
    >
        <CopyableValue
            label=""
            value={row.kaOrderId}
            copyLabel={bootstrap.i18n.copyKaOrderId}
            copiedLabel={bootstrap.i18n.copied}
        />
    </div>
{/snippet}
{#snippet actionsCell({ row }: { row: TransactionRow })}
    <ButtonGroup
        gap="none"
        accessibilityLabel={`${bootstrap.i18n.action} #${row.wcOrderId}`}
    >
        {#if row.actions.preview}
            <Button
                id={`${actionTooltipPrefix}-details-${row.id}`}
                interestFor={`${actionTooltipPrefix}-${row.id}-0`}
                accessibilityLabel={bootstrap.i18n.detail}
                variant="secondary"
                href={row.detailUrl}
                icon={WoopifyEye}
            />
        {/if}
        {#if row.deliveryType === "instant" && isInstant}
            {#if row.actions.paymentUrl}
                <Button
                    interestFor={`${actionTooltipPrefix}-${row.id}-1`}
                    accessibilityLabel={bootstrap.i18n.scanToPay}
                    variant="secondary"
                    href={row.actions.paymentUrl}
                    icon={WoopifyQrcode}
                />
            {/if}
            {#if row.actions.reconcile}
                <Button
                    interestFor={`${actionTooltipPrefix}-${row.id}-2`}
                    accessibilityLabel={bootstrap.i18n.instantRecheck}
                    variant="secondary"
                    onclick={() =>
                        (instantOperation = {
                            mode: "reconcile",
                            id: row.kaOrderId,
                        })}
                    icon={WoopifyRefresh}
                />
            {/if}
            {#if row.actions.track}
                <Button
                    interestFor={`${actionTooltipPrefix}-${row.id}-3`}
                    accessibilityLabel={bootstrap.i18n.liveTracking}
                    variant="secondary"
                    onclick={() =>
                        (instantOperation = {
                            mode: "tracking",
                            id: row.kaOrderId,
                        })}
                    icon={WoopifyMapPin}
                />
            {/if}
            {#if row.actions.cancel}
                <Button
                    interestFor={`${actionTooltipPrefix}-${row.id}-4`}
                    accessibilityLabel={bootstrap.i18n.instantCancel}
                    variant="secondary"
                    tone="critical"
                    onclick={() =>
                        (instantOperation = {
                            mode: "cancel",
                            id: row.kaOrderId,
                        })}
                    icon={CircleX}
                />
            {/if}
            {#if row.actions.process}
                <Button
                    interestFor={`${actionTooltipPrefix}-${row.id}-5`}
                    accessibilityLabel={bootstrap.i18n.processShipment}
                    variant="secondary"
                    onclick={() => openInstantDialog([row.kaOrderId])}
                    icon={WoopifyTruck}
                />
            {/if}
            {#if row.actions.print}
                <Button
                    interestFor={`${actionTooltipPrefix}-${row.id}-6`}
                    accessibilityLabel={bootstrap.i18n.print}
                    variant="secondary"
                    onclick={() => openPrintPreview([row.kaOrderId])}
                    icon={WoopifyPrinter}
                />
            {/if}
        {/if}
        {#if row.deliveryType !== "instant"}
            {#if row.actions.changeOrigin}
                <Button
                    interestFor={`${actionTooltipPrefix}-${row.id}-7`}
                    accessibilityLabel={bootstrap.i18n.changeOrigin}
                    variant="secondary"
                    onclick={() =>
                        (actionDialog = {
                            kind: "origin",
                            data: row.actionData,
                        })}
                    icon={WoopifySwitch2}
                />
            {/if}
            {#if row.actions.adjustDeficit}
                <Button
                    interestFor={`${actionTooltipPrefix}-${row.id}-8`}
                    accessibilityLabel={bootstrap.i18n.adjustDeficit}
                    variant="secondary"
                    onclick={() =>
                        (actionDialog = {
                            kind: "adjust-deficit",
                            data: row.actionData,
                        })}
                    icon={WoopifyCashBanknoteEdit}
                />

                <Button
                    interestFor={`${actionTooltipPrefix}-${row.id}-9`}
                    accessibilityLabel={bootstrap.i18n.cancel}
                    variant="secondary"
                    tone="critical"
                    onclick={() =>
                        (actionDialog = {
                            kind: "cancel-deficit",
                            data: row.actionData,
                        })}
                    icon={CircleX}
                />
            {:else}
                {#if row.actions.print}
                    <Button
                        interestFor={`${actionTooltipPrefix}-${row.id}-10`}
                        accessibilityLabel={bootstrap.i18n.print}
                        variant="secondary"
                        onclick={() => openPrintPreview([row.kaOrderId])}
                        icon={WoopifyPrinter}
                    />
                {/if}
                {#if row.actions.cancel}
                    <Button
                        interestFor={`${actionTooltipPrefix}-${row.id}-11`}
                        accessibilityLabel={bootstrap.i18n.cancel}
                        variant="secondary"
                        tone="critical"
                        onclick={() =>
                            (actionDialog = {
                                kind: "cancel",
                                data: row.actionData,
                            })}
                        icon={CircleX}
                    />
                {/if}
            {/if}
        {/if}
    </ButtonGroup>
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-0`}
        content={bootstrap.i18n.detail}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-1`}
        content={bootstrap.i18n.scanToPay}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-2`}
        content={bootstrap.i18n.instantRecheck}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-3`}
        content={bootstrap.i18n.liveTracking}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-4`}
        content={bootstrap.i18n.instantCancel}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-5`}
        content={bootstrap.i18n.processShipment}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-6`}
        content={bootstrap.i18n.print}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-7`}
        content={bootstrap.i18n.changeOrigin}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-8`}
        content={bootstrap.i18n.adjustDeficit}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-9`}
        content={bootstrap.i18n.cancel}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-10`}
        content={bootstrap.i18n.print}
    />
    <Tooltip
        id={`${actionTooltipPrefix}-${row.id}-11`}
        content={bootstrap.i18n.cancel}
    />
{/snippet}

<Page heading={bootstrap.toolbar.title} inlineSize="large">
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
                label:
                    bootstrap.i18n.refreshLabels[String(option.value)] ??
                    option.label,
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
        {#key visibleColumns.map((column) => column.id).join("|")}
            <DataTable
                clickDelegate={(row) =>
                    row.actions.preview
                        ? `${actionTooltipPrefix}-details-${row.id}`
                        : undefined}
                rowActionsCell={actionsCell}
                rowActionsLabel={bootstrap.i18n.action}
                data={bootstrap.rows}
                columns={visibleColumns}
                getRowId={(row) => String(row.id)}
                accessibilityLabel={bootstrap.toolbar.title}
                selectable={!readOnly}
                rowSelectionDisabled={(row) =>
                    readOnly ||
                    row.selection.disabled ||
                    row.deliveryType !== (isInstant ? "instant" : "express")}
                bind:selectedIds={
                    () =>
                        bootstrap.rows
                            .filter((row) => selected[String(row.id)])
                            .map((row) => String(row.id)),
                    changeSelection
                }
                showFilterBar={false}
                manual
                rowCount={bootstrap.pagination.total}
                pagination={{
                    pageIndex: bootstrap.pagination.page - 1,
                    pageSize: bootstrap.pagination.perPage,
                }}
                onpaginationchange={changePagination}
                onfilterchange={(values) => changeFilters(values, null)}
                loading={refreshing}
                emptyHeading={isOrderIssue && !hasActiveFilters
                    ? bootstrap.i18n.emptyIssueTitle
                    : bootstrap.i18n.notFound}
                emptyDescription={hasActiveFilters
                    ? bootstrap.i18n.emptyFilteredDescription
                    : isOrderIssue
                      ? bootstrap.i18n.emptyIssueDescription
                      : bootstrap.i18n.emptyDescription}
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
                        rowsPerPageLabel={bootstrap.i18n.rowsPerPage ||
                            "Rows per page"}
                        rowsPerPageOptions={[25, 50, 100, 200]}
                        rowsPerPage={bootstrap.pagination.perPage}
                        onrowsperpagechange={(pageSize) =>
                            changePagination({ pageIndex: 0, pageSize })}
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
                    deliveryType={isInstant ? "instant" : "express"}
                    bind:open={printPreviewOpen}
                    orderIds={printPreviewOrderIds}
                    ajaxUrl={bootstrap.bulk.ajaxUrl}
                    nonce={isInstant
                        ? bootstrap.bulk.nonce
                        : bootstrap.bulk.printPreviewNonce}
                    i18n={bootstrap.i18n}
                />
            {/snippet}
        </DeferredDialog>
    </div>
</Page>
