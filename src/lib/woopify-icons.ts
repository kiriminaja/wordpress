import { configureIcons } from '@yan-ad/woopify';
import { ChevronLeft, ChevronDown, ChevronsUpDown, Check, CircleAlert, Ellipsis, Eye, EyeOff } from '@lucide/svelte';

// AppRoot uses named icons internally; application controls pass components directly.
configureIcons({
  'menu-horizontal': Ellipsis,
  'chevron-left': ChevronLeft,
  'chevron-down': ChevronDown,
  select: ChevronsUpDown,
  check: Check,
  'alert-circle': CircleAlert,
  view: Eye,
  hide: EyeOff,
});
