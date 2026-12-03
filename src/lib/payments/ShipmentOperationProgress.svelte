<script lang="ts">
  import { Banner } from '@yan-ad/woopify';
  import { LoaderCircle } from '@lucide/svelte';

  let { label }: { label: string } = $props();
</script>

<Banner tone="info" icon={LoaderCircle}>{label}</Banner>
