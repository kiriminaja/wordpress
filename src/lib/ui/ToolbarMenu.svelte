<script lang="ts">
  import { Button, Popover } from '@yan-ad/woopify';
  import { IconDotsVertical, IconExternalLink } from '@tabler/icons-svelte';
  import type { ToolbarMenu } from './toolbar';

  let { menu }: { menu: ToolbarMenu } = $props();
  const id = $props.id();
  const triggerId = `${id}-trigger`;
  const popoverId = `${id}-popover`;
</script>

<Button id={triggerId} variant="tertiary" commandFor={popoverId} command="--toggle" accessibilityLabel={menu.label}>
  <IconDotsVertical size={18} aria-hidden="true" />
</Button>
<Popover id={popoverId} anchor={triggerId} align="end" accessibilityLabel={menu.label}>
  {#each menu.items as item}
    <Button href={item.href} target="_blank" variant="tertiary">
      {item.label}<IconExternalLink size={14} aria-hidden="true" />
    </Button>
  {/each}
</Popover>
