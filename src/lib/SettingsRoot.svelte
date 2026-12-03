<script lang="ts">
    import {
        Badge,
        Section,
        Divider,
        Clickable,
        Icon,
        Text,
        Box,
        Stack,
    } from "@yan-ad/woopify";
    import {
        ChevronRight,
        UserRoundCog,
        Truck,
        ShieldCheck,
        CircleDollarSign,
        MapPin,
        Database,
        PackageSearch,
    } from "@lucide/svelte";
    import { AppRoot, Page, Button as HeaderButton } from "@yan-ad/woopify";
    import { ExternalLink as WoopifyExternalLink } from "@lucide/svelte";
    import { CircleAlert, Package } from "@lucide/svelte";
    import { Banner } from "@yan-ad/woopify";
    import {
        Button,
        ButtonGroup,
        PasswordField,
        SaveBar,
        Switch,
        useToast,
    } from "@yan-ad/woopify";
    import { IconLink } from "@tabler/icons-svelte";
    import type { SettingsBootstrap } from "./settings/types";
    import { postWordPressAction } from "./wordpress/ajax";
    import {
        isInternalSettingsUrl,
        navigateSettings,
    } from "./settings/navigation";

    const settingIcons = {
        account: UserRoundCog,
        tracking: Truck,
        courier: Truck,
        insurance: ShieldCheck,
        cod: CircleDollarSign,
        location: MapPin,
        technical: Database,
        product: PackageSearch,
        shipping: MapPin,
        webhook: Database,
    };

    let { bootstrap }: { bootstrap: SettingsBootstrap } = $props();
    function initialToggle(kind: "insurance" | "cod"): boolean {
        return bootstrap.toggles?.[kind] ?? false;
    }
    let setupKey = $state("");
    let connecting = $state(false);
    let error = $state("");
    let insurance = $state(initialToggle("insurance"));
    let cod = $state(initialToggle("cod"));
    let savedInsurance = $state(initialToggle("insurance"));
    let savedCod = $state(initialToggle("cod"));
    let saving = $state(false);
    const toast = useToast();
    let saveBar: SaveBar | undefined = $state();
    export async function guardNavigation(
        navigate: () => void | Promise<void>,
    ): Promise<boolean> {
        if (!dirty) {
            await navigate();
            return true;
        }
        await saveBar?.guardNavigation(() => {});
        return false;
    }
    const dirty = $derived(insurance !== savedInsurance || cod !== savedCod);

    async function connect(): Promise<void> {
        const key = setupKey.trim();
        if (!key) {
            error = bootstrap.i18n.enterSetupKey;
            return;
        }

        connecting = true;
        error = "";

        try {
            await postWordPressAction("kiriof_store_integration_data", {
                setup_key: key,
            });
            window.location.reload();
        } catch (requestError) {
            error =
                requestError instanceof Error
                    ? requestError.message
                    : bootstrap.i18n.connectionFailed;
            connecting = false;
        }
    }

    async function save(): Promise<boolean> {
        if (saving) return false;
        const nextInsurance = insurance;
        const nextCod = cod;
        saving = true;
        error = "";
        const toastId = toast.show("Saving changes…", { loading: true });

        try {
            if (nextInsurance !== savedInsurance) {
                await postWordPressAction("kiriof_store_insurance_data", {
                    enable_insurance: nextInsurance ? "yes" : "no",
                });
                savedInsurance = nextInsurance;
            }
            if (nextCod !== savedCod) {
                await postWordPressAction("kiriof_store_config_data", {
                    enable_cod: nextCod ? "yes" : "no",
                });
                savedCod = nextCod;
            }
            toast.update(toastId, "Changes saved", {
                loading: false,
                isError: false,
            });
            return true;
        } catch (requestError) {
            error =
                requestError instanceof Error
                    ? requestError.message
                    : bootstrap.i18n.saveFailed;
            toast.update(toastId, error, { loading: false, isError: true });
            return false;
        } finally {
            saving = false;
        }
    }

    function discard(): boolean {
        if (saving) return false;
        insurance = savedInsurance;
        cod = savedCod;
        error = "";
        toast.show("Changes discarded");
        return true;
    }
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
    <Page heading={bootstrap.toolbar.title} inlineSize="small">
        <div class="grid justify-items-center">
            <Box inlineSize="100%" maxInlineSize="1200px">
                {#if bootstrap.mode === "unconfigured"}
                    <section
                        class="kiriof-shadcn kiriof-connect kiriof-settings-content"
                        aria-labelledby="kiriof-connect-title"
                    >
                        <div
                            class="kiriof-connect__identity"
                            aria-hidden="true"
                        >
                            <span>W</span>
                            <span class="kiriof-connect__link">
                                <IconLink size={18} stroke={2} />
                            </span>
                            <span class="kiriof-connect__brand">K</span>
                        </div>
                        <h2 id="kiriof-connect-title">KiriminAja</h2>
                        <form
                            onsubmit={(event) => {
                                event.preventDefault();
                                void connect();
                            }}
                        >
                            <PasswordField
                                id="kiriof-setup-key"
                                label={bootstrap.i18n.setupKey}
                                bind:value={setupKey}
                                placeholder={bootstrap.i18n.setupKeyPlaceholder}
                                autocomplete="off"
                            />
                            {#if error}
                                <Banner tone="critical" icon={CircleAlert}>
                                    {error}
                                </Banner>
                            {/if}
                            <ButtonGroup>
                                <Button
                                    type="submit"
                                    disabled={connecting}
                                    loading={connecting}
                                    variant="primary"
                                >
                                    {connecting
                                        ? bootstrap.i18n.connecting
                                        : bootstrap.i18n.connect}
                                </Button>
                                <Button
                                    variant="secondary"
                                    href={bootstrap.helpUrl}
                                    target="_blank"
                                    icon={WoopifyExternalLink}
                                >
                                    {bootstrap.i18n.howToConnect}
                                </Button>
                            </ButtonGroup>
                        </form>
                    </section>
                {:else}
                    <div class="grid">
                        {#if error}
                            <Banner tone="critical" icon={CircleAlert}>
                                {error}
                            </Banner>
                        {/if}
                        {#if bootstrap.productAlert}
                            {@const productAlert = bootstrap.productAlert}
                            <Banner
                                tone={productAlert.tone === "warning"
                                    ? "warning"
                                    : "info"}
                                heading={productAlert.title}
                                icon={Package}
                            >
                                {productAlert.description}
                                {#snippet secondaryActions()}
                                    <a href={productAlert.href}>
                                        {productAlert.status}
                                    </a>
                                {/snippet}
                            </Banner>
                        {/if}
                        <div class="grid">
                            {#each bootstrap.groups ?? [] as group}
                                <Section heading={group.label} padding="none">
                                    <Stack direction="block" gap="none">
                                        {#each group.items as item, index}
                                            {#if index > 0}<div class="px-4">
                                                    <Divider />
                                                </div>{/if}
                                            {#if item.toggle === "insurance"}
                                                <div
                                                    class="grid grid-cols-[20px_minmax(0,1fr)] gap-3 p-4"
                                                >
                                                    <Icon
                                                        type={settingIcons[
                                                            item.icon
                                                        ]}
                                                    />
                                                    <div
                                                        class="grid min-w-0 gap-3"
                                                    >
                                                        <div>
                                                            <div>
                                                                <Text
                                                                    fontWeight="semibold"
                                                                >
                                                                    {item.label}
                                                                </Text>
                                                            </div>
                                                            <div>
                                                                {item.description}
                                                            </div>
                                                        </div>
                                                        <div
                                                            class="flex items-center justify-between gap-3 rounded-lg border border-border p-4"
                                                        >
                                                            <Text
                                                                fontWeight="semibold"
                                                            >
                                                                {bootstrap.i18n
                                                                    .domesticInsurance ||
                                                                    "Domestic Insurance"}
                                                            </Text>
                                                            <Switch
                                                                accessibilityLabel={item.label}
                                                                bind:checked={
                                                                    insurance
                                                                }
                                                                disabled={saving}
                                                            />
                                                        </div>
                                                    </div>
                                                </div>
                                            {:else if item.toggle}
                                                <div
                                                    class="grid grid-cols-[20px_minmax(0,1fr)_auto] items-center gap-3 p-4"
                                                >
                                                    <Icon
                                                        type={settingIcons[
                                                            item.icon
                                                        ]}
                                                    />
                                                    <div class="min-w-0">
                                                        <div>
                                                            <Text
                                                                fontWeight="semibold"
                                                            >
                                                                {item.label}
                                                            </Text>
                                                        </div>
                                                        <div>
                                                            {item.description}
                                                        </div>
                                                    </div>
                                                    <Switch
                                                        accessibilityLabel={item.label}
                                                        bind:checked={cod}
                                                        disabled={saving}
                                                    />
                                                </div>
                                            {:else}
                                                <Clickable
                                                    href={item.href}
                                                    target={item.external
                                                        ? "_blank"
                                                        : undefined}
                                                    inlineSize="fill"
                                                    padding="base"
                                                    onclick={(event) => {
                                                        if (
                                                            isInternalSettingsUrl(
                                                                item.href,
                                                            ) &&
                                                            event.button ===
                                                                0 &&
                                                            !event.metaKey &&
                                                            !event.ctrlKey &&
                                                            !event.shiftKey &&
                                                            !event.altKey
                                                        ) {
                                                            event.preventDefault();
                                                            navigateSettings(
                                                                item.href!,
                                                            );
                                                        }
                                                    }}
                                                >
                                                    <span
                                                        class="grid grid-cols-[20px_minmax(0,1fr)_auto] items-center gap-3"
                                                    >
                                                        <Icon
                                                            type={settingIcons[
                                                                item.icon
                                                            ]}
                                                        />
                                                        <span class="min-w-0">
                                                            <span class="block">
                                                                <Text
                                                                    fontWeight="semibold"
                                                                >
                                                                    {item.label}
                                                                </Text>
                                                            </span><span
                                                                class="block"
                                                            >
                                                                {item.description}
                                                            </span>
                                                        </span>
                                                        <span
                                                            class="flex items-center gap-3"
                                                        >
                                                            {#if item.status}<Badge
                                                                    tone={item.statusTone ===
                                                                    "warning"
                                                                        ? "warning"
                                                                        : "success"}
                                                                >
                                                                    {item.status}
                                                                </Badge>{/if}
                                                            <Icon
                                                                type={ChevronRight}
                                                            />
                                                        </span>
                                                    </span>
                                                </Clickable>
                                            {/if}
                                        {/each}
                                    </Stack>
                                </Section>
                            {/each}
                        </div>
                    </div>
                {/if}
            </Box>
        </div>
    </Page>
    <SaveBar
        bind:this={saveBar}
        open={dirty}
        onSave={save}
        onDiscard={discard}
    />
    {#if bootstrap.toolbar.announcement}{#await import("$lib/ui/RevampAnnouncementDialog.svelte") then dialog}<dialog.default
                announcement={bootstrap.toolbar.announcement}
            />{/await}{/if}
</AppRoot>
