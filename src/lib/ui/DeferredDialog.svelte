<script lang="ts" generics="T">
  import { Modal, Button } from '@yan-ad/woopify';
  import { onDestroy, untrack, type Snippet } from 'svelte';

  let { active, load, i18n, onClose, children }: {
    active: boolean;
    load: () => Promise<T>;
    i18n: Record<string, string>;
    onClose: () => void;
    children: Snippet<[T]>;
  } = $props();
  let loaded = $state.raw<T | undefined>();
  let failed = $state(false);
  let handoff = $state(false);
  let ready: T | undefined;

  function finishHandoff(): void {
    if (disposed || ready === undefined) return;
    loaded = ready;
    ready = undefined;
    handoff = false;
  }
  let pending = false;
  let generation = 0;
  let disposed = false;

  async function request(): Promise<void> {
    if (pending || disposed || loaded !== undefined) return;
    const current = ++generation;
    pending = true;
    failed = false;
    try {
      const result = await untrack(load);
      if (!disposed && current === generation) {
        if (active) {
          ready = result;
          handoff = true;
        } else loaded = result;
      }
    } catch {
      if (!disposed && current === generation) failed = true;
    } finally {
      if (current === generation) pending = false;
    }
  }

  $effect(() => {
    if (active) untrack(() => { void request(); });
  });
  onDestroy(() => { disposed = true; generation++; });
</script>

{#if loaded !== undefined}
  {@render children(loaded)}
{:else if active}
  <Modal
    bind:open={() => active && !handoff, (next) => { if (!next && !handoff && loaded === undefined && !disposed) onClose(); }}
    onafterhide={finishHandoff}
    heading={failed ? (i18n.actionError || 'Unable to load the workspace.') : (i18n.loading || 'Loading…')}
    size="small"
  >
    {#snippet secondaryActions()}
      <Button variant="secondary" onclick={onClose}>{i18n.close || 'Close'}</Button>
    {/snippet}
    {#snippet primaryAction()}
      <Button variant="primary" onclick={request} disabled={!failed}>{failed ? (i18n.retry || 'Retry') : (i18n.loading || 'Loading…')}</Button>
    {/snippet}
  </Modal>
{/if}
