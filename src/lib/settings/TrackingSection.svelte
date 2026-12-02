<script lang="ts">
  import { AppRoot, Page, Section, Icon, Button as HeaderButton } from '@yan-ad/woopify';
  import { BookOpen, FileText, ExternalLink as WoopifyExternalLink } from '@lucide/svelte';
  import { IconFileDescription } from '@tabler/icons-svelte';
  import { Button, ButtonGroup } from '@yan-ad/woopify';
  import type { TrackingBootstrap } from './types';

  let { bootstrap }: { bootstrap: TrackingBootstrap } = $props();
</script>

  {#snippet headerMenu()}
    {#each bootstrap.toolbar.menu?.items ?? [] as item}
      <HeaderButton variant="tertiary" href={item.href} target="_blank">{item.label}</HeaderButton>
    {/each}
  {/snippet}

<AppRoot
  title={bootstrap.toolbar.title}
  titleHref={bootstrap.toolbar.rootUrl}
  logo={bootstrap.toolbar.logoUrl}
  breadcrumbs={bootstrap.toolbar.title !== bootstrap.toolbar.rootLabel ? [{ label: bootstrap.toolbar.rootLabel, href: bootstrap.toolbar.rootUrl }] : []}
  moreActions={bootstrap.toolbar.menu?.items.length ? headerMenu : undefined}
  moreActionsLabel={bootstrap.toolbar.menu?.label}
>
  {#snippet actions()}
    {#if bootstrap.toolbar.update}{#await import('$lib/ui/PluginUpdateDialog.svelte') then dialog}<dialog.default update={bootstrap.toolbar.update} />{/await}{/if}
  {/snippet}
  <Page heading={bootstrap.toolbar.title}>
<div class="kiriof-technical kiriof-settings-content">
  <Section heading={bootstrap.i18n.guideTitle}>
    {#snippet graphic()}<Icon type={BookOpen} />{/snippet}
    <ol class="kiriof-guide-list">
      {#each bootstrap.i18n.guideSteps as step}<li>{step}</li>{/each}
    </ol>
    <code class="kiriof-shortcode">[kiriminaja-tracking-front-page]</code>
  </Section>

  <Section heading={bootstrap.i18n.pagesTitle}>
    {#snippet graphic()}<Icon type={FileText} />{/snippet}
    {#if bootstrap.pages.length === 0}
      <div class="kiriof-empty-state">
        <IconFileDescription size={34} stroke={1.5} aria-hidden="true" />
        <strong>{bootstrap.i18n.emptyTitle}</strong>
        <span>{bootstrap.i18n.emptyDescription}</span>
      </div>
    {:else}
      <div class="kiriof-tracking-pages">
        {#each bootstrap.pages as page}
          <article>
            <div><strong>{page.title}</strong><span>{page.url}</span></div>
            <ButtonGroup gap="base">
              <Button href={page.url} target="_blank" variant="primary" icon={WoopifyExternalLink}>
                {bootstrap.i18n.view}
              </Button>
              <Button href={page.editUrl} variant="primary">
                {bootstrap.i18n.edit}
              </Button>
            </ButtonGroup>
          </article>
        {/each}
      </div>
    {/if}
  </Section>
</div>
  </Page>
  {#if bootstrap.toolbar.announcement}{#await import('$lib/ui/RevampAnnouncementDialog.svelte') then dialog}<dialog.default announcement={bootstrap.toolbar.announcement} />{/await}{/if}
</AppRoot>
