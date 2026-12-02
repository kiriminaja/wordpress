<script lang="ts">
  import { Button, Tooltip } from '@yan-ad/woopify';
  import type { Snippet } from 'svelte';

  let {
    label,
    disabled = false,
    focusable = false,
    children,
  }: {
    label: string;
    disabled?: boolean;
    side?: 'top' | 'right' | 'bottom' | 'left';
    focusable?: boolean;
    children: Snippet;
  } = $props();
</script>

{#if disabled || !label}
  {@render children()}
{:else}
  <Tooltip content={label}>
    {#snippet trigger()}
      {#if focusable}
        <Button variant="tertiary" accessibilityLabel={label}>{@render children()}</Button>
      {:else}
        {@render children()}
      {/if}
    {/snippet}
  </Tooltip>
{/if}
