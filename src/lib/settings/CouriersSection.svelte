<script lang="ts">
  import { AppRoot, Page, Button as HeaderButton } from '@yan-ad/woopify';
  import PluginUpdateDialog from '$lib/ui/PluginUpdateDialog.svelte';
  import RevampAnnouncementDialog from '$lib/ui/RevampAnnouncementDialog.svelte';
  import { X as WoopifyX } from '@lucide/svelte';
  import { RefreshCw as WoopifyRefresh } from '@lucide/svelte';
  import { Check as WoopifyCheck } from '@lucide/svelte';
  import { ButtonGroup, Button } from '@yan-ad/woopify';
  import { onDestroy, onMount } from 'svelte';
  import { Alert, AlertDescription, AlertTitle } from '$lib/components/ui/alert';
  import { IconAlertCircle, IconCheck, IconLoader2, IconSearch } from '@tabler/icons-svelte';
  import * as InputGroup from '$lib/components/ui/input-group';
  import CourierServicePicker from '$lib/couriers/CourierServicePicker.svelte';
  import {
    initializeSelection,
    selectionPayload,
    setAllServices,
    type Courier,
    type CourierPayload,
    type SelectionState,
  } from '$lib/couriers/selection';
  import type { CouriersBootstrap } from './types';
  import { postWordPressAction } from '$lib/wordpress/ajax';

  let { bootstrap }: { bootstrap: CouriersBootstrap } = $props();
  let couriers = $state<Courier[]>([]);
  const prefix = $props.id();
  let search = $state('');
  let selectionState = $state<SelectionState>({
    selection: {},
    remembered: {},
  });
  let loading = $state(true);
  let loaded = $state(false);
  let saving = $state(false);
  let error = $state('');
  let saveState = $state<'idle' | 'saving' | 'saved' | 'error'>('idle');
  let failedSelection = $state<SelectionState | undefined>();
  let requestController: AbortController | undefined;
  let destroyed = false;

  function sameSelection(left: SelectionState, right: SelectionState): boolean {
    return couriers.every((courier) => {
      const leftServices = left.selection[courier.code] ?? [];
      const rightServices = right.selection[courier.code] ?? [];
      return (
        leftServices.length === rightServices.length &&
        leftServices.every((code) => rightServices.includes(code))
      );
    });
  }

  async function persist(next: SelectionState): Promise<void> {
    if (!loaded || loading || saving) return;
    if (sameSelection(next, selectionState)) return;
    const previous = selectionState;
    selectionState = next;
    saving = true;
    saveState = 'saving';
    error = '';
    failedSelection = undefined;
    try {
      await postWordPressAction(
        'kiriof_store_courier_whitelist',
        selectionPayload(next.selection, couriers),
      );
      if (destroyed) return;
      saveState = 'saved';
    } catch (requestError) {
      if (destroyed) return;
      selectionState = previous;
      error = requestError instanceof Error ? requestError.message : bootstrap.i18n.saveFailed;
      saveState = 'error';
      failedSelection = next;
    } finally {
      if (!destroyed) saving = false;
    }
  }

  async function loadCouriers(): Promise<void> {
    if (loaded || saving) return;
    requestController?.abort();
    const controller = new AbortController();
    requestController = controller;
    loading = true;
    error = '';
    try {
      const response = await postWordPressAction<CourierPayload>(
        'kiriof_get_courier_whitelist',
        {},
        { signal: controller.signal },
      );
      if (destroyed || controller.signal.aborted) return;
      if (!response.data || !Array.isArray(response.data.couriers))
        throw new Error(bootstrap.i18n.loadFailed);
      const result = initializeSelection(response.data);
      couriers = result.couriers;
      selectionState = result.state;
      loaded = true;
    } catch (requestError) {
      if (destroyed || controller.signal.aborted) return;
      error = requestError instanceof Error ? requestError.message : bootstrap.i18n.loadFailed;
    } finally {
      if (!destroyed && requestController === controller) loading = false;
    }
  }

  function setAll(enabled: boolean): void {
    if (!loaded || loading || saving) return;
    void persist(setAllServices(selectionState, couriers, enabled));
  }

  onMount(() => {
    void loadCouriers();
  });

  onDestroy(() => {
    destroyed = true;
    requestController?.abort();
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

    <InputGroup.Root
      class="kiriof-couriers-search !h-[34px] !w-full !min-w-0 !bg-background sm:!w-64"
    >
      <InputGroup.Addon align="inline-start">
        <IconSearch class="size-4" aria-hidden="true" />
      </InputGroup.Addon>
      <InputGroup.Input
        id={`${prefix}-search`}
        type="search"
        bind:value={search}
        aria-label={bootstrap.i18n.searchCouriers ?? 'Search couriers or services'}
        placeholder={bootstrap.i18n.searchCouriers ?? 'Search couriers or services'}
      />
    </InputGroup.Root>
    <ButtonGroup>
      <Button
        disabled={!loaded ||
          loading ||
          saving ||
          couriers.length === 0 ||
          sameSelection(setAllServices(selectionState, couriers, true), selectionState)}
        onclick={() => setAll(true)}
        variant="primary"
        icon={WoopifyCheck}
      >
        <span>{bootstrap.i18n.enableAll}</span>
      </Button>
      <Button
        variant="secondary"
        disabled={!loaded ||
          loading ||
          saving ||
          couriers.length === 0 ||
          sameSelection(setAllServices(selectionState, couriers, false), selectionState)}
        onclick={() => setAll(false)}
        icon={WoopifyX}
      >
        <span>{bootstrap.i18n.disableAll}</span>
      </Button>
    </ButtonGroup>
  
    {/snippet}
<div class="kiriof-shadcn contents">
  
</div>
<div class="!grid w-full min-w-0 gap-4">
  {#if loading}
    <div
      class="flex min-h-40 flex-col items-center justify-center gap-3 text-sm text-muted-foreground"
      role="status"
      aria-live="polite"
    >
      <IconLoader2 class="h-6 w-6 animate-spin text-primary" aria-hidden="true" />
      <span>{bootstrap.i18n.loading}</span>
    </div>
  {:else if !loaded}
    <Alert variant="destructive">
      <IconAlertCircle aria-hidden="true" />
      <AlertTitle>{bootstrap.i18n.loadFailed}</AlertTitle>
      <AlertDescription>{error}</AlertDescription>
      <Button variant="secondary" onclick={loadCouriers} icon={WoopifyRefresh}>
        {bootstrap.i18n.retry ?? 'Retry'}
      </Button>
    </Alert>
  {:else if couriers.length === 0}
    <p class="py-8 text-center text-sm text-muted-foreground">
      {bootstrap.i18n.noCouriers}
    </p>
  {:else}
    <CourierServicePicker
      {couriers}
      bind:search
      showSearch={false}
      i18n={bootstrap.i18n}
      state={selectionState}
      disabled={saving || loading}
      onChange={(next) => {
        void persist(next);
      }}
    />
  {/if}
  {#if error && loaded}
    <Alert variant="destructive">
      <IconAlertCircle aria-hidden="true" />
      <AlertTitle>{bootstrap.i18n.saveFailed}</AlertTitle>
      <AlertDescription>{error}</AlertDescription>
      <Button
        variant="secondary"
        disabled={saving || !failedSelection}
        onclick={() => failedSelection && persist(failedSelection)}
        icon={WoopifyRefresh}
      >
        {bootstrap.i18n.retry ?? 'Retry'}
      </Button>
    </Alert>
  {/if}
  <div class="flex items-center gap-2 text-xs text-muted-foreground" aria-live="polite">
    {#if saveState === 'saving'}
      <IconLoader2 class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
      <span>{bootstrap.i18n.saving ?? 'Saving…'}</span>
    {:else if saveState === 'saved'}
      <IconCheck class="h-3.5 w-3.5 text-primary" aria-hidden="true" />
      <span>{bootstrap.i18n.saved ?? 'Saved'}</span>
    {:else if saveState === 'error'}
      <IconAlertCircle class="h-3.5 w-3.5 text-destructive" aria-hidden="true" />
      <span class="text-destructive">{bootstrap.i18n.saveFailed}</span>
    {/if}
    <span>{bootstrap.i18n.autoSave ?? 'Changes are saved automatically.'}</span>
  </div>
</div>
  </Page>
  {#if bootstrap.toolbar.announcement}<RevampAnnouncementDialog announcement={bootstrap.toolbar.announcement} />{/if}
</AppRoot>
