<script lang="ts" generics="Row">
  import type { Snippet } from 'svelte';
  import { Button, Section, Spinner } from '@yan-ad/woopify';
  import PeriodFilter from './PeriodFilter.svelte';
  import type { HomePeriod } from './types';

  let {
    title,
    headings,
    rows,
    rowKey,
    row,
    loading,
    period,
    i18n,
    timeZone,
    pageSize = 0,
    onChange,
    onRetry,
  }: {
    title: string;
    headings: string[];
    /** Null when the figures could not be loaded. */
    rows: Row[] | null;
    rowKey: (row: Row) => string | number;
    row: Snippet<[Row]>;
    loading: boolean;
    period: HomePeriod;
    i18n: Record<string, string>;
    timeZone: string;
    pageSize?: number;
    onChange: (period: HomePeriod) => void;
    onRetry: () => void;
  } = $props();

  let page = $state(1);
  const pages = $derived(pageSize ? Math.max(1, Math.ceil((rows?.length ?? 0) / pageSize)) : 1);
  const current = $derived(Math.min(page, pages));
  const visible = $derived(
    pageSize ? (rows ?? []).slice((current - 1) * pageSize, current * pageSize) : (rows ?? []),
  );
</script>

<div class="flex min-w-0 flex-col gap-2">
  <div class="flex items-center justify-between gap-2">
    <h2 class="m-0 text-sm font-semibold">{title}</h2>
    <PeriodFilter
      label={title}
      {period}
      disabled={loading}
      {i18n}
      {timeZone}
      onChange={(next) => {
        page = 1;
        onChange(next);
      }}
    />
  </div>
  <Section accessibilityLabel={title} padding="none">
    {#if loading}
      <div class="flex justify-center p-6"><Spinner accessibilityLabel={i18n.loading} /></div>
    {:else if rows === null}
      <div class="flex flex-col items-center gap-2 p-6">
        <p class="m-0" role="alert">{i18n.loadError}</p>
        <Button variant="secondary" onclick={onRetry}>{i18n.retry}</Button>
      </div>
    {:else if rows.length === 0}
      <p class="m-0 p-6 text-center text-muted-foreground">{i18n.empty}</p>
    {:else}
      <div class="overflow-x-auto">
        <table class="w-full border-collapse text-left">
          <thead class="bg-muted text-muted-foreground">
            <tr>
              {#each headings as heading (heading)}
                <th scope="col" class="px-4 py-2 font-medium">{heading}</th>
              {/each}
            </tr>
          </thead>
          <tbody>
            {#each visible as item (rowKey(item))}
              <tr class="border-t border-border">
                {@render row(item)}
              </tr>
            {/each}
          </tbody>
        </table>
      </div>
      {#if pages > 1}
        <div class="flex items-center justify-center gap-3 border-t border-border p-2">
          <Button variant="tertiary" disabled={current === 1} onclick={() => (page = current - 1)}>
            {i18n.previous}
          </Button>
          <span>{current} / {pages}</span>
          <Button variant="tertiary" disabled={current === pages} onclick={() => (page = current + 1)}>
            {i18n.next}
          </Button>
        </div>
      {/if}
    {/if}
  </Section>
</div>
