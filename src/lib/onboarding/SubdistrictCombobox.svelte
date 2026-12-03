<script lang="ts">
  import { untrack } from 'svelte';
  import { Combobox } from '@yan-ad/woopify';

  type Area = { id: string | number; text?: string; label?: string };

  let {
    value,
    areas,
    loading,
    placeholder,
    label,
    loadingText,
    noResultsText,
    typeMoreText,
    onSearch,
    onSelect,
  }: {
    value: string;
    areas: Area[];
    loading: boolean;
    placeholder: string;
    label?: string;
    loadingText: string;
    noResultsText: string;
    typeMoreText: string;
    onSearch: (query: string) => void;
    onSelect: (area: Area) => void;
  } = $props();

  let query = $state('');
  let selectedLabel = $state(untrack(() => value));
  let selectedArea = $state<Area>();

  // The parent also writes search text to value; only selections/external resets
  // should replace the committed label when the native input loses focus.
  $effect(() => {
    if (value !== query && value !== selectedLabel) {
      selectedLabel = value;
      selectedArea = undefined;
    }
  });

  const selectedValue = $derived(
    selectedArea ? String(selectedArea.id) : selectedLabel ? `label:${selectedLabel}` : '',
  );
  const options = $derived.by(() => {
    const results =
      !loading && query.trim().length >= 3
        ? areas.map((area) => ({
            value: String(area.id),
            label: String(area.text ?? area.label ?? ''),
          }))
        : [];
    // Retain the committed label while the parent replaces asynchronous results.
    if (selectedLabel && !results.some((option) => option.value === selectedValue)) {
      results.unshift({ value: selectedValue, label: selectedLabel });
    }
    return results.map((option) => ({
      ...option,
      disabled: !areas.some((area) => String(area.id) === option.value) || loading,
    }));
  });

  function select(nextValue: string): void {
    const area = areas.find((area) => String(area.id) === nextValue);
    if (!area || loading) return;
    selectedArea = area;
    selectedLabel = String(area.text ?? area.label ?? '');
    query = selectedLabel;
    onSelect(area);
  }
</script>

<Combobox
  {label}
  bind:value={() => selectedValue, select}
  {options}
  {placeholder}
  accessibilityLabel={label || placeholder}
  details={loading ? loadingText : undefined}
  emptyMessage={loading ? loadingText : query.trim().length < 3 ? typeMoreText : noResultsText}
  oninput={(event) => {
    query = (event.currentTarget as HTMLInputElement).value;
    onSearch(query);
  }}
/>
