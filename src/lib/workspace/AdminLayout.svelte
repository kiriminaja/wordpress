<script lang="ts">
  import { flushSync, tick, untrack } from 'svelte';
  import { AppRoot, Button as HeaderButton } from '@yan-ad/woopify';
  import type { ToolbarConfig } from '$lib/ui/toolbar';
  import type { LayoutNavigation, LayoutPage, LayoutPageInstance } from './types';
  import OnboardingDialog from '$lib/onboarding/OnboardingDialog.svelte';

  let { initialPage, onNavigate }: {
    initialPage: LayoutPage;
    onNavigate?: (url: URL) => Promise<void>;
  } = $props();
  let page = $state.raw<LayoutPage>(untrack(() => initialPage));
  let pageInstance: LayoutPageInstance | Record<string, unknown> | undefined = $state();
  let outlet = $state.raw<LayoutPage | null>(untrack(() => page));
  let replacementSequence = 0;
  let onboarding = $state(untrack(() => initialPage.toolbar.onboarding));

  /** Replace only route content, leaving AppRoot and its context mounted. */
  export async function updatePage(next: LayoutPage): Promise<void> {
    const sequence = ++replacementSequence;
    // Dispose the old Page and its header registration before mounting its replacement.
    flushSync(() => { outlet = null; });
    await tick();
    if (sequence !== replacementSequence) return;
    page = next;
    if (!onboarding && next.toolbar.onboarding) onboarding = next.toolbar.onboarding;
    outlet = next;
    await tick();
  }

  export function canUpdateBootstrap(): boolean {
    return typeof pageInstance?.updateBootstrap === 'function';
  }

  /** List refreshes retain the child's local state and the current route key. */
  export async function updateBootstrap(next: unknown): Promise<void> {
    if (next && typeof next === 'object' && 'toolbar' in next && next.toolbar) {
      page = { ...page, toolbar: next.toolbar as ToolbarConfig };
      if (!onboarding && page.toolbar.onboarding) onboarding = page.toolbar.onboarding;
    }
    if (typeof pageInstance?.updateBootstrap === 'function') await pageInstance.updateBootstrap(next);
    await tick();
  }

  export async function guardNavigation(navigate: LayoutNavigation): Promise<boolean> {
    if (typeof pageInstance?.guardNavigation === 'function') {
      return pageInstance.guardNavigation(navigate);
    }
    await navigate();
    return true;
  }
</script>

{#snippet headerMenu()}
  {#each page.toolbar.menu?.items ?? [] as item}
    <HeaderButton variant="tertiary" href={item.href} target="_blank">
      {item.label}
    </HeaderButton>
  {/each}
{/snippet}

<AppRoot
  title={page.toolbar.title}
  titleHref={page.toolbar.rootUrl}
  logo={page.toolbar.logoUrl}
  breadcrumbs={page.toolbar.title !== page.toolbar.rootLabel
    ? [{ label: page.toolbar.rootLabel, href: page.toolbar.rootUrl }]
    : []}
  moreActions={page.toolbar.menu?.items.length ? headerMenu : undefined}
  moreActionsLabel={page.toolbar.menu?.label}
  navigationPages={['kiriminaja-home', 'kiriminaja-transaction', 'kiriminaja-transaction-detail', 'kiriminaja-request-pickup', 'kiriminaja-request-pickup-detail', 'kiriminaja-setting']}
  onnavigate={onNavigate ? (_page, url) => onNavigate(url) : undefined}
>
  {#snippet actions()}
    {#if page.toolbar.update}
      {#await import('$lib/ui/PluginUpdateDialog.svelte') then dialog}
        <dialog.default update={page.toolbar.update} />
      {/await}
    {/if}
  {/snippet}

  {#if onboarding}
    <OnboardingDialog bootstrap={onboarding} narrow={page.key.startsWith('settings')} visible={!page.key.startsWith('settings:account:')} />
  {/if}

  {#each outlet ? [outlet] : [] as route (route.key)}
    {@const PageComponent = route.component}
    <PageComponent bind:this={pageInstance} {...route.props} />
  {/each}

  {#if page.toolbar.announcement}
    {#await import('$lib/ui/RevampAnnouncementDialog.svelte') then dialog}
      <dialog.default announcement={page.toolbar.announcement} />
    {/await}
  {/if}
</AppRoot>
