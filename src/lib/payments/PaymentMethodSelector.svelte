<script lang="ts">
  import { Choice, ChoiceList } from '@yan-ad/woopify';
  import { IconCreditCard, IconQrcode } from '@tabler/icons-svelte';
  import type { PaymentMethodOption } from './types';

  let { idPrefix, value = $bindable(''), options, label, balanceLabel, disabled = false, invalid = false, required = false, onValueChange }: {
    idPrefix: string; value?: string; options: PaymentMethodOption[]; label: string; balanceLabel: string;
    disabled?: boolean; invalid?: boolean; required?: boolean; onValueChange?: (value: string) => void;
  } = $props();
  function money(amount: number): string {
    return `Rp${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(amount)}`;
  }
  const orderedOptions = $derived([...options].sort((a, b) => (a.value === 'credit' ? 0 : 1) - (b.value === 'credit' ? 0 : 1)));

  // ChoiceList 0.1.7 does not forward required or radio aria-invalid to its inputs.
  function validation(node: HTMLDivElement, state: { required: boolean; invalid: boolean }) {
    function update(next: typeof state) {
      const group = node.querySelector('[role="radiogroup"]');
      group?.setAttribute('aria-required', String(next.required));
      if (next.invalid) group?.setAttribute('aria-invalid', 'true');
      else group?.removeAttribute('aria-invalid');
      for (const input of node.querySelectorAll<HTMLInputElement>('input[type="radio"]')) {
        input.required = next.required;
        if (next.invalid) input.setAttribute('aria-invalid', 'true');
        else input.removeAttribute('aria-invalid');
      }
    }
    $effect(() => {
      void orderedOptions;
      update(state);
    });
    return { update(next: typeof state) { state = next; update(next); } };
  }
</script>

{#snippet groupLabel()}
  {label}{#if required}<span aria-hidden="true"> *</span>{/if}
{/snippet}

<div use:validation={{ required, invalid }}>
  <ChoiceList
    id={idPrefix}
    bind:value
    bind:values={() => value ? [value] : [], (next) => { value = next[0] ?? ''; }}
    {disabled}
    {required}
    label={groupLabel}
    onchange={(event) => onValueChange?.((event.target as HTMLInputElement).value)}
  >
    {#each orderedOptions as option (option.value)}
      {#snippet optionLabel()}
        <span class="inline-flex items-center gap-2">
          <span aria-hidden="true">{#if option.value === 'credit'}<IconCreditCard />{:else}<IconQrcode />{/if}</span>
          {option.title}
        </span>
      {/snippet}
      {#snippet optionDetails()}
        {#if option.value === 'credit' && typeof option.balance === 'number' && Number.isFinite(option.balance) && option.balance >= 0}
          <p class="m-0">{balanceLabel} {money(option.balance)}</p>
        {/if}
        {#if option.description}<p class="m-0">{option.description}</p>{/if}
      {/snippet}
      <Choice
        id={`${idPrefix}-${option.value}`}
        value={option.value}
        disabled={Boolean(option.disabled)}
        label={optionLabel}
        details={option.description || (option.value === 'credit' && typeof option.balance === 'number' && Number.isFinite(option.balance) && option.balance >= 0) ? optionDetails : undefined}
      />
    {/each}
  </ChoiceList>
</div>
