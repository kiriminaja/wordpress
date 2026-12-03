<script lang="ts">
    import { Button, Modal } from "@yan-ad/woopify";
    import { postWordPressRawAction } from "$lib/wordpress/ajax";
    import type { ToolbarAnnouncement } from "./toolbar";

    let {
        announcement,
    }: {
        announcement: ToolbarAnnouncement;
    } = $props();

    let open = $state(true);
    let dismissing = $state(false);

    async function persistDismissal(): Promise<void> {
        try {
            await postWordPressRawAction(
                "kiriof_dismiss_revamp_announcement",
                {},
            );
        } catch {
            // The dialog can still close if WordPress cannot save the preference.
        }
    }

    async function dismiss(): Promise<void> {
        if (dismissing) return;
        dismissing = true;
        open = false;
        await persistDismissal();
    }
</script>

<Modal
    bind:open
    heading={announcement.title}
    size="small"
    onclose={() => void dismiss()}
>
    <div class="aspect-[16/8] overflow-hidden bg-muted">
        <img
            class="h-full w-full object-cover"
            src={announcement.imageUrl}
            alt=""
            aria-hidden="true"
            onerror={(event) => {
                (event.currentTarget as HTMLImageElement).style.display =
                    "none";
            }}
        />
    </div>

    <p class="mx-auto max-w-sm text-center">
        {announcement.description}
    </p>

    {#snippet primaryAction()}
        <Button
            href={announcement.feedbackUrl}
            target="_blank"
            onclick={() => void dismiss()}
            variant="primary"
        >
            {announcement.feedbackLabel}
        </Button>
    {/snippet}
    {#snippet secondaryActions()}
        <Button type="button" variant="tertiary" onclick={() => void dismiss()}>
            {announcement.continueLabel}
        </Button>
    {/snippet}
</Modal>
