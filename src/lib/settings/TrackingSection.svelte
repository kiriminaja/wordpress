<script lang="ts">
    import { Page, Section, Icon } from "@yan-ad/woopify";
    import {
        BookOpen,
        FileText,
        ExternalLink as WoopifyExternalLink,
    } from "@lucide/svelte";
    import { IconFileDescription } from "@tabler/icons-svelte";
    import { Button, ButtonGroup } from "@yan-ad/woopify";
    import type { TrackingBootstrap } from "./types";

    let { bootstrap }: { bootstrap: TrackingBootstrap } = $props();
</script>

<Page heading={bootstrap.toolbar.title} inlineSize="small">
    <div class="kiriof-technical">
        <Section heading={bootstrap.i18n.guideTitle}>
            {#snippet graphic()}<Icon type={BookOpen} />{/snippet}
            <ol class="kiriof-guide-list">
                {#each bootstrap.i18n.guideSteps as step}<li>{step}</li>{/each}
            </ol>
            <code class="kiriof-shortcode">
                [kiriminaja-tracking-front-page]
            </code>
        </Section>

        <Section heading={bootstrap.i18n.pagesTitle}>
            {#snippet graphic()}<Icon type={FileText} />{/snippet}
            {#if bootstrap.pages.length === 0}
                <div class="kiriof-empty-state">
                    <IconFileDescription
                        size={34}
                        stroke={1.5}
                        aria-hidden="true"
                    />
                    <strong>{bootstrap.i18n.emptyTitle}</strong>
                    <span>{bootstrap.i18n.emptyDescription}</span>
                </div>
            {:else}
                <div class="kiriof-tracking-pages">
                    {#each bootstrap.pages as page}
                        <article>
                            <div>
                                <strong>{page.title}</strong><span>
                                    {page.url}
                                </span>
                            </div>
                            <ButtonGroup gap="base">
                                <Button
                                    href={page.url}
                                    target="_blank"
                                    variant="primary"
                                    icon={WoopifyExternalLink}
                                >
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
