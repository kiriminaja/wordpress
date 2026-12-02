<script lang="ts">
  import { tick, untrack } from 'svelte';
  import { IconCalendar, IconChevronDown } from '@tabler/icons-svelte';
  import { Button } from '$lib/components/ui/button';
  import { Popover } from '@yan-ad/woopify';

  let {
    dateFrom = '',
    dateTo = '',
    month = '',
    disabled = false,
    label,
    applyLabel,
    clearLabel,
    locale = 'en-US',
    loadingLabel = 'Loading…',
    errorLabel = 'Unable to load calendar.',
    retryLabel = 'Retry',
    onChange,
  }: {
    dateFrom?: string;
    dateTo?: string;
    month?: string;
    disabled?: boolean;
    label: string;
    applyLabel: string;
    clearLabel: string;
    locale?: string;
    loadingLabel?: string;
    errorLabel?: string;
    retryLabel?: string;
    onChange: (range: { date_from: string; date_to: string; month: string }) => void;
  } = $props();
  const id = $props.id();
  const triggerId = `${id}-trigger`;
  const popoverId = `${id}-popover`;
  let open = $state(false);
  let panelPromise = $state<Promise<typeof import('./DateRangePanel.svelte')> | undefined>();
  const displayLabel = $derived(
    dateFrom || dateTo ? `${dateFrom || '…'} – ${dateTo || '…'}` : month || label,
  );

  function load(): void {
    panelPromise = import('./DateRangePanel.svelte');
  }

  $effect(() => {
    if (open) untrack(load);
    else panelPromise = undefined;
  });
</script>

<Button
  id={triggerId}
  commandFor={popoverId}
  command="--toggle"
  variant="secondary"
  {disabled}
  accessibilityLabel={label}
>
  <IconCalendar data-icon="inline-start" />{displayLabel}<IconChevronDown data-icon="inline-end" />
</Button>
<Popover id={popoverId} anchor={triggerId} bind:open align="end">
  {#if open && panelPromise}
    {#await panelPromise}
      <p class="p-3" role="status">{loadingLabel}</p>
    {:then { default: Panel }}
      <Panel
        {dateFrom}
        {dateTo}
        {locale}
        {applyLabel}
        {clearLabel}
        onChange={(range) => {
          open = false;
          onChange(range);
          void tick().then(() => document.getElementById(triggerId)?.focus());
        }}
      />
    {:catch}
      <div class="p-3">
        <p role="alert">{errorLabel}</p>
        <Button variant="secondary" onclick={load}>{retryLabel}</Button>
      </div>
    {/await}
  {/if}
</Popover>
