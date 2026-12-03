<script lang="ts">
  import { kiriof_money_format } from '$lib/wordpress/money';
  import { ChoiceList, Icon } from '@yan-ad/woopify';
  import { CircleCheck } from '@lucide/svelte';
  import KACreditIcon from './icons/KACreditIcon.svelte';
  import QRISIcon from './icons/QRISIcon.svelte';
  import type { PaymentMethodOption } from './types';

  let { idPrefix, value = $bindable(''), options, label, balanceLabel, disabled = false, invalid = false, required = false, onValueChange }: {
    idPrefix: string; value?: string; options: PaymentMethodOption[]; label: string; balanceLabel: string;
    disabled?: boolean; invalid?: boolean; required?: boolean; onValueChange?: (value: string) => void;
  } = $props();

  const paymentOptions = $derived([...options]
    .sort((a, b) => (a.value === 'credit' ? 0 : 1) - (b.value === 'credit' ? 0 : 1))
    .map((option) => ({
      value: option.value,
      label: option.title,
      details: [
        option.value === 'credit' && typeof option.balance === 'number' && Number.isFinite(option.balance) && option.balance >= 0
          ? `${balanceLabel} ${kiriof_money_format(option.balance, undefined, false)}` : '',
        option.description || '',
      ].filter(Boolean).join(' · '),
      icon: option.value === 'credit' ? KACreditIcon : QRISIcon,
      disabled: Boolean(option.disabled),
    })));
</script>

<ChoiceList
  id={idPrefix}
  name={idPrefix}
  variant="card"
  {label}
  {required}
  {disabled}
  error={invalid ? label : undefined}
  options={paymentOptions}
  bind:value
  bind:values={() => value ? [value] : [], (next) => { value = next[0] ?? ''; }}
  onchange={(event) => onValueChange?.((event.target as HTMLInputElement).value)}
>
  {#snippet checkIcon({ selected })}
    {#if selected}<Icon type={CircleCheck} />{/if}
  {/snippet}
</ChoiceList>
