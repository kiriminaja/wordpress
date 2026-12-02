<script lang="ts">
  import { Combobox } from '@yan-ad/woopify';

  export type CourierOption = {
    courier?: string;
    service?: string;
    service_code: string;
    service_name: string;
    price?: string;
    raw_price?: number;
    disabled?: boolean;
  };

  let {
    value,
    options,
    disabled = false,
    placeholder,
    selectedLabel,
    onChange,
  }: {
    value: string;
    options: CourierOption[];
    disabled?: boolean;
    placeholder: string;
    selectedLabel: (option: CourierOption) => string;
    onChange: (value: string) => void;
  } = $props();

  const comboboxOptions = $derived(
    options.map((option) => ({
      value: `${option.service_code}|${option.service_name}`,
      label: `${selectedLabel(option)} — ${option.price ?? `Rp${new Intl.NumberFormat('id-ID').format(option.raw_price ?? 0)}`}`,
      disabled: option.disabled,
    })),
  );
</script>

<Combobox
  bind:value
  options={comboboxOptions}
  {placeholder}
  {disabled}
  accessibilityLabel={placeholder}
  emptyMessage="No courier option found."
  onchange={() => onChange(value)}
/>
