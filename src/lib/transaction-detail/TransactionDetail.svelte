<script lang="ts">
    import { kiriof_money_format } from "$lib/wordpress/money";
    import {
        CircleX,
        Store,
        UserRound,
        Package,
        Truck,
        Inbox,
        Weight,
        Ruler,
    } from "@lucide/svelte";
    import {
        Banner,
        AppRoot,
        Page,
        Section,
        Icon,
        Button as HeaderButton,
    } from "@yan-ad/woopify";
    import {
        CircleCheck as BadgeCircleCheck,
        CircleX as BadgeCircleX,
        Clock as BadgeClock,
        Package as BadgePackage,
        Truck as BadgeTruck,
    } from "@lucide/svelte";
    import { CircleAlert } from "@lucide/svelte";
    import { X as WoopifyX } from "@lucide/svelte";
    import { ArrowLeftRight as WoopifySwitch2 } from "@lucide/svelte";
    import { Route as WoopifyRoute } from "@lucide/svelte";
    import { Printer as WoopifyPrinter } from "@lucide/svelte";
    import { MessageCircle } from "@lucide/svelte";
    import { ExternalLink as WoopifyExternalLink } from "@lucide/svelte";
    import { CreditCard as WoopifyCreditCard } from "@lucide/svelte";
    import { BanknoteArrowUp as WoopifyCashBanknoteEdit } from "@lucide/svelte";
    import { TriangleAlert as WoopifyAlertTriangle } from "@lucide/svelte";
    import {
        Badge,
        Button,
        ButtonGroup,
        Tooltip,
        Link,
        Stepper,
    } from "@yan-ad/woopify";
    import { onMount } from "svelte";
    import {
        IconBox,
        IconCircleCheck,
        IconExternalLink,
    } from "@tabler/icons-svelte";
    import { normalizeBadgeTone } from "$lib/admin-list/badge-tone";
    import DeferredDialog from "$lib/ui/DeferredDialog.svelte";
    import type {
        InstantOperationMode,
        InstantStatusPresentation,
    } from "$lib/transactions/types";
    import CopyableValue from "$lib/ui/CopyableValue.svelte";
    import { courierImage } from "$lib/transactions/courier-images";
    import type { TransactionActionDialog } from "$lib/transactions/TransactionActionDialogs.svelte";
    import type { TrackingResponse, TransactionDetailBootstrap } from "./types";
    import InstantRouteMap from "./InstantRouteMap.svelte";

    const loadTransactionActionDialogs = () =>
        import("$lib/transactions/TransactionActionDialogs.svelte");
    const loadInstantOperationDialog = () =>
        import("$lib/transactions/InstantOperationDialog.svelte");
    const loadPrintPreviewDialog = () =>
        import("$lib/ui/PrintPreviewDialog.svelte");

    let {
        bootstrap,
        onNavigate,
        openAdjustDeficit = false,
    }: {
        bootstrap: TransactionDetailBootstrap;
        onNavigate?: (href: string | URL) => Promise<void> | void;
        openAdjustDeficit?: boolean;
    } = $props();
    let transaction = $derived(bootstrap.transaction);
    let i18n = $derived(bootstrap.i18n);
    const costs = $derived(transaction.shipment.costs);
    const adminFee = $derived(costs.adminFee ?? 0);
    const simpleShipping = $derived(
        costs.totalShipping === costs.actualShipping &&
            costs.actualShipping === costs.shipping &&
            costs.shippingDiscount === 0 &&
            costs.insurance === 0 &&
            costs.codFee === 0,
    );
    const vehicleLabel = $derived(
        transaction.vehicle === "motor"
            ? (i18n.motor ?? "Motor")
            : transaction.vehicle === "mobil"
              ? (i18n.mobil ?? "Mobil")
              : transaction.vehicle || i18n.vehicleUnavailable,
    );
    const progressSteps = $derived(
        transaction.steps.map((step, index) => ({
            id: `shipment-step-${index}`,
            label: step.label,
            description: step.date || i18n.pending || "Pending",
            status: step.completed
                ? ("complete" as const)
                : index ===
                    transaction.steps.findIndex((item) => !item.completed)
                  ? ("current" as const)
                  : ("pending" as const),
        })),
    );

    let tracking = $state<TrackingResponse | null>(null);
    let trackingError = $state("");
    let loadingTracking = $state(false);
    let actionDialog = $state<TransactionActionDialog | null>(null);
    let instantOperation = $state<InstantOperationMode | null>(null);
    let printPreviewOpen = $state(false);

    function instantBadgeIcon(status: InstantStatusPresentation) {
        if (status.key === "waiting_for_shipment") return BadgePackage;
        if (status.key === "on_delivery") return BadgeTruck;
        if (
            status.key === "shipment_problem" ||
            status.key === "need_confirmation"
        )
            return WoopifyAlertTriangle;
        switch (status.tone) {
            case "success":
                return BadgeCircleCheck;
            case "danger":
            case "critical":
                return BadgeCircleX;
            case "warning":
                return WoopifyAlertTriangle;
            case "teal":
                return BadgeTruck;
            case "primary":
                return BadgePackage;
            default:
                return BadgeClock;
        }
    }

    function finishAction(): void {
        if (onNavigate) {
            void onNavigate(window.location.href);
            return;
        }
        window.location.reload();
    }

    function formatPhone(phone: string): string {
        const digits = phone.replace(/\D/g, "");
        if (!digits) return phone;
        if (digits.startsWith("62")) return `+${digits}`;
        if (digits.startsWith("0")) return `+62${digits.slice(1)}`;
        return `+${digits}`;
    }

    async function loadTracking(): Promise<void> {
        if (
            !transaction.supportsLiveTracking ||
            !transaction.shipment.trackingOrder ||
            loadingTracking
        )
            return;
        loadingTracking = true;
        trackingError = "";
        const body = new URLSearchParams({
            action: "kiriof_transaction_detail_tracking",
            nonce: bootstrap.ajax.nonce,
            order_id: transaction.shipment.trackingOrder,
        });

        try {
            const response = await fetch(bootstrap.ajax.url, {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    "Content-Type":
                        "application/x-www-form-urlencoded; charset=UTF-8",
                },
                body,
            });
            const payload = (await response.json()) as {
                success?: boolean;
                data?: TrackingResponse | { message?: string };
            };
            if (!response.ok || !payload.success) {
                throw new Error(
                    (payload.data as { message?: string })?.message ??
                        i18n.trackingError,
                );
            }
            tracking = payload.data as TrackingResponse;
        } catch (error) {
            trackingError =
                error instanceof Error ? error.message : i18n.trackingError;
        } finally {
            loadingTracking = false;
        }
    }

    onMount(() => {
        if (openAdjustDeficit && transaction.actions.adjustDeficit)
            actionDialog = {
                kind: "adjust-deficit",
                data: transaction.actions.data,
            };
        void loadTracking();
    });
</script>

{#snippet headerMenu()}
    {#each bootstrap.toolbar.menu?.items ?? [] as item}
        <HeaderButton variant="tertiary" href={item.href} target="_blank">
            {item.label}
        </HeaderButton>
    {/each}
{/snippet}

<AppRoot
    title={bootstrap.toolbar.title}
    titleHref={bootstrap.toolbar.rootUrl}
    logo={bootstrap.toolbar.logoUrl}
    breadcrumbs={bootstrap.toolbar.title !== bootstrap.toolbar.rootLabel
        ? [
              {
                  label: bootstrap.toolbar.rootLabel,
                  href: bootstrap.toolbar.rootUrl,
              },
          ]
        : []}
    moreActions={bootstrap.toolbar.menu?.items.length ? headerMenu : undefined}
    moreActionsLabel={bootstrap.toolbar.menu?.label}
>
    {#snippet actions()}
        {#if bootstrap.toolbar.update}{#await import("$lib/ui/PluginUpdateDialog.svelte") then dialog}<dialog.default
                    update={bootstrap.toolbar.update}
                />{/await}{/if}
    {/snippet}
    <Page heading={bootstrap.toolbar.title}>
        {#snippet secondaryActions()}
            <ButtonGroup gap="none">
                {#if transaction.shipment.printUrl}
                    <Button
                        onclick={() => (printPreviewOpen = true)}
                        variant="secondary"
                        icon={WoopifyPrinter}
                    >
                        {i18n.printLabel}
                    </Button>
                {/if}
                {#if transaction.supportsLiveTracking}
                    <Button
                        variant="secondary"
                        onclick={() => void loadTracking()}
                        disabled={loadingTracking}
                        icon={WoopifyRoute}
                    >
                        {i18n.liveTracking}
                    </Button>
                {/if}
                {#if transaction.deliveryType === "instant"}
                    {#if transaction.actions.reconcile}<Button
                            variant="secondary"
                            onclick={() => (instantOperation = "reconcile")}
                        >
                            {i18n.instantRecheck}
                        </Button>{/if}
                    {#if transaction.actions.track}
                        <Button
                            variant="secondary"
                            onclick={() => (instantOperation = "tracking")}
                        >
                            {i18n.liveTracking}
                        </Button>
                    {/if}
                {/if}

                {#if transaction.actions.cancelDeficit}
                    <Button
                        variant="secondary"
                        tone="critical"
                        onclick={() =>
                            (actionDialog = {
                                kind: "cancel-deficit",
                                data: transaction.actions.data,
                            })}
                        icon={CircleX}
                    >
                        {i18n.cancel}
                    </Button>
                {/if}
                {#if transaction.actions.cancel}
                    <Button
                        variant="secondary"
                        tone="critical"
                        onclick={() => {
                            if (transaction.deliveryType === "instant")
                                instantOperation = "cancel";
                            else
                                actionDialog = {
                                    kind: "cancel",
                                    data: transaction.actions.data,
                                };
                        }}
                        icon={CircleX}
                    >
                        {i18n.cancel}
                    </Button>
                {/if}
            </ButtonGroup>
        {/snippet}
        <div class="kiriof-shadcn w-full">
            {#if bootstrap.bootstrapError}
                <Banner
                    heading={bootstrap.bootstrapError}
                    tone="critical"
                    icon={CircleAlert}
                />
            {/if}

            <div
                class="grid! items-start! gap-8 xl:grid-cols-[minmax(0,1fr)_22.5rem]"
            >
                <main class="grid! min-w-0">
                    <Section
                        heading={`${i18n.detail || "Detail"}: ${transaction.orderNumber}`}
                        subheading={`${i18n.createdAt || "Created at"}: ${transaction.createdAt}`}
                    >
                        {#snippet graphic()}<Icon type={Inbox} />{/snippet}
                        {#snippet supplemental()}
                            <div class="flex flex-wrap items-center gap-3">
                                <span>
                                    <strong>{i18n.paymentId}:</strong>
                                    {transaction.shipment.paymentId || "—"}
                                </span>
                                {#if transaction.deliveryType === "instant"}
                                    {@const InstantIcon = instantBadgeIcon(
                                        transaction.status,
                                    )}
                                    {#if !transaction.status.tooltip}
                                        <Badge
                                            tone={normalizeBadgeTone(
                                                transaction.status.tone,
                                            )}
                                            icon={InstantIcon}
                                        >
                                            {transaction.status.label}
                                        </Badge>
                                    {:else}
                                        <Tooltip
                                            content={transaction.status
                                                .tooltip || ""}
                                        >
                                            {#snippet trigger()}
                                                <Badge
                                                    tone={normalizeBadgeTone(
                                                        transaction.status.tone,
                                                    )}
                                                    icon={InstantIcon}
                                                >
                                                    {transaction.status.label}
                                                </Badge>
                                            {/snippet}
                                        </Tooltip>
                                    {/if}
                                    {#if transaction.status.issue}<Tooltip
                                            content={String(
                                                transaction.status.issue,
                                            )}
                                        >
                                            {#snippet trigger()}
                                                <Badge
                                                    tone="warning"
                                                    icon={WoopifyAlertTriangle}
                                                >
                                                    {i18n.instantIssue}
                                                </Badge>
                                            {/snippet}
                                        </Tooltip>{/if}
                                {:else}
                                    <Badge
                                        tone={normalizeBadgeTone(
                                            transaction.status.tone,
                                        )}
                                        icon={instantBadgeIcon(
                                            transaction.status,
                                        )}
                                    >
                                        {transaction.status.label}
                                    </Badge>
                                {/if}
                                {#if transaction.printed}<Badge
                                        tone="success"
                                        icon={WoopifyPrinter}
                                    >
                                        {i18n.printed || "Printed"}
                                    </Badge>{/if}
                            </div>
                        {/snippet}
                        {#if transaction.deliveryType === "express" && progressSteps.length}
                            <Stepper
                                steps={progressSteps}
                                accessibilityLabel={i18n.shipmentProgress ||
                                    "Shipment progress"}
                            />
                        {/if}
                        {#if transaction.deliveryType === "instant"}
                            <InstantRouteMap
                                embedded
                                data={transaction.shipment.routeMap}
                                config={bootstrap.map}
                                {i18n}
                            />
                        {/if}
                    </Section>

                    <section
                        class="grid! gap-4 md:grid-cols-2"
                        aria-label={i18n.senderRecipientDetails}
                    >
                        <Section heading={i18n.sender}>
                            {#snippet graphic()}<Icon type={Store} />{/snippet}
                            {#snippet secondaryActions()}
                                {#if transaction.actions.changeOrigin}
                                    <Button
                                        variant="secondary"
                                        onclick={() =>
                                            (actionDialog = {
                                                kind: "origin",
                                                data: transaction.actions.data,
                                            })}
                                        icon={WoopifySwitch2}
                                    >
                                        {i18n.changeOrigin}
                                    </Button>
                                {/if}
                            {/snippet}
                            <div class="grid gap-3">
                                <div
                                    class="flex flex-wrap items-baseline gap-x-3 gap-y-1"
                                >
                                    <strong>{transaction.sender.name}</strong>
                                </div>
                                {#if transaction.sender.phone}
                                    <div>
                                        <Link
                                            href={`tel:${transaction.sender.phone}`}
                                        >
                                            {formatPhone(
                                                transaction.sender.phone,
                                            )}
                                        </Link>
                                    </div>
                                {/if}
                                {#if transaction.sender.address.length}
                                    <p class="m-0 break-words">
                                        {transaction.sender.address
                                            .filter(Boolean)
                                            .join(", ")}
                                    </p>
                                {/if}
                            </div>
                        </Section>

                        <Section heading={i18n.recipient}>
                            {#snippet graphic()}<Icon
                                    type={UserRound}
                                />{/snippet}
                            {#snippet primaryAction()}
                                {#if transaction.recipient.phone}
                                    <Button
                                        href={`tel:${transaction.recipient.phone}`}
                                        variant="primary"
                                        icon={MessageCircle}
                                    >
                                        {i18n.contactRecipient}
                                    </Button>
                                {/if}
                            {/snippet}
                            <div class="grid gap-3">
                                <div
                                    class="flex flex-wrap items-baseline gap-x-3 gap-y-1"
                                >
                                    <strong>
                                        {transaction.recipient.name}
                                    </strong>
                                    {#if transaction.recipient.email}<Link
                                            href={`mailto:${transaction.recipient.email}`}
                                        >
                                            {transaction.recipient.email}
                                        </Link>{/if}
                                </div>
                                {#if transaction.recipient.phone}
                                    <div>
                                        <Link
                                            href={`tel:${transaction.recipient.phone}`}
                                        >
                                            {formatPhone(
                                                transaction.recipient.phone,
                                            )}
                                        </Link>
                                    </div>
                                {/if}
                                {#if transaction.recipient.address.length}
                                    <p class="m-0 break-words">
                                        {transaction.recipient.address
                                            .filter(Boolean)
                                            .join(", ")}
                                    </p>
                                {/if}
                            </div>
                        </Section>
                    </section>

                    <Section
                        heading={i18n.detailPackageProduct ??
                            "Detail Package & Product"}
                    >
                        {#snippet graphic()}<Icon type={Package} />{/snippet}
                        {#snippet supplemental()}
                            <Badge tone="info" icon={Weight}>
                                {transaction.package.weight} g
                            </Badge>
                            <Badge tone="warning" icon={Ruler}>
                                {transaction.package.length} × {transaction
                                    .package.width} × {transaction.package
                                    .height} cm
                            </Badge>
                        {/snippet}
                        <div class="!grid gap-3">
                            <div class="!grid gap-2">
                                {#if transaction.items.length === 0}<p
                                        class="m-0 text-sm text-muted-foreground"
                                    >
                                        —
                                    </p>{/if}
                                {#each transaction.items as item}
                                    <div
                                        class="!flex min-w-0 !items-center gap-3 rounded-lg border border-border p-3 text-sm"
                                    >
                                        <span
                                            class="!grid size-10 shrink-0 place-items-center rounded-md bg-muted text-muted-foreground"
                                        >
                                            <IconBox />
                                        </span>
                                        <span
                                            class="!grid min-w-0 flex-1 gap-0.5"
                                        >
                                            <strong
                                                class="truncate font-semibold text-foreground"
                                            >
                                                {item.name}
                                            </strong>{#if item.sku}<small
                                                    class="text-xs text-muted-foreground"
                                                >
                                                    SKU: {item.sku}
                                                </small>{/if}
                                        </span>
                                        <span
                                            class="shrink-0 text-muted-foreground"
                                        >
                                            × {item.quantity}
                                        </span>
                                        <strong
                                            class="shrink-0 font-semibold text-foreground"
                                        >
                                            {kiriof_money_format(item.total)}
                                        </strong>
                                    </div>
                                {/each}
                            </div>
                            <div
                                class="!flex !items-center !justify-between gap-3 rounded-lg border border-border p-3 text-sm"
                            >
                                <span class="!flex min-w-0 items-center gap-2">
                                    <IconExternalLink
                                        class="size-4 shrink-0 text-muted-foreground"
                                    /><strong class="truncate text-foreground">
                                        {transaction.orderNumber}
                                    </strong>
                                </span>
                                {#if transaction.orderUrl}<Button
                                        variant="secondary"
                                        href={transaction.orderUrl}
                                        target="_blank"
                                        icon={WoopifyExternalLink}
                                    >
                                        {i18n.orderDetail ?? "Order Detail"}
                                    </Button>{/if}
                            </div>
                            {#if transaction.notes.length > 0}
                                <div
                                    class="!grid gap-2 rounded-lg border border-border p-3 text-sm text-muted-foreground"
                                >
                                    {#each transaction.notes as note}<div
                                            class="!grid gap-1"
                                        >
                                            <strong
                                                class="text-xs text-muted-foreground"
                                            >
                                                {note.label}
                                            </strong>
                                            <p
                                                class="m-0 leading-relaxed text-foreground"
                                            >
                                                {note.content}
                                            </p>
                                        </div>{/each}
                                </div>
                            {/if}
                        </div>
                    </Section>
                </main>

                <aside class="grid! min-w-0">
                    <Section heading={i18n.shipment}>
                        {#snippet graphic()}<Icon type={Truck} />{/snippet}
                        {#snippet supplemental()}
                            {#if transaction.deliveryType === "express"}
                                <Badge
                                    tone={transaction.isCod
                                        ? "info"
                                        : "neutral"}
                                >
                                    {transaction.paymentLabel}
                                </Badge><Badge tone="warning">
                                    {i18n.pickup}
                                </Badge>{#if transaction.shipment.paymentStatus}<Badge
                                        tone={transaction.shipment
                                            .paymentStatus === i18n.unpaid
                                            ? "warning"
                                            : "success"}
                                    >
                                        {transaction.shipment.paymentStatus}
                                    </Badge>{/if}
                            {:else}
                                <Badge tone="neutral">{vehicleLabel}</Badge>
                            {/if}
                        {/snippet}
                        <div class="!grid min-w-0 gap-4">
                            <div
                                class="!grid min-w-0 grid-cols-[auto_minmax(0,1fr)] !items-center gap-3 rounded-lg border border-border p-2"
                            >
                                {#if courierImage(transaction.shipment.courier.code, transaction.shipment.courier.service)}
                                    <img
                                        class="kiriof-courier-logo !shrink-0"
                                        src={courierImage(
                                            transaction.shipment.courier.code,
                                            transaction.shipment.courier
                                                .service,
                                        )}
                                        alt=""
                                    />
                                {/if}
                                <div
                                    class="!flex min-w-0 flex-1 flex-col !justify-center"
                                >
                                    <strong
                                        class="truncate text-sm font-semibold text-foreground"
                                    >
                                        {transaction.shipment.courier.service ||
                                            "—"}
                                    </strong>
                                    <CopyableValue
                                        label={i18n.airwaybill}
                                        value={transaction.shipment.awb}
                                        copyLabel={i18n.copyAwb}
                                        copiedLabel={i18n.copied}
                                    />
                                </div>
                            </div>
                            <dl class="!grid min-w-0 gap-2 text-sm">
                                <div
                                    class="!flex min-w-0 !items-center !justify-between gap-4 text-muted-foreground"
                                >
                                    <dt class="min-w-0">{i18n.orderId}</dt>
                                    <dd
                                        class="m-0 shrink-0 text-right font-semibold text-foreground"
                                    >
                                        {transaction.orderId}
                                    </dd>
                                </div>
                                <div
                                    class="!flex min-w-0 !items-center !justify-between gap-4 text-muted-foreground"
                                >
                                    <dt class="min-w-0">
                                        {i18n.orderSubtotal}
                                    </dt>
                                    <dd
                                        class="m-0 shrink-0 text-right font-semibold text-foreground"
                                    >
                                        {kiriof_money_format(
                                            transaction.shipment.costs.subtotal,
                                        )}
                                    </dd>
                                </div>
                                <div
                                    class="!flex min-w-0 !items-center !justify-between gap-4 text-muted-foreground"
                                >
                                    <dt class="min-w-0">
                                        {simpleShipping
                                            ? i18n.shipping
                                            : i18n.totalShipping}
                                    </dt>
                                    <dd
                                        class="m-0 shrink-0 text-right font-semibold text-foreground"
                                    >
                                        {kiriof_money_format(
                                            transaction.shipment.costs
                                                .totalShipping,
                                        )}
                                    </dd>
                                </div>
                                {#if !simpleShipping}
                                    <div
                                        class="!flex min-w-0 !items-center !justify-between gap-4 pl-4 text-muted-foreground"
                                    >
                                        <dt class="min-w-0">
                                            {i18n.actualShipping}
                                        </dt>
                                        <dd
                                            class="m-0 shrink-0 text-right font-semibold text-foreground"
                                        >
                                            {kiriof_money_format(
                                                transaction.shipment.costs
                                                    .actualShipping,
                                            )}
                                        </dd>
                                    </div>
                                    {#if transaction.shipment.costs.shippingDiscount > 0}
                                        <div
                                            class="!flex min-w-0 !items-center !justify-between gap-4 pl-4 text-muted-foreground"
                                        >
                                            <dt class="min-w-0">
                                                {i18n.shippingDiscount}
                                            </dt>
                                            <dd
                                                class="m-0 shrink-0 text-right font-semibold text-emerald-700"
                                            >
                                                −{kiriof_money_format(
                                                    transaction.shipment.costs
                                                        .shippingDiscount,
                                                )}
                                            </dd>
                                        </div>
                                    {/if}
                                    <div
                                        class="!flex min-w-0 !items-center !justify-between gap-4 pl-4 text-muted-foreground"
                                    >
                                        <dt class="min-w-0">{i18n.shipping}</dt>
                                        <dd
                                            class="m-0 shrink-0 text-right font-semibold text-foreground"
                                        >
                                            {kiriof_money_format(
                                                transaction.shipment.costs
                                                    .shipping,
                                            )}
                                        </dd>
                                    </div>
                                    {#if transaction.shipment.costs.insurance > 0}
                                        <div
                                            class="!flex min-w-0 !items-center !justify-between gap-4 pl-4 text-muted-foreground"
                                        >
                                            <dt class="min-w-0">
                                                {i18n.insurance}
                                            </dt>
                                            <dd
                                                class="m-0 shrink-0 text-right font-semibold text-foreground"
                                            >
                                                {kiriof_money_format(
                                                    transaction.shipment.costs
                                                        .insurance,
                                                )}
                                            </dd>
                                        </div>
                                    {/if}
                                    {#if transaction.shipment.costs.codFee > 0}
                                        <div
                                            class="!flex min-w-0 !items-center !justify-between gap-4 pl-4 text-muted-foreground"
                                        >
                                            <dt class="min-w-0">
                                                {i18n.codFee}
                                            </dt>
                                            <dd
                                                class="m-0 shrink-0 text-right font-semibold text-foreground"
                                            >
                                                {kiriof_money_format(
                                                    transaction.shipment.costs
                                                        .codFee,
                                                )}
                                            </dd>
                                        </div>
                                    {/if}
                                {/if}
                                {#if adminFee > 0}
                                    <div
                                        class="!flex min-w-0 !items-center !justify-between gap-4 text-muted-foreground"
                                    >
                                        <dt class="min-w-0">
                                            {i18n.adminFee ?? "Admin Fee"}
                                        </dt>
                                        <dd
                                            class="m-0 shrink-0 text-right font-semibold text-foreground"
                                        >
                                            {kiriof_money_format(adminFee)}
                                        </dd>
                                    </div>
                                {/if}
                                <div
                                    class="!flex min-w-0 !items-center !justify-between gap-4 border-t border-border pt-3"
                                >
                                    <dt
                                        class="min-w-0 font-semibold text-foreground"
                                    >
                                        {i18n.total}
                                    </dt>
                                    <dd
                                        class="m-0 shrink-0 text-right font-semibold text-foreground"
                                    >
                                        {kiriof_money_format(
                                            transaction.shipment.costs
                                                .orderTotal,
                                        )}
                                    </dd>
                                </div>
                                {#if transaction.isCod}
                                    <div
                                        class="!flex min-w-0 !items-center !justify-between gap-4 border-t border-border pt-3"
                                    >
                                        <dt
                                            class="min-w-0 font-semibold text-foreground"
                                        >
                                            {i18n.codValue}
                                        </dt>
                                        <dd
                                            class="m-0 shrink-0 text-right font-semibold text-foreground"
                                        >
                                            {kiriof_money_format(
                                                transaction.shipment.codValue,
                                            )}
                                        </dd>
                                    </div>
                                {/if}
                            </dl>
                        </div>
                        {#snippet primaryAction()}
                            {#if transaction.actions.adjustDeficit}
                                <Button
                                    variant="primary"
                                    onclick={() =>
                                        (actionDialog = {
                                            kind: "adjust-deficit",
                                            data: transaction.actions.data,
                                        })}
                                    icon={WoopifyCashBanknoteEdit}
                                >
                                    {i18n.adjustDeficit}
                                </Button>
                            {/if}
                        {/snippet}
                    </Section>

                    {#if transaction.supportsLiveTracking}
                        <Section heading={i18n.tracking}>
                            {#snippet graphic()}<Icon
                                    type={WoopifyRoute}
                                />{/snippet}
                            {#if loadingTracking}<p
                                    class="text-sm text-muted-foreground"
                                >
                                    {i18n.loadingTracking}
                                </p>{:else if trackingError}<Banner
                                    heading={trackingError}
                                    tone="critical"
                                    icon={CircleAlert}
                                />{:else if !tracking?.histories?.length}<p
                                    class="text-sm text-muted-foreground"
                                >
                                    {i18n.trackingEmpty}
                                </p>{:else}<ol
                                    class="m-0 !grid list-none gap-0 p-0"
                                >
                                    {#each tracking.histories as history}<li
                                            class="relative !grid grid-cols-[20px_minmax(0,1fr)] gap-2.5 py-2.5 not-last:after:absolute not-last:after:top-8 not-last:after:bottom-0 not-last:after:left-[9px] not-last:after:w-0.5 not-last:after:bg-border"
                                        >
                                            <span
                                                class="relative z-10 !grid size-5 place-items-center rounded-full bg-primary/10 text-primary"
                                            >
                                                <IconCircleCheck />
                                            </span>
                                            <div class="!grid gap-1">
                                                <strong
                                                    class="text-xs leading-snug text-foreground"
                                                >
                                                    {history.status}
                                                </strong><small
                                                    class="text-[11px] text-muted-foreground"
                                                >
                                                    {history.created_at}
                                                </small>{#if history.driver}<small
                                                        class="text-[11px] text-muted-foreground"
                                                    >
                                                        {history.driver}
                                                    </small>{/if}
                                            </div>
                                        </li>{/each}
                                </ol>{/if}
                        </Section>
                    {/if}
                </aside>
            </div>
            {#if transaction.deliveryType === "express"}
                <DeferredDialog
                    active={actionDialog !== null}
                    load={loadTransactionActionDialogs}
                    {i18n}
                    onClose={() => (actionDialog = null)}
                >
                    {#snippet children({ default: DialogComponent })}
                        <DialogComponent
                            bind:action={actionDialog}
                            locations={bootstrap.shipmentLocations}
                            locationsUrl={bootstrap.locationsUrl}
                            ajaxUrl={bootstrap.ajax.url}
                            {i18n}
                            onComplete={finishAction}
                        />
                    {/snippet}
                </DeferredDialog>
            {/if}
            <DeferredDialog
                active={instantOperation !== null}
                load={loadInstantOperationDialog}
                {i18n}
                onClose={() => (instantOperation = null)}
            >
                {#snippet children({ default: DialogComponent })}
                    {#if instantOperation}
                        <DialogComponent
                            mode={instantOperation}
                            orderIds={[transaction.orderId]}
                            ajaxUrl={bootstrap.ajax.url}
                            nonce={bootstrap.ajax.nonce}
                            {i18n}
                            onClose={(completed) => {
                                instantOperation = null;
                                if (completed) finishAction();
                            }}
                        />
                    {/if}
                {/snippet}
            </DeferredDialog>
            <DeferredDialog
                active={printPreviewOpen}
                load={loadPrintPreviewDialog}
                {i18n}
                onClose={() => (printPreviewOpen = false)}
            >
                {#snippet children({ default: DialogComponent })}
                    <DialogComponent
                        deliveryType={transaction.deliveryType}
                        bind:open={printPreviewOpen}
                        orderIds={[transaction.orderId]}
                        ajaxUrl={bootstrap.ajax.url}
                        nonce={transaction.deliveryType === "instant"
                            ? bootstrap.ajax.nonce
                            : bootstrap.ajax.printPreviewNonce}
                        {i18n}
                    />
                {/snippet}
            </DeferredDialog>
        </div>
    </Page>
    {#if bootstrap.toolbar.announcement}{#await import("$lib/ui/RevampAnnouncementDialog.svelte") then dialog}<dialog.default
                announcement={bootstrap.toolbar.announcement}
            />{/await}{/if}
</AppRoot>
