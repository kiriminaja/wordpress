<script lang="ts">
  import { Copy as WoopifyCopy } from '@lucide/svelte';
  import { Check as WoopifyCheck } from '@lucide/svelte';
  import { Button, Tooltip } from '@yan-ad/woopify';
  

  let {
    label,
    value,
    copyLabel,
    copiedLabel,
    copyable = true,
  }: {
    label: string;
    value: string;
    copyLabel: string;
    copiedLabel: string;
    copyable?: boolean;
  } = $props();

  let copied = $state(false);
  let copyTimer: number | undefined;

  async function copy(): Promise<void> {
    if (!value) return;

    try {
      await navigator.clipboard.writeText(value);
    } catch {
      const input = document.createElement('textarea');
      input.value = value;
      input.className = 'fixed opacity-0';
      document.body.append(input);
      input.select();
      document.execCommand('copy');
      input.remove();
    }

    copied = true;
    if (copyTimer) window.clearTimeout(copyTimer);
    copyTimer = window.setTimeout(() => {
      copied = false;
    }, 1600);
  }
</script>

<div class="kiriof-copy-field kiriof-copy-field--inline">
  <span class="kiriof-row-label">{label}</span>
  <span class="kiriof-copy-field__value">
    <code>{value || '—'}</code>
    {#if copyable && value}
      <Tooltip content={copied ? copiedLabel : copyLabel}>
        {#snippet trigger()}
          <Button
            variant="tertiary"
            type="button"
            onclick={() => void copy()}
            accessibilityLabel={copied ? copiedLabel : copyLabel}
            icon={copied ? WoopifyCheck : WoopifyCopy}
          />
        {/snippet}
      </Tooltip>
    {/if}
  </span>
</div>
