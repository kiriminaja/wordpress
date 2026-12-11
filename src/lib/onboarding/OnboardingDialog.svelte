<script lang="ts">
  import { Banner, Button, Modal } from '@yan-ad/woopify';
  import { untrack, type Snippet } from 'svelte';
  import type { OnboardingBootstrap } from './types';

  let { bootstrap, narrow = false, visible = true }: { bootstrap: OnboardingBootstrap; narrow?: boolean; visible?: boolean } = $props();
  // Keep drafts and saved progress through workspace route changes.
  const initial = untrack(() => bootstrap);
  let steps = $state(initial.steps);
  let open = $state(false);
  let actions = $state<Snippet>();
  let started = $state(false);
  let wizard = $state<ReturnType<typeof loadWizard>>();
  const loadWizard = () => import('./OnboardingApp.svelte');
  const completed = $derived(steps.filter((step) => step.done).length);
  const label = $derived((initial.i18n.setupLabel || 'Complete setup (%1$d/%2$d)')
    .replace('%1$d', String(completed)).replace('%2$d', String(steps.length)));

  function show(): void {
    if (!started) { wizard = loadWizard(); started = true; }
    open = true;
  }
</script>

{#if visible && completed < steps.length}
  <div class={`box-border w-full min-w-0 py-4 ${narrow ? 'mx-auto max-w-[966px]' : ''}`}>
    <Banner tone="info" heading={initial.i18n.welcomeTitle || 'Welcome to KiriminAja'}>
      {initial.i18n.welcomeDescription || 'Complete your store setup to start shipping with KiriminAja.'}
      {#snippet secondaryActions()}
        <Button onclick={show}>{label}</Button>
      {/snippet}
    </Banner>
  </div>
{/if}

{#if started}
  <Modal bind:open heading={initial.i18n.dialogTitle || 'KiriminAja setup'} size="large">
    {#await wizard}
      <p role="status">{initial.couriers.i18n.loading}</p>
    {:then component}
      {#if component}
        <component.default embedded bind:actions bootstrap={initial} active={open} onprogress={(next) => { steps = next; }} onfinish={() => { open = false; window.dispatchEvent(new Event('kiriof:workspace-refresh')); }} />
      {/if}
    {:catch}
      <Banner tone="critical" heading={initial.i18n.networkError}>
        <Button onclick={() => { wizard = loadWizard(); }}>{initial.couriers.i18n.retry || 'Retry'}</Button>
      </Banner>
    {/await}
    {#snippet primaryAction()}
      {@render actions?.()}
    {/snippet}
  </Modal>
{/if}
