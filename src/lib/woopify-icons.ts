import { configureIcons } from '@yan-ad/woopify';
import { ChevronLeft, ChevronDown, ChevronsUpDown, Check, CircleAlert, Ellipsis, Eye, EyeOff, CircleCheck, Info, Minus, X } from '@lucide/svelte';

// AppRoot uses named icons internally; application controls pass components directly.
configureIcons({
  'menu-horizontal': Ellipsis,
  'chevron-left': ChevronLeft,
  'chevron-down': ChevronDown,
  select: ChevronsUpDown,
  check: Check,
  minus: Minus,
  'alert-circle': CircleAlert,
  view: Eye,
  hide: EyeOff,
  'check-circle': CircleCheck,
  info: Info,
  x: X,
});
