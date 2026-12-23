<script lang="ts">
  import { onMount } from 'svelte';
  import { Info } from '@lucide/svelte';
  import { Badge, Button, Section, Spinner } from '@yan-ad/woopify';
  import { aboutCategory } from './about-category';
  import { homeAjax } from './ajax';
  import type { HomeAnnouncement, HomeAnnouncementPage, HomeBootstrap } from './types';

  const loadDialog = () => import('./AboutDialog.svelte');

  let { bootstrap }: { bootstrap: HomeBootstrap } = $props();
  const i18n = $derived(bootstrap.i18n);
  const request = new AbortController();
  let feed = $state.raw<HomeAnnouncementPage | null>(null);
  let loading = $state(true);
  /** The dialog shows one announcement, or the whole feed when `item` is null. */
  let dialog = $state.raw<{ item: HomeAnnouncement | null } | null>(null);
  const latest = $derived(feed?.items[0]);
  const meta = $derived(latest ? aboutCategory(latest.category, i18n) : null);

  const fetchPage = (page: number) =>
    homeAjax<HomeAnnouncementPage>(
      bootstrap.ajax.url,
      'kiriof_home_about',
      { nonce: bootstrap.ajax.nonce, page: String(page) },
      request.signal,
    );

  async function load(): Promise<void> {
    loading = true;
    try {
      feed = await fetchPage(1);
    } catch {
      feed = null;
    } finally {
      loading = false;
    }
  }

  onMount(() => {
    void load();
    return () => request.abort();
  });
</script>

<Section accessibilityLabel={i18n.about} padding="none">
  <div class="flex min-h-44 flex-1 overflow-hidden rounded-[inherit]">
    <div class="flex min-w-0 flex-1 flex-col gap-3 p-4">
      <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-2">
          <Info class="size-4 shrink-0" aria-hidden="true" />
          <span>{i18n.about}</span>
        </div>
        {#if feed?.items.length}
          <Button variant="tertiary" onclick={() => (dialog = { item: null })}>{i18n.seeMore}</Button>
        {/if}
      </div>
      {#if loading}
        <Spinner accessibilityLabel={i18n.loading} />
      {:else if feed === null}
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-muted-foreground">{i18n.contentError}</span>
          <Button variant="tertiary" onclick={() => void load()}>{i18n.retry}</Button>
        </div>
      {:else if latest}
        <button
          type="button"
          class="flex flex-1 cursor-pointer flex-col items-start justify-between gap-3 border-0 bg-transparent p-0 text-left"
          onclick={() => (dialog = { item: latest })}
        >
          <span class="line-clamp-3 text-lg leading-snug font-bold">{latest.title}</span>
          <Badge>{meta ? `${meta.label} | ${latest.date}` : latest.date}</Badge>
        </button>
      {:else}
        <span class="text-muted-foreground">{i18n.noContent}</span>
      {/if}
    </div>
    {#if latest?.image}
      <button
        type="button"
        class="relative hidden w-1/2 max-w-78 shrink-0 cursor-pointer border-0 bg-muted p-0 sm:block"
        aria-label={latest.title}
        onclick={() => (dialog = { item: latest })}
      >
        <!-- Out of flow, so the artwork never sets the height of the row. -->
        <img src={latest.image} alt="" class="absolute inset-0 size-full object-cover" />
      </button>
    {/if}
  </div>
</Section>

{#if dialog && feed}
  {#await loadDialog() then { default: AboutDialog }}
    <AboutDialog item={dialog.item} {feed} {i18n} {fetchPage} onClose={() => (dialog = null)} />
  {/await}
{/if}
