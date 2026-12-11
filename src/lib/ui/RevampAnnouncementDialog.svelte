<script lang="ts">
    import { Button, Modal } from "@yan-ad/woopify";
    import { onMount } from 'svelte';
    import { hasSeenAnnouncement, markAnnouncementSeen } from './announcement-preference';
    import type { ToolbarAnnouncement } from "./toolbar";

    let {
        announcement,
    }: {
        announcement: ToolbarAnnouncement;
    } = $props();

    let open = $state(false);
    let imageFailed = $state(false);

    onMount(() => {
        open = !hasSeenAnnouncement(announcement.version);
    });

    function dismiss(): void {
        open = false;
        markAnnouncementSeen(announcement.version);
    }
</script>

<Modal
    bind:open
    heading={announcement.title}
    size="small"
    onclose={dismiss}
>
    <div class="flex min-w-0 flex-col gap-4 pb-2">
        {#if !imageFailed}
            <img
                class="block aspect-[40/21] h-auto w-full max-w-full shrink-0 rounded-2xl object-contain"
                width="800"
                height="420"
                src={announcement.imageUrl}
                alt=""
                aria-hidden="true"
                onerror={() => { imageFailed = true; }}
            />
        {/if}

        <p class="m-0 text-center text-sm leading-relaxed text-pretty">
            {announcement.description}
        </p>
    </div>

    {#snippet primaryAction()}
        <Button
            href={announcement.feedbackUrl}
            target="_blank"
            onclick={dismiss}
            variant="primary"
        >
            {announcement.feedbackLabel}
        </Button>
    {/snippet}
    {#snippet secondaryActions()}
        <Button type="button" variant="tertiary" onclick={dismiss}>
            {announcement.continueLabel}
        </Button>
    {/snippet}
</Modal>
