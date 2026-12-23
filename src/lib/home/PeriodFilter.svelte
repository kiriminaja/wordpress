<script lang="ts">
  import { untrack } from 'svelte';
  import { Calendar } from '@lucide/svelte';
  import { Button, DatePicker, Popover, Select } from '@yan-ad/woopify';
  import { periodPresets, storeToday, type PeriodPreset } from './period-presets';
  import type { HomePeriod } from './types';

  let {
    label,
    period,
    disabled,
    i18n,
    timeZone,
    types = [],
    onChange,
  }: {
    /** Widget name, so each period button is distinguishable. */
    label: string;
    period: HomePeriod;
    disabled: boolean;
    i18n: Record<string, string>;
    timeZone: string;
    /** Date columns to choose from, when the widget offers more than one. */
    types?: { value: string; label: string }[];
    onChange: (period: HomePeriod) => void;
  } = $props();

  const id = $props.id();
  const triggerId = `${id}-trigger`;
  const popoverId = `${id}-popover`;
  // Read again at each opening, so a tab left open past midnight moves on.
  let today = $state(untrack(() => storeToday(timeZone)));
  let open = $state(false);
  /** Unapplied choice: one day, or `start--end`, as the picker reports it. */
  let value = $state('');
  let view = $state(untrack(() => today.slice(0, 7)));
  let dateType = $state('');

  // The closed label and an open calendar also have to move past midnight.
  $effect(() => {
    const timer = setInterval(() => (today = storeToday(timeZone)), 60_000);
    return () => clearInterval(timer);
  });

  // Every opening starts from the applied period, dropping an abandoned choice.
  $effect.pre(() => {
    if (!open) return;
    today = storeToday(timeZone);
    value = period.date_from ? `${period.date_from}--${period.date_to}` : '';
    view = (period.date_from || storeToday(timeZone)).slice(0, 7);
    dateType = period.date_type;
  });

  const presets = $derived(periodPresets(i18n, today));
  const shortDay = (day: string) =>
    new Date(`${day}T12:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
  const triggerLabel = $derived.by(() => {
    const { date_from: from, date_to: to, date_type } = period;
    if (!from) return i18n.allPeriod;
    const range =
      presets.find((preset) => preset.from === from && preset.to === to)?.label ??
      (from === to ? shortDay(from) : `${shortDay(from)} – ${shortDay(to)}`);
    const type = types.find((option) => option.value === date_type)?.label;
    return type ? `${type}: ${range}` : range;
  });

  function choose(preset: PeriodPreset): void {
    value = `${preset.from}--${preset.to}`;
    view = preset.to.slice(0, 7);
  }

  function apply(from: string, to: string): void {
    open = false;
    onChange({ date_from: from, date_to: to, date_type: dateType || period.date_type });
  }
</script>

<Button
  id={triggerId}
  commandFor={popoverId}
  command="--toggle"
  variant="secondary"
  {disabled}
  accessibilityLabel={`${label}: ${i18n.filterBy}`}
  icon={Calendar}
>
  {triggerLabel}
</Button>
<Popover id={popoverId} anchor={triggerId} bind:open align="end">
  {#if open}
    <div class="flex max-w-[calc(100vw-2rem)] flex-col gap-2 p-3">
      <div class="flex flex-col gap-3 sm:flex-row">
        <div class="flex shrink-0 flex-row flex-wrap gap-1 sm:w-32 sm:flex-col sm:items-start">
          {#each presets as preset (preset.label)}
            <Button variant="tertiary" onclick={() => choose(preset)}>{preset.label}</Button>
          {/each}
        </div>
        <div class="w-64 max-w-full">
          <DatePicker
            type="range"
            accessibilityLabel={label}
            allow={`--${today}`}
            bind:value
            bind:view
          />
        </div>
      </div>
      <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-2">
        <div>
          {#if types.length}
            <Select
              label={i18n.filterBy}
              labelAccessibilityVisibility="exclusive"
              options={types}
              bind:value={dateType}
            />
          {/if}
        </div>
        <div class="flex gap-2">
          <Button variant="secondary" onclick={() => apply('', '')}>{i18n.reset}</Button>
          <Button
            variant="primary"
            disabled={!value}
            onclick={() => {
              const [from, to] = value.split('--');
              apply(from, to ?? from);
            }}
          >
            {i18n.apply}
          </Button>
        </div>
      </div>
    </div>
  {/if}
</Popover>
