<script lang="ts">
  import { onDestroy } from 'svelte';
  import { Clipboard, Check } from '@lucide/svelte';
  import { Button, Icon } from '@yan-ad/woopify';

  let { label, value, copyLabel, copiedLabel, copyable = true }: {
    label: string;
    value: string;
    copyLabel: string;
    copiedLabel: string;
    copyable?: boolean;
  } = $props();

  let copied = $state(false);
  let copyTimer: ReturnType<typeof setTimeout> | undefined;
  let disposed = false;

  onDestroy(() => {
    disposed = true;
    clearTimeout(copyTimer);
  });

  async function copy(): Promise<void> {
    if (!value) return;
    const text = value;
    let success = false;
    try {
      await navigator.clipboard.writeText(text);
      success = true;
    } catch {
      const previous = document.activeElement as HTMLElement | null;
      const input = document.createElement('textarea');
      input.value = text;
      input.className = 'fixed opacity-0';
      document.body.append(input);
      input.select();
      try {
        success = document.execCommand('copy');
      } catch {
        success = false;
      } finally {
        input.remove();
        previous?.focus();
      }
    }
    if (!success || disposed || value !== text) return;
    copied = true;
    clearTimeout(copyTimer);
    copyTimer = setTimeout(() => { copied = false; }, 1600);
  }
</script>

<div class="group/copy relative min-w-0">
  {#if label}<span>{label} </span>{/if}
  <span data-copy-value>{value || '—'}</span>
  {#if copyable && value}
    <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center bg-linear-to-r from-transparent to-background to-40% pl-6 opacity-0 group-hover/copy:pointer-events-auto group-hover/copy:opacity-100 group-focus-within/copy:pointer-events-auto group-focus-within/copy:opacity-100 [@media(hover:none)]:pointer-events-auto [@media(hover:none)]:opacity-100">
      <Button variant="tertiary" onclick={() => void copy()} accessibilityLabel={copied ? copiedLabel : copyLabel}>
        <Icon type={copied ? Check : Clipboard} tone={copied ? 'success' : 'auto'} />
      </Button>
    </span>
    <span class="sr-only" role="status">{copied ? copiedLabel : ''}</span>
  {/if}
</div>
