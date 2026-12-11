<script lang="ts">
  import { onMount } from 'svelte';
  import { Banner, Button, TextField, Badge, Spinner } from '@yan-ad/woopify';

  type Field = 'weight' | 'length' | 'width' | 'height';
  type Values = Record<Field, string>;
  type Row = { id: number; name: string; parentId: number; variation: boolean; hasVariations: boolean; values: Values; inherited: Values };
  type Result = { rows: Row[]; page: number; pages: number; total: number; units: { weight: string; dimension: string } };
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

  async function load(page = 1, parent = parentId): Promise<void> {
    const current = ++sequence;
    loading = true;
    error = '';
    try {
      const next = await request<Result>('kiriof_onboarding_products', { page: String(page), ...(parent ? { parentId: String(parent) } : {}) });
      if (current !== sequence) return;
      for (const row of next.rows) originals[row.id] = { ...row.values };
      result = next;
      parentId = parent;
    } catch (failure) {
      if (current === sequence) error = failure instanceof Error ? failure.message : i18n.loadFailed;
    } finally {
      if (current === sequence) loading = false;
    }
  }

  function edit(row: Row, field: Field, value: string): void {
    const next = { ...drafts[row.id], [field]: value };
    if (value === originals[row.id]?.[field]) delete next[field];
    const updated = { ...drafts };
    if (Object.keys(next).length) updated[row.id] = next;
    else delete updated[row.id];
    drafts = updated;
  }

  onMount(() => { void load(); return () => { sequence++; }; });
</script>

<div class="grid min-w-0 gap-4" aria-busy={loading || busy}>
  {#if parentId}
    <Button variant="tertiary" disabled={busy || loading} onclick={() => load(1, 0)}>{i18n.backToProducts}</Button>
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
              label={`${i18n[field]} (${field === 'weight' ? result.units.weight : result.units.dimension})`}
              value={drafts[row.id]?.[field] ?? row.values[field]}
              placeholder={drafts[row.parentId]?.[field] ?? row.inherited[field] ?? ''}
              inputMode="decimal"
              disabled={busy}
              oninput={(event) => edit(row, field, (event.currentTarget as HTMLInputElement).value)}
            />
          {/each}
        </div>
      </div>
    {:else}
      <p class="m-0 text-sm">{i18n.empty}</p>
    {/each}
    <div class="flex flex-wrap items-center justify-between gap-2">
      <Button variant="secondary" disabled={busy || result.page <= 1} onclick={() => load(result!.page - 1)}>{i18n.previous}</Button>
      <span>{result.page} / {Math.max(1, result.pages)}</span>
      <Button variant="secondary" disabled={busy || result.page >= result.pages} onclick={() => load(result!.page + 1)}>{i18n.next}</Button>
    </div>
  {/if}
</div>
