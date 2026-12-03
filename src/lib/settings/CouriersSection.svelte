<script lang="ts">
    import {
        Page,
        Button,
        Banner,
        SaveBar,
        Stack,
        Box,
        useToast,
    } from "@yan-ad/woopify";
    import { RefreshCw as WoopifyRefresh, CircleAlert } from "@lucide/svelte";
    import { onDestroy, onMount } from "svelte";
    import { IconLoader2 } from "@tabler/icons-svelte";
    import CourierServicePicker from "$lib/couriers/CourierServicePicker.svelte";
    import {
        initializeSelection,
        selectionPayload,
        type Courier,
        type CourierPayload,
        type SelectionState,
    } from "$lib/couriers/selection";
    import type { CouriersBootstrap } from "./types";
    import { postWordPressAction } from "$lib/wordpress/ajax";

    let { bootstrap }: { bootstrap: CouriersBootstrap } = $props();
    let couriers = $state<Courier[]>([]);
    let selectionState = $state<SelectionState>({
        selection: {},
        remembered: {},
    });
    let savedSelection = $state<SelectionState>({
        selection: {},
        remembered: {},
    });
    let loading = $state(true);
    let loaded = $state(false);
    let saving = $state(false);
    let error = $state("");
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
    const dirty = $derived(
        loaded && !sameSelection(selectionState, savedSelection),
    );
    let requestController: AbortController | undefined;
    let destroyed = false;

    function cloneSelection(state: SelectionState): SelectionState {
        return {
            selection: Object.fromEntries(
                Object.entries(state.selection).map(([code, services]) => [
                    code,
                    [...services],
                ]),
            ),
            remembered: Object.fromEntries(
                Object.entries(state.remembered).map(([code, services]) => [
                    code,
                    [...services],
                ]),
            ),
        };
    }

    function sameSelection(
        left: SelectionState,
        right: SelectionState,
    ): boolean {
        return couriers.every((courier) => {
            const leftServices = left.selection[courier.code] ?? [];
            const rightServices = right.selection[courier.code] ?? [];
            return (
                leftServices.length === rightServices.length &&
                leftServices.every((code) => rightServices.includes(code))
            );
        });
    }

    async function save(): Promise<boolean> {
        if (!loaded || loading || saving) return false;
        if (!dirty) return true;
        const snapshot = cloneSelection(selectionState);
        saving = true;
        const toastId = toast.show(bootstrap.i18n.saving ?? "Saving…", {
            loading: true,
        });
        try {
            await postWordPressAction(
                "kiriof_store_courier_whitelist",
                selectionPayload(snapshot.selection, couriers),
            );
            if (destroyed) return false;
            savedSelection = snapshot;
            toast.update(toastId, bootstrap.i18n.saved ?? "Saved", {
                loading: false,
                isError: false,
                duration: 5000,
            });
            return true;
        } catch (requestError) {
            if (destroyed) return false;
            toast.update(
                toastId,
                requestError instanceof Error
                    ? requestError.message
                    : bootstrap.i18n.saveFailed,
                { loading: false, isError: true, duration: 5000 },
            );
            return false;
        } finally {
            if (!destroyed) saving = false;
        }
    }

    function discard(): boolean {
        if (saving) return false;
        selectionState = cloneSelection(savedSelection);
        toast.show(bootstrap.i18n.discarded ?? "Changes discarded");
        return true;
    }

    async function loadCouriers(): Promise<void> {
        if (loaded || saving) return;
        requestController?.abort();
        const controller = new AbortController();
        requestController = controller;
        loading = true;
        error = "";
        try {
            const response = await postWordPressAction<CourierPayload>(
                "kiriof_get_courier_whitelist",
                {},
                { signal: controller.signal },
            );
            if (destroyed || controller.signal.aborted) return;
            if (!response.data || !Array.isArray(response.data.couriers))
                throw new Error(bootstrap.i18n.loadFailed);
            const result = initializeSelection(response.data);
            couriers = result.couriers;
            savedSelection = cloneSelection(result.state);
            selectionState = cloneSelection(result.state);
            loaded = true;
        } catch (requestError) {
            if (destroyed || controller.signal.aborted) return;
            error =
                requestError instanceof Error
                    ? requestError.message
                    : bootstrap.i18n.loadFailed;
        } finally {
            if (!destroyed && requestController === controller) loading = false;
        }
    }

    onMount(() => {
        void loadCouriers();
    });

    onDestroy(() => {
        destroyed = true;
        requestController?.abort();
    });
</script>

<SaveBar
    bind:this={saveBar}
    open={dirty}
    message={bootstrap.i18n.unsavedChanges ?? "Unsaved changes"}
    saveLabel={bootstrap.i18n.save ?? "Save"}
    discardLabel={bootstrap.i18n.discard ?? "Discard"}
    onSave={save}
    onDiscard={discard}
/>
<Page heading={bootstrap.toolbar.title} inlineSize="small">
    <Stack direction="block" alignItems="center" gap="none">
        <div class="grid! min-w-0 gap-4">
            {#if loading}
                <div
                    class="flex min-h-40 flex-col items-center justify-center gap-3 text-sm text-muted-foreground"
                    role="status"
                    aria-live="polite"
                >
                    <IconLoader2
                        class="h-6 w-6 animate-spin text-primary"
                        aria-hidden="true"
                    />
                    <span>{bootstrap.i18n.loading}</span>
                </div>
            {:else if !loaded}
                <Banner
                    tone="critical"
                    heading={bootstrap.i18n.loadFailed}
                    icon={CircleAlert}
                >
                    {error}
                    {#snippet secondaryActions()}
                        <Button
                            variant="secondary"
                            onclick={loadCouriers}
                            icon={WoopifyRefresh}
                        >
                            {bootstrap.i18n.retry ?? "Retry"}
                        </Button>
                    {/snippet}
                </Banner>
            {:else if couriers.length === 0}
                <p class="py-8 text-center text-sm text-muted-foreground">
                    {bootstrap.i18n.noCouriers}
                </p>
            {:else}
                <CourierServicePicker
                    {couriers}
                    i18n={bootstrap.i18n}
                    state={selectionState}
                    disabled={saving || loading}
                    onChange={(next) => {
                        if (!saving && !loading) selectionState = next;
                    }}
                />
            {/if}
        </div>
    </Stack>
</Page>
