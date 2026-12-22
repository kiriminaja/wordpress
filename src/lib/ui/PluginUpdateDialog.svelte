<script lang="ts">
  import { ExternalLink as WoopifyExternalLink } from '@lucide/svelte';
  import { Badge, Button, Modal } from '@yan-ad/woopify';
  import { Package } from '@lucide/svelte';
  import type { ToolbarUpdate } from './toolbar';

  let {
    update,
  }: {
    update: ToolbarUpdate;
  } = $props();

  const id = $props.id();
  const modalId = `${id}-plugin-update`;
  let open = $state(false);
  const changelogId = `${id}-changelog`;
</script>

<Button
  type="button"
  variant="tertiary"
  icon={Package}
  accessibilityLabel={update.label}
  commandFor={modalId}
  command="--show"
>
  <Badge tone="warning">{update.label}</Badge>
</Button>

<Modal id={modalId} bind:open heading={update.title} size="base">
  <p>{update.description}</p>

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

  {#snippet secondaryActions()}
    <Button href={update.dismissUrl} variant="secondary">
      {update.dismissLabel}
    </Button>
  {/snippet}
  {#snippet primaryAction()}
    <Button
      href={update.primaryUrl}
      target={update.primaryExternal ? '_blank' : undefined}
      variant="primary"
      icon={update.primaryExternal ? WoopifyExternalLink : undefined}
    >
      {update.primaryLabel}
    </Button>
  {/snippet}
</Modal>
