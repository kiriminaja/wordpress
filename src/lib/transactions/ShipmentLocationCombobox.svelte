<script lang="ts">
  import { tick } from 'svelte';
  import { IconCheck, IconChevronDown, IconMapPin } from '@tabler/icons-svelte';
  import { Button } from '$lib/components/ui/button';
  import * as Command from '$lib/components/ui/command';
  import { Popover } from '@yan-ad/woopify';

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

  const id = $props.id();
  const triggerId = `${id}-trigger`;
  const popoverId = `${id}-popover`;
  let open = $state(false);
  let query = $state('');
  const selected = $derived(
    locations.find((location) => String(location.id) === value) ?? currentLocation,
  );
  const options = $derived(locations.filter((location) => location.id !== currentLocationId));
  const filtered = $derived(
    options.filter((location) =>
      `${location.name} ${location.address}`.toLowerCase().includes(query.trim().toLowerCase()),
    ),
  );

  function select(id: string): void {
    onChange(id);
    open = false;
    void tick().then(() => document.getElementById(triggerId)?.focus());
  }
</script>

<Button
  id={triggerId}
  commandFor={popoverId}
  command="--toggle"
  variant="secondary"
  {disabled}
  accessibilityLabel={placeholder}
  inlineSize="fill"
>
  <span class="flex min-w-0 items-center gap-2">
    <IconMapPin class="size-4 shrink-0 text-muted-foreground" />
    <span class="grid min-w-0 gap-0.5 text-left">
      <strong class="truncate text-sm font-medium">
        {selected?.name ?? placeholder}
      </strong>{#if selected?.address}<small class="truncate text-xs text-muted-foreground">
          {selected.address}
        </small>{/if}
    </span>
  </span>
  <IconChevronDown class="size-4 shrink-0 text-muted-foreground" />
</Button>
<Popover id={popoverId} anchor={triggerId} bind:open align="start">
  <Command.Root shouldFilter={false}>
    <Command.Input bind:value={query} {placeholder} />
    <Command.List class="max-h-64">
      {#if filtered.length === 0}
        <Command.Empty>No alternate shipment location found.</Command.Empty>
      {:else}
        <Command.Group>
          {#each filtered as location (location.id)}
            <Command.Item value={String(location.id)} onSelect={() => select(String(location.id))}>
              <IconCheck
                class="size-4 {value === String(location.id) ? 'opacity-100' : 'opacity-0'}"
              />
              <span class="grid min-w-0 gap-0.5">
                <strong class="truncate text-sm">{location.name}</strong><small
                  class="truncate text-xs text-muted-foreground"
                >
                  {location.address}
                </small>
              </span>
            </Command.Item>
          {/each}
        </Command.Group>
      {/if}
    </Command.List>
  </Command.Root>
</Popover>
