<script lang="ts">
  import { ExternalLink as WoopifyExternalLink } from '@lucide/svelte';
  import { EllipsisVertical as WoopifyDotsVertical } from '@lucide/svelte';
  import { Button, Popover } from '@yan-ad/woopify';
  
  import type { ToolbarMenu } from './toolbar';

  let { menu }: { menu: ToolbarMenu } = $props();
  const id = $props.id();
  const triggerId = `${id}-trigger`;
  const popoverId = `${id}-popover`;
</script>

<Button id={triggerId} variant="tertiary" commandFor={popoverId} command="--toggle" accessibilityLabel={menu.label} icon={WoopifyDotsVertical} />
<Popover id={popoverId} anchor={triggerId} align="end" accessibilityLabel={menu.label}>
  {#each menu.items as item}
    <Button href={item.href} target="_blank" variant="tertiary" icon={WoopifyExternalLink}>
      {item.label}
    </Button>
  {/each}
</Popover>
