<script lang="ts">
  import { onMount } from 'svelte';
  import { Banner, Button, TextField, SearchField, Badge, Spinner } from '@yan-ad/woopify';
  import { ChevronLeft, ChevronRight } from '@lucide/svelte';

  import { formatMeasurement, parseMeasurement, type NumberFormat } from './measurement-format';

  type Field = 'weight' | 'length' | 'width' | 'height';
  type Values = Record<Field, string>;
  type Row = { id: number; name: string; parentId: number; variation: boolean; hasVariations: boolean; values: Values; inherited: Values };
  type Result = { rows: Row[]; page: number; pages: number; total: number; units: { weight: string; dimension: string }; format?: NumberFormat };
  let { request, drafts = $bindable({}), busy = false, i18n }: {
    request: <T>(action: string, values?: Record<string, string>) => Promise<T>;
    drafts?: Record<number, Partial<Values>>;
    busy?: boolean;
    i18n: Record<string, string>;
  } = $props();
  const fields: Field[] = ['weight', 'length', 'width', 'height'];
  const prefix = $props.id();
  let result = $state<Result>();
  let parentId = $state(0);
  let loading = $state(false);
  let error = $state('');
  let sequence = 0;
  let originals = $state<Record<number, Values>>({});
  let search = $state('');
  // The focused field keeps the merchant's own text, without grouping.
  let typing = $state<Record<string, string>>({});
  const format = $derived(result?.format ?? { decimal: '.', thousand: ',' });
  let searchTimer: ReturnType<typeof setTimeout> | undefined;

  function find(value: string): void {
    if (value === search) return;
    search = value;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => void load(1, 0), 250);
  }

  async function load(page = 1, parent = parentId): Promise<void> {
    const current = ++sequence;
    loading = true;
    error = '';
    try {
      const next = await request<Result>('kiriof_onboarding_products', {
        page: String(page),
        ...(parent ? { parentId: String(parent) } : search.trim() ? { search: search.trim() } : {}),
      });
      if (current !== sequence) return;
      typing = {};
      for (const row of next.rows) originals[row.id] = { ...row.values };
      result = next;
      parentId = parent;
    } catch (failure) {
      if (current === sequence) error = failure instanceof Error ? failure.message : i18n.loadFailed;
    } finally {
      if (current === sequence) loading = false;
    }
  }

  const raw = (row: Row, field: Field): string => drafts[row.id]?.[field] ?? row.values[field];

  function focus(row: Row, field: Field): void {
    typing[`${row.id}-${field}`] = formatMeasurement(raw(row, field), { ...format, thousand: '' });
  }

  function edit(row: Row, field: Field, text: string): void {
    typing[`${row.id}-${field}`] = text;
    const value = parseMeasurement(text, format);
    const next = { ...drafts[row.id], [field]: value };
    if (value === originals[row.id]?.[field]) delete next[field];
    const updated = { ...drafts };
    if (Object.keys(next).length) updated[row.id] = next;
    else delete updated[row.id];
    drafts = updated;
  }

  onMount(() => { void load(); return () => { sequence++; clearTimeout(searchTimer); }; });
</script>

<div class="grid min-w-0 gap-4" aria-busy={loading || busy}>
  <div class="flex flex-wrap items-center justify-between gap-2">
    {#if parentId}
      <Button variant="tertiary" disabled={busy || loading} onclick={() => load(1, 0)}>{i18n.backToProducts}</Button>
    {:else}
      <div class="w-full min-w-0 sm:w-64">
        <SearchField id={`${prefix}-search`} bind:value={() => search, find} accessibilityLabel={i18n.search} placeholder={i18n.search} />
      </div>
    {/if}
    {#if result && result.pages > 1}
      <div class="ml-auto flex items-center gap-2">
        <Button variant="secondary" icon={ChevronLeft} accessibilityLabel={i18n.previous} disabled={busy || loading || result.page <= 1} onclick={() => load(result!.page - 1)} />
        <span class="text-sm tabular-nums">{result.page} / {result.pages}</span>
        <Button variant="secondary" icon={ChevronRight} accessibilityLabel={i18n.next} disabled={busy || loading || result.page >= result.pages} onclick={() => load(result!.page + 1)} />
      </div>
    {/if}
  </div>
  {#if parentId}
    <p class="m-0 text-sm text-muted-foreground">{i18n.inheritanceHint}</p>
  {/if}
  {#if error}
    <Banner tone="critical">{error}
      {#snippet secondaryActions()}<Button disabled={busy || loading} onclick={() => load()}>{i18n.retry}</Button>{/snippet}
    </Banner>
  {/if}
  {#if loading}
    <Spinner accessibilityLabel={i18n.loading} />
  {:else if result}
    {#each result.rows as row (row.id)}
      <div class="grid min-w-0 gap-3 border-b border-border pb-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <strong>{row.name}</strong>
          {#if row.hasVariations}<Button variant="tertiary" disabled={busy} onclick={() => load(1, row.id)}>{i18n.variations}</Button>{/if}
          {#if row.variation}<Badge>{i18n.optional}</Badge>{/if}
        </div>
        <div class="grid min-w-0 grid-cols-2 gap-3 sm:grid-cols-4">
          {#each fields as field}
            <TextField
              id={`${prefix}-${row.id}-${field}`}
              label={i18n[field]}
              suffix={field === 'weight' ? result.units.weight : result.units.dimension}
              value={typing[`${row.id}-${field}`] ?? formatMeasurement(raw(row, field), format)}
              placeholder={formatMeasurement(drafts[row.parentId]?.[field] ?? row.inherited[field] ?? '', format)}
              inputMode="decimal"
              disabled={busy}
              onfocus={() => focus(row, field)}
              onblur={() => delete typing[`${row.id}-${field}`]}
              oninput={(event) => edit(row, field, (event.currentTarget as HTMLInputElement).value)}
            />
          {/each}
        </div>
      </div>
    {:else}
      <p class="m-0 text-sm">{i18n.empty}</p>
    {/each}
  {/if}
</div>
