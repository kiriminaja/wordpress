<script lang="ts">
  import { ButtonGroup, Button, DateField } from '@yan-ad/woopify';
  import { untrack } from 'svelte';
  import { parseDate } from '@internationalized/date';

  let {
    dateFrom = '',
    dateTo = '',
    applyLabel,
    clearLabel,
    locale = 'en-US',
    onChange,
  }: {
    dateFrom?: string;
    dateTo?: string;
    applyLabel: string;
    clearLabel: string;
    locale?: string;
    onChange: (range: { date_from: string; date_to: string; month: string }) => void;
  } = $props();

  function validDate(value: string): boolean {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    try {
      return parseDate(value).toString() === value;
    } catch {
      return false;
    }
  }

  function load(): { start: string; end: string } {
    return {
      start: validDate(dateFrom) ? dateFrom : '',
      end: validDate(dateTo) ? dateTo : '',
    };
  }

  let value = $state(untrack(load));
  const canApply = $derived(validDate(value.start) && validDate(value.end));

  function apply(): void {
    if (!canApply) return;
    // Calendar dates are inclusive; sorting ISO dates also allows a same-day range.
    const [start, end] = [value.start, value.end].sort();
    value = { start, end };
    onChange({ date_from: start, date_to: end, month: '' });
  }
</script>

<div class="grid gap-3 p-3">
  <DateField
    label={locale.startsWith('id') ? 'Tanggal mulai' : 'Start date'}
    bind:value={value.start}
  />
  <DateField
    label={locale.startsWith('id') ? 'Tanggal akhir' : 'End date'}
    bind:value={value.end}
  />
</div>
<div class="flex justify-end gap-2 border-t border-border p-3">
  <ButtonGroup>
    <Button
      variant="tertiary"
      onclick={() => {
        value = { start: '', end: '' };
        onChange({ date_from: '', date_to: '', month: '' });
      }}
    >
      {clearLabel}
    </Button>
    <Button
      disabled={!canApply}
      onclick={apply}
      variant="primary"
    >
      {applyLabel}
    </Button>
  </ButtonGroup>
</div>
