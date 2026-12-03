<script lang="ts">
  import { Combobox } from '@yan-ad/woopify';

  type Location = { id: number; name: string; address: string };

  let {
    value,
    locations,
    currentLocationId,
    currentLocation,
    disabled = false,
    placeholder,
    onChange,
  }: {
    value: string;
    locations: Location[];
    currentLocationId: number;
    currentLocation?: Location;
    disabled?: boolean;
    placeholder: string;
    onChange: (value: string) => void;
  } = $props();

  const comboboxOptions = $derived(
    (currentLocation && !locations.some((location) => location.id === currentLocation.id)
      ? [currentLocation, ...locations]
      : locations
    ).map((location) => ({
      value: String(location.id),
      label: [location.name, location.address].filter(Boolean).join(' — '),
      disabled: location.id === currentLocationId,
    })),
  );
</script>

<Combobox
  bind:value={() => value || (currentLocation ? String(currentLocation.id) : ''), onChange}
  options={comboboxOptions}
  {placeholder}
  {disabled}
  accessibilityLabel={placeholder}
  emptyMessage="No alternate shipment location found."
/>
