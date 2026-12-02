<script lang="ts">
  import { Button, type ButtonProps } from '@yan-ad/woopify';
  let { children, variant = 'tertiary', ...restProps }: ButtonProps = $props();
</script>

<Button {variant} {...restProps}>{@render children?.()}</Button>
