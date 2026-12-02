<script lang="ts">
  import { ButtonGroup } from '@yan-ad/woopify';
  import { Button } from '$lib/components/ui/button';
  import type { ButtonProps } from '@yan-ad/woopify';
  import * as Dialog from '$lib/components/ui/dialog';

  let {
    open = $bindable(false),
    title,
    description,
    primaryLabel,
    primaryVariant = 'primary',
    primaryTone = 'auto',
    primaryDisabled = false,
    primaryLoading = false,
    secondaryLabel,
    secondaryDisabled = false,
    class: className = '',
    children,
    onPrimary,
    onSecondary,
    onOpenChange,
  }: {
    open?: boolean;
    title: string;
    description?: string;
    primaryLabel: string;
    primaryVariant?: ButtonProps['variant'];
    primaryTone?: ButtonProps['tone'];
    primaryDisabled?: boolean;
    primaryLoading?: boolean;
    secondaryLabel?: string;
    secondaryDisabled?: boolean;
    class?: string;
    children?: import('svelte').Snippet;
    onPrimary: () => void | Promise<void>;
    onSecondary?: () => void;
    onOpenChange?: (open: boolean) => void;
  } = $props();

  function close(): void {
    if (secondaryDisabled) return;
    onOpenChange?.(false);
    open = false;
  }

  function secondary(): void {
    if (secondaryDisabled) return;
    if (onSecondary) onSecondary();
    else close();
  }
</script>

<Dialog.Root
  {open}
  onOpenChange={(nextOpen) => {
    if (!nextOpen) close();
    else onOpenChange?.(nextOpen);
  }}
>
  <Dialog.Content class={`kiriof-shadcn kiriof-dialog ${className}`}>
    <Dialog.Header>
      <Dialog.Title>{title}</Dialog.Title>
      {#if description}<Dialog.Description>
          {description}
        </Dialog.Description>{/if}
    </Dialog.Header>

    {#if children}<div class="grid gap-3">{@render children()}</div>{/if}

    <Dialog.Footer>
      <ButtonGroup>
        {#snippet secondaryActions()}
          {#if secondaryLabel}
            <Button variant="tertiary" onclick={secondary} disabled={secondaryDisabled}>
              {secondaryLabel}
            </Button>
          {/if}
        {/snippet}
        {#snippet primaryAction()}
          <Button
            tone={primaryTone}
            variant={primaryVariant}
            onclick={() => void onPrimary()}
            disabled={primaryDisabled}
            loading={primaryLoading}
          >
            {primaryLabel}
          </Button>
        {/snippet}
      </ButtonGroup>
    </Dialog.Footer>
  </Dialog.Content>
</Dialog.Root>
