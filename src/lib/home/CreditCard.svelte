<script lang="ts">
  import { onMount } from 'svelte';
  import { History, Plus, Wallet } from '@lucide/svelte';
  import { Button, Section, Spinner } from '@yan-ad/woopify';
  import KACreditIcon from '$lib/payments/icons/KACreditIcon.svelte';
  import { kiriof_money_format } from '$lib/wordpress/money';
  import { homeAjax } from './ajax';
  import type { HomeBootstrap } from './types';

  let { bootstrap }: { bootstrap: HomeBootstrap } = $props();
  const request = new AbortController();
  let balance = $state<number | null>(null);
  let loading = $state(true);

  async function load(): Promise<void> {
    loading = true;
    try {
      const result = await homeAjax<{ status?: number; data?: { balance?: unknown } }>(
        bootstrap.ajax.url,
        'kiriof_get_credit_balance',
        { nonce: bootstrap.ajax.nonce },
        request.signal,
      );
      // An unverified balance stays unknown; it is never shown as zero.
      const value = result.data?.balance;
      balance = Number(result.status) === 200 && typeof value === 'number' ? value : null;
    } catch {
      balance = null;
    } finally {
      loading = false;
    }
  }

  onMount(() => {
    void load();
    return () => request.abort();
  });
</script>

{#if bootstrap.credit}
  <Section accessibilityLabel={bootstrap.i18n.credit} padding="none">
    <div class="flex flex-wrap items-center justify-between gap-4 bg-linear-to-br from-card to-muted p-4">
      <div class="flex flex-col gap-2">
        <div class="flex items-center gap-2">
          <Wallet class="size-4 shrink-0" aria-hidden="true" />
          <span>{bootstrap.i18n.credit}</span>
        </div>
        <div class="flex min-h-8 flex-wrap items-center gap-3">
          <KACreditIcon />
          {#if loading}
            <Spinner accessibilityLabel={bootstrap.i18n.loading} />
          {:else if balance === null}
            <span class="text-muted-foreground">{bootstrap.i18n.creditUnavailable}</span>
            <Button variant="tertiary" onclick={() => void load()}>{bootstrap.i18n.retry}</Button>
          {:else}
            <strong class="text-2xl leading-none">
              {kiriof_money_format(balance, window.kiriofMoneyFormat, false)}
            </strong>
          {/if}
        </div>
      </div>
      <div class="flex gap-2">
        <Button variant="primary" icon={Plus} href={bootstrap.credit.topUpUrl} target="_blank">
          {bootstrap.i18n.topUp}
        </Button>
        <Button variant="secondary" icon={History} href={bootstrap.credit.historyUrl} target="_blank">
          {bootstrap.i18n.history}
        </Button>
      </div>
    </div>
  </Section>
{/if}
