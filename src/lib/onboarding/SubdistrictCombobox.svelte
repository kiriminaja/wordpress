<script lang="ts">
  import { tick } from 'svelte';
  import * as Command from '$lib/components/ui/command';
  import { Popover } from '@yan-ad/woopify';
  import { Button } from '$lib/components/ui/button';
  import { IconCheck, IconChevronDown, IconLoader2 } from '@tabler/icons-svelte';

  type Area = { id: string | number; text?: string; label?: string };

  let {
    value,
    areas,
    loading,
    placeholder,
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
    loadingText: string;
    noResultsText: string;
    typeMoreText: string;
    onSearch: (query: string) => void;
    onSelect: (area: Area) => void;
  } = $props();

  const id = $props.id();
  const triggerId = `${id}-trigger`;
  const popoverId = `${id}-popover`;
  let open = $state(false);
  let query = $state('');
  const displayValue = $derived(value || placeholder);

  function closeAndFocusTrigger(): void {
    open = false;
    void tick().then(() => document.getElementById(triggerId)?.focus());
  }

  function handleSelect(area: Area): void {
    onSelect(area);
    query = String(area.text ?? area.label ?? '');
    closeAndFocusTrigger();
  }
</script>

<Button
  id={triggerId}
  commandFor={popoverId}
  command="--toggle"
  variant="secondary"
  accessibilityLabel={placeholder}
  inlineSize="fill"
>
  <span class="min-w-0 truncate {value ? 'text-foreground' : 'text-muted-foreground'}">
    {displayValue}
  </span>
  <IconChevronDown class="size-4 shrink-0 opacity-50" />
</Button>
<Popover id={popoverId} anchor={triggerId} bind:open align="start">
  <Command.Root shouldFilter={false}>
    <Command.Input
      value={query}
      {placeholder}
      oninput={(event: Event) => {
        query = (event.currentTarget as HTMLInputElement).value;
        onSearch(query);
      }}
    />
    <Command.List class="max-h-56">
      {#if loading}
        <div class="flex items-center gap-2 px-3 py-6 text-sm text-muted-foreground">
          <IconLoader2 class="size-4 animate-spin" />
          {loadingText}
        </div>
      {:else if query.trim().length < 3}
        <Command.Empty>{typeMoreText}</Command.Empty>
      {:else if areas.length === 0}
        <Command.Empty>{noResultsText}</Command.Empty>
      {:else}
        <Command.Group>
          {#each areas as area (area.id)}
            {@const label = String(area.text ?? area.label ?? '')}
            <Command.Item value={String(area.id)} onSelect={() => handleSelect(area)}>
              <IconCheck class="size-4 {value === label ? 'opacity-100' : 'opacity-0'}" />
              <span class="min-w-0 truncate">{label}</span>
            </Command.Item>
          {/each}
        </Command.Group>
      {/if}
    </Command.List>
  </Command.Root>
</Popover>
