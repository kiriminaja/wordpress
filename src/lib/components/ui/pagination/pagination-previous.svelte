<script lang="ts">
	import { Pagination as PaginationPrimitive } from "bits-ui";
	import { IconChevronLeft } from '@tabler/icons-svelte';
	import { cn } from "$lib/utils.js";

	let {
		ref = $bindable(null),
		class: className,
		...restProps
	}: PaginationPrimitive.PrevButtonProps = $props();
</script>

<PaginationPrimitive.PrevButton
	bind:ref
	aria-label="Go to previous page"
	class={cn(
		"inline-flex size-8 shrink-0 items-center justify-center rounded-md p-0 outline-none transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 [&_svg]:size-4",
		className
	)}
	{...restProps}
>
	<IconChevronLeft class="cn-rtl-flip" />
	<span class="sr-only">Previous</span>
</PaginationPrimitive.PrevButton>
