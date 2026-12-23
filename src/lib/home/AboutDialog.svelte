<script lang="ts">
  import { untrack } from 'svelte';
  import { Badge, Button, Modal } from '@yan-ad/woopify';
  import { aboutCategory } from './about-category';
  import type { HomeAnnouncement, HomeAnnouncementPage } from './types';

  let {
    item,
    feed,
    i18n,
    fetchPage,
    onClose,
  }: {
    item: HomeAnnouncement | null;
    feed: HomeAnnouncementPage;
    i18n: Record<string, string>;
    fetchPage: (page: number) => Promise<HomeAnnouncementPage>;
    onClose: () => void;
  } = $props();

  let open = $state(true);
  let items = $state.raw(untrack(() => (item ? [item] : feed.items)));
  let page = $state(untrack(() => feed.page));
  let loading = $state(false);
  let failed = $state(false);
  const hasMore = $derived(!item && page < feed.totalPages);

  async function loadMore(): Promise<void> {
    loading = true;
    failed = false;
    try {
      const next = await fetchPage(page + 1);
      // A new announcement shifts the pages, which would repeat an entry.
      const known = new Set(items.map((entry) => entry.id));
      items = [...items, ...next.items.filter((entry) => !known.has(entry.id))];
      page = next.page;
    } catch {
      failed = true;
    } finally {
      loading = false;
    }
  }
</script>

<Modal bind:open heading={i18n.about} onclose={onClose}>
  <div class="flex flex-col divide-y divide-border">
    {#each items as entry (entry.id)}
      {@const meta = aboutCategory(entry.category, i18n)}
      <article class="flex flex-col gap-2 py-4 first:pt-0">
        <div class="flex items-center justify-between gap-2">
          {#if meta}<Badge icon={meta.icon}>{meta.label}</Badge>{:else}<span></span>{/if}
          <span class="text-muted-foreground">{entry.date}</span>
        </div>
        {#if entry.image}
          <img src={entry.image} alt="" class="aspect-video w-full rounded-lg object-cover" loading="lazy" />
        {/if}
        <h3 class="m-0 text-base font-bold">{entry.title}</h3>
        <!-- Sanitized by HomeAboutService with wp_kses_post. -->
        <div class="wrap-break-word [&_a]:underline [&_img]:max-w-full [&_ol]:list-decimal [&_ol]:pl-5 [&_p]:my-2 [&_ul]:list-disc [&_ul]:pl-5">
          {@html entry.description}
        </div>
        {#if entry.link}
          <div>
            <Button variant="secondary" href={entry.link} target="_blank">{i18n.seeReference}</Button>
          </div>
        {/if}
      </article>
    {/each}
    {#if failed}<p class="m-0 py-2" role="alert">{i18n.contentError}</p>{/if}
    {#if hasMore}
      <div class="flex justify-center pt-4">
        <Button variant="secondary" {loading} onclick={() => void loadMore()}>{i18n.loadMore}</Button>
      </div>
    {/if}
  </div>
</Modal>
