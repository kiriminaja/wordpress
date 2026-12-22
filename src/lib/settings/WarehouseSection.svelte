<script lang="ts">
  import { Badge, Banner, Button, ButtonGroup, Divider, Modal, Page, Section, Switch, TextArea, TextField, Tooltip, useToast } from '@yan-ad/woopify';
  import { MapPin, Pencil, Plus, Star, Trash2 } from '@lucide/svelte';
  import { onDestroy, untrack } from 'svelte';
  import { toE164 } from '../phone';
  import SubdistrictCombobox from '../onboarding/SubdistrictCombobox.svelte';
  import { postWordPressAction, postWordPressRawAction } from '../wordpress/ajax';
  import LocationMap from './LocationMap.svelte';
  import type { Warehouse, WarehouseBootstrap, WarehouseData } from './types';

  type Area = { id: string | number; text?: string; label?: string };

  let { bootstrap }: { bootstrap: WarehouseBootstrap } = $props();
  const i18n = $derived(bootstrap.i18n);
  const uid = $props.id();
  let data = $state.raw<WarehouseData>(untrack(() => bootstrap.data));
  let draft = $state<Warehouse>();
  let removing = $state<Warehouse>();
  let editorOpen = $state(false);
  let deleteOpen = $state(false);
  // Remounts the map and area field for every newly opened editor.
  let editorKey = $state(0);
  let busy = $state(false);
  let error = $state('');
  let areas = $state<Area[]>([]);
  let areaLoading = $state(false);
  let searchTimer: ReturnType<typeof setTimeout> | undefined;
  const toast = useToast();
  // The translated sentence places the warehouse name, shown in bold, at %s.
  const deletePrompt = $derived((i18n.deleteConfirm ?? '').split('%s'));
  const atLimit = $derived(data.customCount >= data.customLimit);

  const blank = (): Warehouse => ({
    id: 0, name: '', phone: '', address: '', address_2: '', city: '', country: 'ID', state: '',
    sub_district_id: 0, sub_district_name: '', zip_code: '', latitude: '', longitude: '', is_default: false, is_active: true,
  });

  function open(location: Warehouse = blank()): void {
    draft = { ...location, phone: toE164(location.phone) || location.phone };
    areas = [];
    error = '';
    editorKey += 1;
    editorOpen = true;
  }

  function searchArea(term: string): void {
    clearTimeout(searchTimer);
    if (term.trim().length < 3) {
      areas = [];
      return;
    }
    searchTimer = setTimeout(async () => {
      areaLoading = true;
      try {
        areas = await postWordPressRawAction<Area[]>('kiriminaja_subdistrict_search', { term, 'data[term]': term, 'data[search]': term });
      } catch {
        error = i18n.areaFailed;
      } finally {
        areaLoading = false;
      }
    }, 250);
  }

  function selectArea(area: Area): void {
    if (!draft) return;
    draft.sub_district_id = Number(area.id);
    draft.sub_district_name = String(area.text ?? area.label ?? '');
  }

  async function mutate(action: string, values: Record<string, string>, message: string): Promise<boolean> {
    if (busy) return false;
    busy = true;
    error = '';
    try {
      const response = await postWordPressAction<WarehouseData>(action, values);
      if (response.data) data = response.data;
      toast.show(message);
      return true;
    } catch (failure) {
      error = failure instanceof Error ? failure.message : i18n.failed;
      return false;
    } finally {
      busy = false;
    }
  }

  async function save(): Promise<void> {
    if (!draft) return;
    const required = [draft.name, draft.phone, draft.address, draft.zip_code, draft.latitude, draft.longitude];
    if (required.some((value) => !value.trim()) || !draft.sub_district_id) {
      error = i18n.required;
      return;
    }
    const phone = toE164(draft.phone);
    if (!phone) {
      error = i18n.invalidPhone;
      return;
    }
    draft.phone = phone;
    const { is_default: _, is_active, ...fields } = draft;
    const values = Object.fromEntries(Object.entries(fields).map(([key, value]) => [key, String(value)]));
    if (await mutate('kiriof_save_warehouse', { ...values, is_active: is_active ? '1' : '0' }, i18n.saved)) editorOpen = false;
  }

  async function toggle(location: Warehouse, active: boolean): Promise<void> {
    if (busy) return;
    const previous = data;
    // Show the new state at once; a failed request restores the saved one.
    data = { ...data, locations: data.locations.map((row) => (row.id === location.id ? { ...row, is_active: active } : row)) };
    if (!(await mutate('kiriof_toggle_warehouse', { id: String(location.id), is_active: active ? '1' : '0' }, i18n.saved))) data = previous;
  }

  async function remove(): Promise<void> {
    if (!removing) return;
    if (await mutate('kiriof_delete_warehouse', { id: String(removing.id) }, i18n.deleted)) deleteOpen = false;
  }

  // The area label already carries the city and postcode.
  const region = (location: Warehouse): string => location.sub_district_name || [location.city, location.zip_code].filter(Boolean).join(', ') || '—';

  onDestroy(() => clearTimeout(searchTimer));
</script>

<Page heading={bootstrap.toolbar.title} inlineSize="base">
  {#snippet primaryAction()}
    <Button variant="primary" icon={Plus} disabled={busy || atLimit} onclick={() => open()}>{i18n.add}</Button>
  {/snippet}
  {#if error && !editorOpen && !deleteOpen}<Banner tone="critical">{error}</Banner>{/if}
  <div class="mb-3">
    <Banner tone={atLimit ? 'warning' : 'info'}>
      {i18n.usage.replace('%1$d', String(data.customCount)).replace('%2$d', String(data.customLimit))}
    </Banner>
  </div>
  <Section accessibilityLabel={bootstrap.toolbar.title}>
    {#each data.locations as location, index (location.id)}
      {@const tip = `${uid}-${location.id}`}
      {#if index > 0}<Divider />{/if}
      <article class="flex flex-wrap items-center gap-3 py-2">
        <MapPin class="size-5 text-muted-foreground" aria-hidden="true" />
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-2">
            <strong>{location.name}</strong>
            {#if location.is_default}<Badge tone="success">{i18n.primary}</Badge>{/if}
          </div>
          <p class="m-0 text-sm text-muted-foreground">{region(location)}</p>
        </div>
        {#if !location.is_default}
          <Switch
            accessibilityLabel={`${i18n.active}: ${location.name}`}
            disabled={busy}
            bind:checked={() => location.is_active, (active) => toggle(location, active)}
          />
        {/if}
        <ButtonGroup gap="none" accessibilityLabel={location.name}>
          {#if !location.is_default}
            <Button icon={Star} accessibilityLabel={i18n.setPrimary} interestFor={`${tip}-primary`} disabled={busy || !location.is_active} onclick={() => mutate('kiriof_set_primary_warehouse', { id: String(location.id) }, i18n.saved)} />
          {/if}
          <Button icon={Pencil} accessibilityLabel={i18n.edit} interestFor={`${tip}-edit`} disabled={busy} onclick={() => open(location)} />
          {#if !location.is_default}
            <Button icon={Trash2} tone="critical" accessibilityLabel={i18n.delete} interestFor={`${tip}-delete`} disabled={busy} onclick={() => { removing = location; error = ''; deleteOpen = true; }} />
          {/if}
        </ButtonGroup>
        <Tooltip id={`${tip}-edit`} content={i18n.edit} />
        {#if !location.is_default}
          <Tooltip id={`${tip}-primary`} content={i18n.setPrimary} />
          <Tooltip id={`${tip}-delete`} content={i18n.delete} />
        {/if}
      </article>
    {:else}
      <p class="text-sm">{i18n.empty}</p>
    {/each}
  </Section>
</Page>

<Modal bind:open={editorOpen} heading={draft?.id ? i18n.editTitle : i18n.addTitle} size="large">
  {#if draft && editorOpen}
    {#key editorKey}
      <div class="grid gap-3">
        {#if error}<Banner tone="critical">{error}</Banner>{/if}
        <div class="grid gap-3 sm:grid-cols-2">
          <TextField id="warehouse-name" label={i18n.name} maxLength={40} bind:value={draft.name} />
          <TextField id="warehouse-phone" label={i18n.phone} bind:value={draft.phone} onblur={() => { if (draft) draft.phone = toE164(draft.phone) || draft.phone; }} />
        </div>
        <TextArea id="warehouse-address" label={i18n.address} rows={3} bind:value={draft.address} />
        <TextField id="warehouse-address-2" label={i18n.address2} bind:value={draft.address_2} />
        <div class="grid gap-3 sm:grid-cols-3">
          <SubdistrictCombobox
            label={i18n.area}
            value={draft.sub_district_name}
            {areas}
            loading={areaLoading}
            placeholder={i18n.searchArea}
            loadingText={i18n.areaLoading}
            noResultsText={i18n.areaEmpty}
            typeMoreText={i18n.areaTypeMore}
            onSearch={searchArea}
            onSelect={selectArea}
          />
          <TextField id="warehouse-city" label={i18n.city} bind:value={draft.city} />
          <TextField id="warehouse-zip" label={i18n.zip} bind:value={draft.zip_code} />
        </div>
        <LocationMap
          config={bootstrap.map}
          latitude={draft.latitude}
          longitude={draft.longitude}
          label={i18n.pin}
          locateLabel={i18n.myLocation}
          unavailableLabel={i18n.mapUnavailable}
          locationFailedLabel={i18n.locationFailed}
          onSelect={(latitude, longitude) => {
            if (!draft) return;
            draft.latitude = latitude;
            draft.longitude = longitude;
          }}
        />
      </div>
    {/key}
  {/if}
  {#snippet secondaryActions()}
    <Button disabled={busy} onclick={() => { editorOpen = false; }}>{i18n.cancel}</Button>
  {/snippet}
  {#snippet primaryAction()}
    <Button variant="primary" loading={busy} disabled={busy} onclick={save}>{i18n.save}</Button>
  {/snippet}
</Modal>

<Modal bind:open={deleteOpen} heading={i18n.deleteTitle} size="small">
  <div class="grid gap-3">
    {#if error}<Banner tone="critical">{error}</Banner>{/if}
    <p class="m-0 text-sm text-foreground">
      {deletePrompt[0]}<strong class="break-words">{removing?.name}</strong>{deletePrompt[1] ?? ''}
    </p>
  </div>
  {#snippet secondaryActions()}
    <Button disabled={busy} onclick={() => { deleteOpen = false; }}>{i18n.cancel}</Button>
  {/snippet}
  {#snippet primaryAction()}
    <Button variant="primary" tone="critical" loading={busy} disabled={busy} onclick={remove}>{i18n.delete}</Button>
  {/snippet}
</Modal>
