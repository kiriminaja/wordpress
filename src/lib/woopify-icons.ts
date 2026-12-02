import { configureIcons } from '@yan-ad/woopify';
import { ChevronLeft, Ellipsis } from '@lucide/svelte';

// AppRoot uses named icons internally; application controls pass components directly.
configureIcons({
  'menu-horizontal': Ellipsis,
  'chevron-left': ChevronLeft,
});
