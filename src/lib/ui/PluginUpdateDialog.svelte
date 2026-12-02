<script lang="ts">
  import { ExternalLink as WoopifyExternalLink } from '@lucide/svelte';
  import { Badge, ButtonGroup, Button } from '@yan-ad/woopify';
  import { Package } from '@lucide/svelte';
  import * as Dialog from '$lib/components/ui/dialog';
  import type { ToolbarUpdate } from './toolbar';

  let {
    update,
  }: {
    update: ToolbarUpdate;
  } = $props();

  const id = $props.id();
  const changelogId = `${id}-changelog`;
</script>

<Dialog.Root>
  <Dialog.Trigger
    class="cursor-pointer appearance-none border-0 bg-transparent p-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
    aria-label={update.label}
  >
    <Badge tone="warning" icon={Package}>{update.label}</Badge>
  </Dialog.Trigger>

  <Dialog.Content class="kiriof-shadcn kiriof-plugin-update-dialog" closeLabel={update.closeLabel}>
    <Dialog.Header class="pr-6">
      <Dialog.Title>{update.title}</Dialog.Title>
      <Dialog.Description>{update.description}</Dialog.Description>
    </Dialog.Header>

    <section class="grid min-h-0 gap-2" aria-labelledby={changelogId}>
      <h3 id={changelogId} class="text-sm font-medium">
        {update.changelogLabel}
      </h3>
      <!-- svelte-ignore a11y_no_noninteractive_tabindex (Keyboard users must be able to scroll long release notes.) -->
      <div
        role="region"
        aria-labelledby={changelogId}
        tabindex="0"
        class="max-h-64 overflow-y-auto whitespace-pre-line break-words rounded-md border bg-muted/30 p-3 text-sm leading-relaxed focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
      >
        {update.changelog || update.changelogUnavailable}
      </div>
    </section>

    <Dialog.Footer>
      <ButtonGroup>
        <Button href={update.dismissUrl} variant="secondary">
          {update.dismissLabel}
        </Button>
        <Button
          href={update.primaryUrl}
          target={update.primaryExternal ? '_blank' : undefined}
          variant="primary"
          icon={update.primaryExternal ? WoopifyExternalLink : undefined}
        >
          {update.primaryLabel}

        </Button>
      </ButtonGroup>
    </Dialog.Footer>
  </Dialog.Content>
</Dialog.Root>
