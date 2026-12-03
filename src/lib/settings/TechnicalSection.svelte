<script lang="ts">
    import { Page, Section, Icon } from "@yan-ad/woopify";
    import {
        Database,
        Webhook,
        FileText,
        RefreshCw as WoopifyRefresh,
    } from "@lucide/svelte";
    import { Download as WoopifyDownload } from "@lucide/svelte";

    import { DataTable, Banner, Button } from "@yan-ad/woopify";
    import {
        getWordPressAction,
        postWordPressRawAction,
    } from "../wordpress/ajax";
    import type { TechnicalBootstrap } from "./types";
    import GoogleMapsIntegration from "./GoogleMapsIntegration.svelte";

    type RegionStatus = {
        status: {
            state: string;
            last_error?: string;
            last_completed_at?: string;
        };
        province_count: number;
        city_count: number;
    };

    type CacheRow = {
        id: "region" | "couriers";
        name: string;
        cached: boolean;
        entries: string;
        updated: string;
        validUntil: string;
        busy: boolean;
    };

    type CourierRefresh = { count: number };

    let { bootstrap }: { bootstrap: TechnicalBootstrap } = $props();
    function initialRegion(): TechnicalBootstrap["region"] {
        return { ...bootstrap.region };
    }
    function initialCouriers(): TechnicalBootstrap["couriers"] {
        return { ...bootstrap.couriers };
    }
    let region = $state(initialRegion());
    let couriers = $state(initialCouriers());
    let regionBusy = $state(false);
    let courierBusy = $state(false);
    let regionMessage = $state("");
    let courierMessage = $state("");
    let regionError = $state(false);
    let courierError = $state(false);

    const cacheRows = $derived<CacheRow[]>([
        {
            id: "region",
            name: bootstrap.i18n.regionTitle,
            cached: region.state === "ready",
            entries: `${region.provinceCount} ${bootstrap.i18n.provinces}, ${region.cityCount} ${bootstrap.i18n.cities}`,
            updated: region.updated,
            validUntil: region.validUntil,
            busy: regionBusy,
        },
        {
            id: "couriers",
            name: bootstrap.i18n.courierTitle,
            cached: couriers.cached,
            entries: `${couriers.count} ${bootstrap.i18n.couriers}`,
            updated: couriers.updated,
            validUntil: couriers.validUntil,
            busy: courierBusy,
        },
    ]);
    const cacheColumns = $derived<
        import("@yan-ad/woopify").DataTableColumn<CacheRow>[]
    >([
        {
            id: "name",
            header: bootstrap.i18n.cacheName || "Name",
            accessor: "name",
            sortable: false,
        },
        {
            id: "status",
            header: bootstrap.i18n.status,
            accessor: "cached",
            sortable: false,
            badge: (_, row) => ({
                label: row.cached
                    ? bootstrap.i18n.cached
                    : bootstrap.i18n.notCached,
                tone: row.cached ? "success" : "warning",
            }),
        },
        {
            id: "entries",
            header: bootstrap.i18n.cacheEntries || "Entries",
            accessor: "entries",
            sortable: false,
        },
        {
            id: "updated",
            header: bootstrap.i18n.lastUpdated,
            accessor: (row) => row.updated || "—",
            sortable: false,
        },
        {
            id: "validUntil",
            header: bootstrap.i18n.validUntil,
            accessor: (row) => row.validUntil || "—",
            sortable: false,
        },
    ]);

    function formatDate(date: Date): string {
        return date.toLocaleString("sv-SE");
    }

    async function pollRegionStatus(): Promise<void> {
        for (let attempt = 0; attempt < 20; attempt += 1) {
            const data = await getWordPressAction<RegionStatus>(
                "kiriof_get_coupon_region_status",
            );
            region.state = data.status.state;
            region.lastError = data.status.last_error ?? "";
            region.provinceCount = data.province_count;
            region.cityCount = data.city_count;
            region.updated = data.status.last_completed_at ?? region.updated;

            if (data.status.state === "ready") {
                region.validUntil = bootstrap.region.validUntil;
                regionMessage = bootstrap.i18n.cacheUpdated;
                return;
            }
            if (data.status.state === "error") {
                throw new Error(
                    data.status.last_error ?? bootstrap.i18n.refreshFailed,
                );
            }

            regionMessage = bootstrap.i18n.refreshing;
            await new Promise((resolve) => window.setTimeout(resolve, 3000));
        }

        throw new Error(bootstrap.i18n.refreshFailed);
    }

    async function refreshRegion(): Promise<void> {
        regionBusy = true;
        regionError = false;
        regionMessage = bootstrap.i18n.scheduling;

        try {
            await postWordPressRawAction<{ state: string }>(
                "kiriof_refresh_coupon_regions",
            );
            await pollRegionStatus();
        } catch (requestError) {
            regionError = true;
            regionMessage =
                requestError instanceof Error
                    ? requestError.message
                    : bootstrap.i18n.refreshFailed;
        } finally {
            regionBusy = false;
        }
    }

    async function refreshCouriers(): Promise<void> {
        courierBusy = true;
        courierError = false;
        courierMessage = "";

        try {
            const data = await postWordPressRawAction<CourierRefresh>(
                "kiriof_flush_couriers_cache",
            );
            const now = new Date();
            const tomorrow = new Date(now);
            tomorrow.setDate(tomorrow.getDate() + 1);
            couriers.cached = true;
            couriers.count = data.count;
            couriers.updated = formatDate(now);
            couriers.validUntil = formatDate(tomorrow);
            courierMessage = `${bootstrap.i18n.cacheRefreshed} (${data.count} ${bootstrap.i18n.couriers})`;
        } catch (requestError) {
            courierError = true;
            courierMessage =
                requestError instanceof Error
                    ? requestError.message
                    : bootstrap.i18n.flushFailed;
        } finally {
            courierBusy = false;
        }
    }
</script>

<Page heading={bootstrap.toolbar.title} inlineSize="small">
    <div class="kiriof-technical">
        {#if bootstrap.googleMaps}
            <GoogleMapsIntegration bootstrap={bootstrap.googleMaps} />
        {/if}
        <Section heading={bootstrap.i18n.cacheTitle || "Cache"} padding="none">
            {#snippet graphic()}<Icon type={Database} />{/snippet}
            <DataTable
                data={cacheRows}
                columns={cacheColumns}
                getRowId={(row) => row.id}
                accessibilityLabel={bootstrap.i18n.cacheTitle || "Cache"}
                selectable={false}
                showFilterBar={false}
                viewOptions={false}
                rowActionsLabel={bootstrap.i18n.cacheAction || "Action"}
            >
                {#snippet rowActionsCell({ row })}
                    <Button
                        variant="tertiary"
                        icon={WoopifyRefresh}
                        accessibilityLabel={`${bootstrap.i18n.refreshRegion}: ${row.name}`}
                        disabled={row.busy}
                        loading={row.busy}
                        onclick={() =>
                            row.id === "region"
                                ? refreshRegion()
                                : refreshCouriers()}
                    />
                {/snippet}
            </DataTable>
            {#if regionMessage}<Banner tone={regionError ? "critical" : "info"}>
                    {regionMessage}
                </Banner>{/if}
            {#if courierMessage}<Banner
                    tone={courierError ? "critical" : "info"}
                >
                    {courierMessage}
                </Banner>{/if}
        </Section>

        <Section
            heading={bootstrap.i18n.callbacksTitle}
            subheading={bootstrap.i18n.callbacksDescription}
        >
            {#snippet graphic()}<Icon type={Webhook} />{/snippet}
            {#if bootstrap.callbacks.length}
                <div class="kiriof-callback-endpoints">
                    {#each bootstrap.callbacks as callback}
                        <code>{callback}</code>
                    {/each}
                </div>
            {:else}
                <p class="kiriof-section-message">
                    {bootstrap.i18n.noCallbacks}
                </p>
            {/if}
        </Section>

        <Section
            heading={bootstrap.i18n.logsTitle}
            subheading={bootstrap.i18n.logsDescription}
        >
            {#snippet graphic()}<Icon type={FileText} />{/snippet}
            {#snippet primaryAction()}
                <Button
                    href={bootstrap.downloadLogUrl}
                    variant="primary"
                    icon={WoopifyDownload}
                >
                    <span>{bootstrap.i18n.downloadLog}</span>
                </Button>
            {/snippet}
            <p>{bootstrap.i18n.logsPrivacy}</p>
        </Section>
    </div>
</Page>
