<script lang="ts">
  import { ExternalLink as WoopifyExternalLink } from '@lucide/svelte';
  import { IconFileDescription } from '@tabler/icons-svelte';
  import { Button, ButtonGroup } from '@yan-ad/woopify';
  import type { TrackingBootstrap } from './types';
  import Toolbar from '$lib/ui/Toolbar.svelte';
  import { navigateSettings } from './navigation';

  let { bootstrap }: { bootstrap: TrackingBootstrap } = $props();
</script>

<Toolbar toolbar={bootstrap.toolbar} onNavigate={navigateSettings} />
<div class="kiriof-technical kiriof-settings-content">
  <section class="kiriof-section-card">
    <h2>{bootstrap.i18n.guideTitle}</h2>
    <ol class="kiriof-guide-list">
      {#each bootstrap.i18n.guideSteps as step}<li>{step}</li>{/each}
    </ol>
    <code class="kiriof-shortcode">[kiriminaja-tracking-front-page]</code>
  </section>

  <section class="kiriof-section-card">
    <h2>{bootstrap.i18n.pagesTitle}</h2>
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
  </section>
</div>
