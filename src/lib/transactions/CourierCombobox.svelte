<script lang="ts">
  import { Combobox } from '@yan-ad/woopify';

  let {
    value,
    options,
    placeholder,
    disabled = false,
    onChange,
  }: {
    value: string;
    options: Array<{ value: string; label: string; disabled?: boolean }>;
    placeholder: string;
    disabled?: boolean;
    onChange: (value: string) => void;
  } = $props();
</script>

<Combobox
  bind:value
  {options}
  {placeholder}
  {disabled}
  accessibilityLabel={placeholder}
  emptyMessage="No courier found."
  onchange={() => onChange(value)}
/>
