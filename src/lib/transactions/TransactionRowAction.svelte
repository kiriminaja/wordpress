<script lang="ts">
  import { Button, Tooltip, type ButtonProps } from '@yan-ad/woopify';

  let { label, children, ...buttonProps }: ButtonProps & { label: string } = $props();
</script>

<Tooltip content={label}>
  {#snippet trigger()}
    <Button {...buttonProps} accessibilityLabel={label}>
      {@render children?.()}
    </Button>
  {/snippet}
</Tooltip>
