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
    import { Page } from "@yan-ad/woopify";
    import { CircleAlert } from "@lucide/svelte";
    import { Banner } from "@yan-ad/woopify";
    import {
        Button,
        SaveBar,
        Switch,
        useToast,
    } from "@yan-ad/woopify";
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

<Page heading={bootstrap.toolbar.title} inlineSize="base">
        <div class="grid">
            {#if error}
                <Banner tone="critical" icon={CircleAlert}>
                    {error}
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
                                        <Icon type={settingIcons[item.icon]} />
                                        <div class="grid min-w-0 gap-3">
                                            <div>
                                                <div>
                                                    <Text fontWeight="semibold">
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
                                                <Text fontWeight="semibold">
                                                    {bootstrap.i18n
                                                        .domesticInsurance ||
                                                        "Domestic Insurance"}
                                                </Text>
                                                <Switch
                                                    accessibilityLabel={item.label}
                                                    bind:checked={insurance}
                                                    disabled={saving}
                                                />
                                            </div>
                                        </div>
                                    </div>
                                {:else if item.toggle}
                                    <div
                                        class="grid grid-cols-[20px_minmax(0,1fr)_auto] items-center gap-3 p-4"
                                    >
                                        <Icon type={settingIcons[item.icon]} />
                                        <div class="min-w-0">
                                            <div>
                                                <Text fontWeight="semibold">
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
                                                event.button === 0 &&
                                                !event.metaKey &&
                                                !event.ctrlKey &&
                                                !event.shiftKey &&
                                                !event.altKey
                                            ) {
                                                event.preventDefault();
                                                navigateSettings(item.href!);
                                            }
                                        }}
                                    >
                                        <span
                                            class="grid grid-cols-[20px_minmax(0,1fr)_auto] items-center gap-3"
                                        >
                                            <Icon
                                                type={settingIcons[item.icon]}
                                            />
                                            <span class="min-w-0">
                                                <span class="block">
                                                    <Text fontWeight="semibold">
                                                        {item.label}
                                                    </Text>
                                                </span><span class="block">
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
                                                <Icon type={ChevronRight} />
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
</Page>
<SaveBar bind:this={saveBar} open={dirty} onSave={save} onDiscard={discard} />
